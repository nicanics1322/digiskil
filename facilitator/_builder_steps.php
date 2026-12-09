<?php
/**
 * Shared step bar for the course builder (Competencies > Lessons > Quiz > Publish).
 * Used by manage_competencies.php, manage_lessons.php and manage_quizzes.php
 * in both admin/ and facilitator/ (the file is identical in both folders).
 *
 * Needs $conn (mysqli). Call builder_header() where the old "Step X of 4" banner was.
 */

if (!function_exists('builder_load')) {

    // Competencies of a course with lesson / question counts.
    function builder_load($conn, $module_id) {
        $module_id = (int) $module_id;
        $rows = [];
        $res = mysqli_query($conn,
            "SELECT c.competency_id, c.title,
                    (SELECT COUNT(*) FROM lessons l WHERE l.competency_id = c.competency_id) AS lc,
                    (SELECT COUNT(*) FROM assessment_questions aq
                       JOIN assessments a ON a.assessment_id = aq.assessment_id
                      WHERE a.competency_id = c.competency_id) AS qc
               FROM competencies c
              WHERE c.module_id = $module_id
              ORDER BY c.display_order ASC, c.competency_id ASC"
        );
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $r['lc'] = (int) $r['lc'];
            $r['qc'] = (int) $r['qc'];
            $rows[] = $r;
        }
        return $rows;
    }

    /**
     * $step: 1 = competencies, 2 = lessons, 3 = quiz
     * $current_id: competency being edited (0 on the competencies page)
     * Returns the next competency (array) or null, so pages can reuse it.
     */
    function builder_header($conn, $module_id, $step, $current_id = 0) {
        $module_id  = (int) $module_id;
        $current_id = (int) $current_id;
        $comps = builder_load($conn, $module_id);

        $has_comps   = count($comps) > 0;
        $all_lessons = $has_comps;
        $all_quizzes = $has_comps;
        $first_no_lesson = null;
        $first_no_quiz   = null;
        $current = null;
        $next    = null;

        foreach ($comps as $i => $c) {
            if ($c['lc'] === 0) { $all_lessons = false; if ($first_no_lesson === null) $first_no_lesson = $c; }
            if ($c['qc'] === 0) { $all_quizzes = false; if ($first_no_quiz === null)   $first_no_quiz   = $c; }
            if ($c['competency_id'] === $current_id) {
                $current = $c;
                $next = $comps[$i + 1] ?? null;
            }
        }

        $first = $comps[0] ?? null;
        // Where steps 2 and 3 should send the user
        $lesson_target = $current ?: ($first_no_lesson ?: $first);
        $quiz_target   = $current ?: ($first_no_quiz ?: $first);
        $ready = $all_lessons && $all_quizzes;

        $steps = [
            1 => ['Competencies', "manage_competencies.php?module_id=$module_id", $has_comps],
            2 => ['Lessons', $lesson_target ? "manage_lessons.php?competency_id={$lesson_target['competency_id']}" : '', $all_lessons],
            3 => ['Quiz',    $quiz_target   ? "manage_quizzes.php?competency_id={$quiz_target['competency_id']}"   : '', $all_quizzes],
            4 => ['Publish', "courses.php#course-$module_id", false],
        ];
        $page = $step === 2 ? 'manage_lessons.php' : 'manage_quizzes.php';
        ?>
        <style>
            .bs { margin:calc(4px * var(--u, 1)) 0 calc(24px * var(--u, 1)); }
            .bs-steps { display: flex; align-items: center; gap:calc(8px * var(--u, 1)); flex-wrap: wrap; }
            .bs-step { display: inline-flex; align-items: center; gap:calc(8px * var(--u, 1)); padding:calc(6px * var(--u, 1)) calc(14px * var(--u, 1)) calc(6px * var(--u, 1)) calc(6px * var(--u, 1));
                       border-radius:999px; color: #64748b; text-decoration: none; font-size:calc(14px * var(--f, 1)); font-weight: 500; }
            .bs-step:hover { background: #f1f5f9; }
            .bs-dot { width:calc(24px * var(--u, 1)); height:calc(24px * var(--u, 1)); border-radius: 50%; border:1.5px solid #cbd5e1; display: inline-flex;
                      align-items: center; justify-content: center; font-size:calc(12px * var(--f, 1)); font-weight: 600; background: #fff; }
            .bs-step.done .bs-dot { background: #0f172a; border-color: #0f172a; color: #fff; }
            .bs-step.active { background: #0f172a; color: #fff; }
            .bs-step.active .bs-dot { background: #fff; border-color: #fff; color: #0f172a; }
            .bs-step.off { opacity: .45; pointer-events: none; }
            .bs-line { width:calc(20px * var(--u, 1)); height:1.5px; background: #e2e8f0; }
            .bs-bar { display: flex; align-items: center; justify-content: space-between; gap:calc(12px * var(--u, 1)); flex-wrap: wrap; margin-top:calc(14px * var(--u, 1)); }
            .bs-bar select { padding:calc(8px * var(--u, 1)) calc(12px * var(--u, 1)); border:1px solid #cbd5e1; border-radius:calc(8px * var(--u, 1)); background: #fff;
                             font: inherit; font-size:calc(14px * var(--f, 1)); color: #0f172a; max-width:calc(340px * var(--u, 1)); }
            .bs-bar select:focus { outline: none; border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2,132,199,.15); }
            .bs-btn { display: inline-flex; align-items: center; gap:calc(8px * var(--u, 1)); padding:calc(9px * var(--u, 1)) calc(18px * var(--u, 1)); border-radius:calc(8px * var(--u, 1));
                      background: #0f172a; color: #fff; text-decoration: none; font-size:calc(14px * var(--f, 1)); font-weight: 500; }
            .bs-btn:hover { background: #0284c7; }
            .bs-btn.ghost { background: #fff; color: #0f172a; border:1px solid #cbd5e1; }
            .bs-btn.ghost:hover { border-color: #0284c7; color: #0284c7; }
            .bs-btn.off { opacity: .4; pointer-events: none; }
        </style>
        <div class="bs">
            <nav class="bs-steps" aria-label="Course builder">
                <?php foreach ($steps as $n => [$label, $href, $done]):
                    $cls = $n === $step ? 'active' : ($done ? 'done' : '');
                    if ($href === '') $cls .= ' off';
                    if ($n === 4 && $ready && $n !== $step) $cls .= ' done';
                ?>
                    <?php if ($n > 1): ?><span class="bs-line"></span><?php endif; ?>
                    <a class="bs-step <?php echo $cls; ?>" href="<?php echo $href !== '' ? $href : '#'; ?>">
                        <span class="bs-dot"><?php echo ($cls !== 'active' && strpos($cls, 'done') !== false) ? '✓' : $n; ?></span>
                        <?php echo $label; ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <?php if ($step >= 2 && $current): ?>
            <div class="bs-bar">
                <select aria-label="Competency" onchange="location.href='<?php echo $page; ?>?competency_id=' + this.value">
                    <?php foreach ($comps as $c):
                        $ok = $step === 2 ? $c['lc'] > 0 : $c['qc'] > 0; ?>
                        <option value="<?php echo $c['competency_id']; ?>" <?php echo $c['competency_id'] === $current_id ? 'selected' : ''; ?>>
                            <?php echo ($ok ? '✓ ' : ''); echo htmlspecialchars(htmlspecialchars_decode($c['title'], ENT_QUOTES)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <?php if ($step === 2): ?>
                    <a class="bs-btn <?php echo $current['lc'] > 0 ? '' : 'off'; ?>"
                       href="manage_quizzes.php?competency_id=<?php echo $current_id; ?>">Next: Quiz &rarr;</a>
                <?php elseif ($next): ?>
                    <a class="bs-btn <?php echo $current['qc'] > 0 ? '' : 'ghost'; ?>"
                       href="manage_lessons.php?competency_id=<?php echo $next['competency_id']; ?>">Next competency &rarr;</a>
                <?php else: ?>
                    <a class="bs-btn <?php echo $current['qc'] > 0 ? '' : 'ghost'; ?>"
                       href="courses.php#course-<?php echo $module_id; ?>">Review &amp; publish &rarr;</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
        return $next;
    }
}