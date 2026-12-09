<?php
/**
 * Authoritative learner course-completion state.
 *
 * A competency counts only when its learner progress is mastered and every
 * lesson belonging to it has been completed. Course certificates must use this
 * helper rather than a UI percentage or a single quiz/lesson event.
 */
function learner_course_completion($conn, $learnerId, $moduleId) {
    $learnerId = (int) $learnerId;
    $moduleId = (int) $moduleId;
    $competencies = [];

    $stmt = mysqli_prepare($conn,
        "SELECT c.competency_id, c.title,
                COALESCE(lc.status, 'not_started') AS competency_status,
                COUNT(DISTINCT l.lesson_id) AS lesson_total,
                COUNT(DISTINCT CASE WHEN llp.lesson_id IS NOT NULL THEN l.lesson_id END) AS lesson_done,
                COUNT(DISTINCT a.assessment_id) AS assessment_total,
                COUNT(DISTINCT CASE WHEN aq.question_id IS NOT NULL THEN a.assessment_id END) AS assessed_with_questions
           FROM competencies c
           LEFT JOIN learner_competency_progress lc
                  ON lc.competency_id = c.competency_id AND lc.learner_id = ?
           LEFT JOIN lessons l ON l.competency_id = c.competency_id
           LEFT JOIN learner_lesson_progress llp
                  ON llp.lesson_id = l.lesson_id AND llp.learner_id = ?
           LEFT JOIN assessments a ON a.competency_id = c.competency_id
           LEFT JOIN assessment_questions aq ON aq.assessment_id = a.assessment_id
          WHERE c.module_id = ?
          GROUP BY c.competency_id, c.title, lc.status
          ORDER BY c.display_order ASC, c.competency_id ASC"
    );
    mysqli_stmt_bind_param($stmt, 'iii', $learnerId, $learnerId, $moduleId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $lessonTotal = (int) $row['lesson_total'];
        $lessonDone = min($lessonTotal, (int) $row['lesson_done']);
        $assessmentReady = (int) $row['assessment_total'] > 0
            && (int) $row['assessment_total'] === (int) $row['assessed_with_questions'];
        $complete = $assessmentReady
            && $lessonTotal > 0
            && $lessonDone >= $lessonTotal
            && $row['competency_status'] === 'mastered';
        $row['lesson_total'] = $lessonTotal;
        $row['lesson_done'] = $lessonDone;
        $row['assessment_ready'] = $assessmentReady;
        $row['complete'] = $complete;
        $competencies[] = $row;
    }
    mysqli_stmt_close($stmt);

    $total = count($competencies);
    $completed = count(array_filter($competencies, function ($item) { return $item['complete']; }));
    $percentage = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
    return [
        'module_id' => $moduleId,
        'total_competencies' => $total,
        'completed_competencies' => $completed,
        'percentage' => $percentage,
        'completed' => $total > 0 && $completed === $total,
        'competencies' => $competencies
    ];
}

function learner_course_is_complete($conn, $learnerId, $moduleId) {
    $state = learner_course_completion($conn, $learnerId, $moduleId);
    return $state['completed'];
}
?>
