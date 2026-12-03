<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Teacher Analytics Dashboard for NeuroLearn Activity Module.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT); // Course Module ID.

$cm = get_coursemodule_from_id('neurolearn', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$neurolearn = $DB->get_record('neurolearn', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/neurolearn:viewreports', $context);

// Optional action: recalculate all grades (uses the manage capability).
$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'recalc' && has_capability('mod/neurolearn:manage', $context)) {
    require_sesskey();
    neurolearn_update_grades($neurolearn);
    redirect(
        new moodle_url('/mod/neurolearn/report.php', ['id' => $cm->id]),
        get_string('grades_recalculated', 'mod_neurolearn'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$PAGE->set_url('/mod/neurolearn/report.php', ['id' => $cm->id]);
$PAGE->set_title(get_string('report_title', 'mod_neurolearn') . ' - ' . format_string($neurolearn->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->requires->css(new moodle_url('/mod/neurolearn/styles.css'));

$grademax = isset($neurolearn->grade) ? (float) $neurolearn->grade : 100.0;

// Analytics from FastAPI (authenticated with a server-to-server HMAC) and local grades.
$analytics_data = \mod_neurolearn\api_client::get_activity_analytics($neurolearn->id, $course->id);
$local_grades = $DB->get_records('neurolearn_grades', ['neurolearn_id' => $neurolearn->id], 'timemodified DESC');

$total_students = count($local_grades);
$sum_attention = 0;
$total_quizzes = 0;
$total_correct = 0;

foreach ($local_grades as $g) {
    $sum_attention += $g->attention_average;
    $total_quizzes += $g->quizzes_answered;
    $total_correct += $g->quizzes_correct;
}

$avg_attention = $total_students > 0
    ? round($sum_attention / $total_students, 1)
    : (float) ($analytics_data['average_attention'] ?? 0);
$retention_rate = $total_quizzes > 0 ? round(($total_correct / $total_quizzes) * 100, 1) : 0;
// El backend conoce las intervenciones realmente desplegadas (incluidas las
// que el estudiante no llegó a responder); se prefiere ese dato cuando existe.
$interventions_count = (int) ($analytics_data['interventions_count'] ?? $total_quizzes);

$widget_config = [
    'activityId' => (int) $neurolearn->id,
    'chartData' => $analytics_data['timeline'] ?? [],
    'avgAttention' => $avg_attention,
    'attentionThreshold' => (float) $neurolearn->attention_threshold,
];
$PAGE->requires->js_call_amd('mod_neurolearn/dashboard_widget', 'init', [$widget_config]);

echo $OUTPUT->header();

echo html_writer::div(
    html_writer::tag('h2', '📊 ' . get_string('report_title', 'mod_neurolearn'), ['class' => 'h3 font-weight-bold mb-1']) .
    html_writer::tag('p', get_string('activity_label', 'mod_neurolearn') . ': ' . format_string($neurolearn->name), ['class' => 'text-muted mb-4']),
    'neurolearn-report-header'
);

// KPI cards.
echo html_writer::start_div('row mb-4');

$kpis = [
    [
        'title' => get_string('total_students', 'mod_neurolearn'),
        'value' => $total_students,
        'badge' => '👥 ' . get_string('cohort', 'mod_neurolearn'),
        'color' => 'primary',
    ],
    [
        'title' => get_string('average_attention', 'mod_neurolearn'),
        'value' => $avg_attention . '%',
        'badge' => '🧠 ' . get_string('average_focus', 'mod_neurolearn'),
        'color' => $avg_attention >= 70 ? 'success' : ($avg_attention >= 50 ? 'warning' : 'danger'),
    ],
    [
        'title' => get_string('interventions_triggered', 'mod_neurolearn'),
        'value' => $interventions_count,
        'badge' => '⚡ Active Recall',
        'color' => 'info',
    ],
    [
        'title' => get_string('retention_rate', 'mod_neurolearn'),
        'value' => $retention_rate . '%',
        'badge' => '🎯 ' . get_string('cognitive_retention', 'mod_neurolearn'),
        'color' => 'success',
    ],
];

foreach ($kpis as $kpi) {
    echo html_writer::start_div('col-md-3 col-sm-6 mb-3');
    echo html_writer::start_div("card border-0 shadow-sm border-left border-{$kpi['color']} p-3 h-100 neurolearn-kpi-card");
    echo html_writer::tag('span', $kpi['badge'], ['class' => 'text-muted small text-uppercase font-weight-bold mb-1']);
    echo html_writer::tag('h3', $kpi['value'], ['class' => "h2 font-weight-bold text-{$kpi['color']} mb-0"]);
    echo html_writer::tag('span', $kpi['title'], ['class' => 'small text-muted mt-1']);
    echo html_writer::end_div();
    echo html_writer::end_div();
}

echo html_writer::end_div();

// Attention timeline.
echo html_writer::start_div('card border-0 shadow-sm mb-4');
echo html_writer::start_div('card-body p-4');
echo html_writer::tag('h4', '📈 ' . get_string('attention_timeline', 'mod_neurolearn'), ['class' => 'h5 font-weight-bold mb-3']);

if (empty($analytics_data['timeline'])) {
    echo html_writer::div(get_string('no_analytics_yet', 'mod_neurolearn'), 'neurolearn-chart-empty');
} else {
    echo html_writer::tag('canvas', '', ['id' => 'neurolearn-attention-chart', 'class' => 'w-100', 'height' => '260']);
}

echo html_writer::end_div();
echo html_writer::end_div();

// Per-student table.
echo html_writer::start_div('card border-0 shadow-sm');
echo html_writer::start_div('card-body p-4');
echo html_writer::tag('h4', '📋 ' . get_string('student_details', 'mod_neurolearn'), ['class' => 'h5 font-weight-bold mb-3']);

if (empty($local_grades)) {
    echo html_writer::div(get_string('no_students_yet', 'mod_neurolearn'), 'alert alert-light text-muted');
} else {
    $table = new html_table();
    $table->attributes['class'] = 'table table-hover align-middle mb-0';
    $table->head = [
        get_string('student', 'mod_neurolearn'),
        get_string('average_attention', 'mod_neurolearn'),
        get_string('microquizzes', 'mod_neurolearn'),
        get_string('correct_answers', 'mod_neurolearn'),
        get_string('moodle_grade', 'mod_neurolearn'),
        get_string('last_session', 'mod_neurolearn'),
    ];

    foreach ($local_grades as $g) {
        $student = $DB->get_record('user', ['id' => $g->userid]);
        $fullname = $student ? fullname($student) : get_string('userid', 'mod_neurolearn') . " #{$g->userid}";
        $attention_badge = $g->attention_average >= 70 ? 'badge-success' : ($g->attention_average >= 50 ? 'badge-warning' : 'badge-danger');

        $table->data[] = [
            html_writer::tag('strong', $fullname),
            html_writer::tag('span', "{$g->attention_average}%", ['class' => "badge {$attention_badge} px-2 py-1"]),
            $g->quizzes_answered,
            $g->quizzes_correct,
            html_writer::tag('span', number_format($g->final_grade, 2) . ' / ' . number_format($grademax, 2), ['class' => 'font-weight-bold text-primary']),
            userdate($g->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
        ];
    }

    echo html_writer::table($table);
}

echo html_writer::end_div();
echo html_writer::end_div();

// Actions.
$actions = html_writer::link(
    new moodle_url('/mod/neurolearn/view.php', ['id' => $cm->id]),
    '← ' . get_string('back_to_reading', 'mod_neurolearn'),
    ['class' => 'btn btn-outline-secondary mt-3']
);

if (has_capability('mod/neurolearn:manage', $context)) {
    $activeqcount = \mod_neurolearn\quiz_manager::count_active_questions($neurolearn->id);
    $actions .= ' ' . html_writer::link(
        new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id]),
        '📝 ' . get_string('manage_quizzes_btn', 'mod_neurolearn', $activeqcount),
        ['class' => 'btn btn-outline-success mt-3']
    );
    $actions .= ' ' . html_writer::link(
        new moodle_url('/mod/neurolearn/report.php', ['id' => $cm->id, 'action' => 'recalc', 'sesskey' => sesskey()]),
        '🔄 ' . get_string('recalculate_grades', 'mod_neurolearn'),
        ['class' => 'btn btn-outline-primary mt-3']
    );
}

echo html_writer::div($actions, 'text-left');

echo $OUTPUT->footer();
