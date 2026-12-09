<?php

function gift_unescape($s) {
    $s = str_replace('\\n', ' ', $s);
    return preg_replace('/\\\\(.)/su', '$1', $s);
}

// Position of the first / last unescaped occurrence of $ch.
function gift_find($s, $ch, $last = false) {
    $found = false;
    $len = strlen($s);
    for ($i = 0; $i < $len; $i++) {
        if ($s[$i] === '\\') { $i++; continue; }
        if ($s[$i] === $ch) {
            if (!$last) return $i;
            $found = $i;
        }
    }
    return $found;
}

// Split the answer body into tokens at each unescaped = or ~.
function gift_tokens($body) {
    $tokens = [];
    $cur = null;
    $len = strlen($body);
    for ($i = 0; $i < $len; $i++) {
        $c = $body[$i];
        if ($c === '\\' && $i + 1 < $len) {
            if ($cur !== null) $cur['raw'] .= $c . $body[$i + 1];
            $i++;
            continue;
        }
        if ($c === '=' || $c === '~') {
            if ($cur !== null) $tokens[] = $cur;
            $cur = ['mark' => $c, 'raw' => ''];
            continue;
        }
        if ($cur !== null) $cur['raw'] .= $c;
    }
    if ($cur !== null) $tokens[] = $cur;
    return $tokens;
}

function gift_parse($text) {
    $result = ['questions' => [], 'skipped' => []];

    $text = preg_replace('/^\xEF\xBB\xBF/', '', (string) $text);   // BOM
    $text = str_replace(["\r\n", "\r"], "\n", $text);

    // Drop comment lines, then split into blocks on blank lines.
    $lines = [];
    foreach (explode("\n", $text) as $line) {
        if (preg_match('#^\s*//#', $line)) continue;
        $lines[] = $line;
    }
    $blocks = preg_split('/\n\s*\n/', implode("\n", $lines));

    $number = 0;
    foreach ($blocks as $block) {
        $block = trim($block);
        if ($block === '') continue;
        if (preg_match('/^\$CATEGORY:/i', $block)) continue;     // category line, not a question

        $number++;
        $title = '';
        if (preg_match('/^::(.*?)::\s*/s', $block, $m)) {
            $title = trim(gift_unescape($m[1]));
            $block = substr($block, strlen($m[0]));
        }
        $block = preg_replace('/^\[(html|moodle|plain|markdown)\]/i', '', $block);

        $skip = function ($reason) use (&$result, $number, $block, $title) {
            $preview = $title !== '' ? $title : preg_replace('/\s+/', ' ', mb_substr($block, 0, 70));
            $result['skipped'][] = ['number' => $number, 'preview' => $preview, 'reason' => $reason];
        };

        $open  = gift_find($block, '{');
        $close = gift_find($block, '}', true);
        if ($open === false || $close === false || $close < $open) {
            $skip('Not a question (no { } answer block) - description text is ignored.');
            continue;
        }

        $before = substr($block, 0, $open);
        $body   = trim(substr($block, $open + 1, $close - $open - 1));
        $after  = trim(substr($block, $close + 1));

        $qtext = trim(gift_unescape(preg_replace('/\s+/', ' ', $before)));
        if ($after !== '') {
            // Missing-word style: the answers sit in the middle of a sentence.
            $qtext = trim($qtext . ' _____ ' . gift_unescape(preg_replace('/\s+/', ' ', $after)));
        }
        if ($qtext === '') {
            $skip('Question text is empty.');
            continue;
        }

        if ($body === '') {
            $skip('Essay question (empty { }) - needs manual grading, not supported.');
            continue;
        }
        if ($body[0] === '#') {
            $skip('Numerical question - not supported (quizzes are pick-one).');
            continue;
        }
        if (strpos($body, '->') !== false) {
            $skip('Matching question - not supported.');
            continue;
        }

        // ---- True / False ----
        $plain = strtoupper(trim(preg_replace('/#.*$/s', '', $body)));
        if (in_array($plain, ['T', 'TRUE', 'F', 'FALSE'], true)) {
            $is_true = ($plain === 'T' || $plain === 'TRUE');
            $result['questions'][] = [
                'title' => $title,
                'question_text' => $qtext,
                'question_type' => 'true_false',
                'options' => [
                    ['text' => 'True',  'correct' => $is_true],
                    ['text' => 'False', 'correct' => !$is_true],
                ],
            ];
            continue;
        }

        // ---- Multiple choice / short answer ----
        $tokens  = gift_tokens($body);
        $options = [];
        $correct = 0;
        $wrong   = 0;
        $bad     = null;

        foreach ($tokens as $t) {
            $raw = $t['raw'];
            // Feedback after an unescaped #
            $hash = gift_find($raw, '#');
            if ($hash !== false) $raw = substr($raw, 0, $hash);

            $weight = null;
            if (preg_match('/^\s*%(-?[\d.]+)%/', $raw, $wm)) {
                $weight = (float) $wm[1];
                $raw = substr($raw, strlen($wm[0]));
            }
            $opt = trim(gift_unescape(preg_replace('/\s+/', ' ', $raw)));
            if ($opt === '') { $bad = 'An answer option is blank.'; break; }

            $is_correct = ($t['mark'] === '=');
            if ($weight !== null) {
                if ($weight == 100)      $is_correct = true;
                elseif ($weight <= 0)    $is_correct = false;
                else { $bad = 'Partial-credit answers - not supported.'; break; }
            }
            $is_correct ? $correct++ : $wrong++;
            $options[] = ['text' => $opt, 'correct' => $is_correct];
        }

        if ($bad !== null)                     { $skip($bad); continue; }
        if ($wrong === 0)                      { $skip('Short-answer question (only = answers) - not supported.'); continue; }
        if ($correct === 0)                    { $skip('No correct answer marked (use =).'); continue; }
        if ($correct > 1)                      { $skip('More than one correct answer - quizzes accept exactly one.'); continue; }
        if (count($options) < 2 || count($options) > 4) {
            $skip('Has ' . count($options) . ' options - quizzes need 2 to 4.');
            continue;
        }

        $result['questions'][] = [
            'title' => $title,
            'question_text' => $qtext,
            'question_type' => 'multiple_choice',
            'options' => $options,
        ];
    }
    return $result;
}


// ---------------------------------------------------------------------------
// Word (.docx) support: pull the plain text out of a Word document so it can be
// fed to gift_parse() exactly like a .txt file. Each Word paragraph becomes one
// line, and an empty paragraph becomes a blank line (which separates questions).
// Returns ['text' => string, 'error' => string|null].
// ---------------------------------------------------------------------------
function gift_docx_walk($node, &$out) {
    $W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    foreach ($node->childNodes as $child) {
        if ($child->nodeType !== XML_ELEMENT_NODE) continue;
        if ($child->namespaceURI === $W) {
            switch ($child->localName) {
                case 't':           $out .= $child->textContent; continue 2;
                case 'tab':         $out .= "\t"; continue 2;
                case 'br':
                case 'cr':          $out .= "\n"; continue 2;
                case 'noBreakHyphen': $out .= '-'; continue 2;
                case 'del':
                case 'pPr':
                case 'rPr':
                case 'instrText':   continue 2;   // tracked deletions, formatting, field codes: no visible text
            }
        }
        gift_docx_walk($child, $out);
    }
}

function gift_docx_to_text($path) {
    $fail = function ($msg) { return ['text' => '', 'error' => $msg]; };

    if (!class_exists('ZipArchive') || !class_exists('DOMDocument')) {
        return $fail('Word files need the PHP "zip" and "xml" extensions, which are not enabled on this server. Save the document as a .txt file (Plain Text, UTF-8) and upload that instead.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return $fail('That does not look like a valid .docx file. Older .doc files are not supported: open it in Word and use Save As, Word Document (.docx).');
    }
    $idx = $zip->locateName('word/document.xml');
    if ($idx === false) {
        $zip->close();
        return $fail('That does not look like a valid .docx file (no document content found).');
    }
    $stat = $zip->statIndex($idx);
    if ($stat && $stat['size'] > 8 * 1024 * 1024) {
        $zip->close();
        return $fail('That Word document is too large to import. Split it into smaller files.');
    }
    $xml = $zip->getFromIndex($idx);
    $zip->close();
    if ($xml === false || $xml === '') {
        return $fail('The Word document appears to be empty.');
    }

    $prev = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $ok = $dom->loadXML($xml, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok) {
        return $fail('The Word document could not be read. Try saving it again as .docx, or as a .txt file.');
    }

    $W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    $lines = [];
    foreach ($dom->getElementsByTagNameNS($W, 'p') as $p) {
        // Skip the duplicate copy Word keeps of text boxes (mc:Fallback).
        $dup = false;
        for ($a = $p->parentNode; $a; $a = $a->parentNode) {
            if ($a->nodeType === XML_ELEMENT_NODE && $a->localName === 'Fallback') { $dup = true; break; }
        }
        if ($dup) continue;
        $line = '';
        gift_docx_walk($p, $line);
        $lines[] = $line;
    }
    $text = implode("\n", $lines);

    // Word likes non-breaking spaces and invisible characters; GIFT doesn't.
    $text = str_replace(["\xC2\xA0", "\xE2\x80\x87", "\xE2\x80\xAF"], ' ', $text);
    $text = preg_replace('/\x{200B}|\x{00AD}|\x{FEFF}/u', '', $text);

    if (trim($text) === '') {
        return $fail('No text was found in that Word document.');
    }
    return ['text' => $text, 'error' => null];
}