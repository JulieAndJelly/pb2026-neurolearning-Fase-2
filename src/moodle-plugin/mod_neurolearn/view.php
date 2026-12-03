<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Main view page for NeuroLearn Activity Module.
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
require_capability('mod/neurolearn:view', $context);

$PAGE->set_url('/mod/neurolearn/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($neurolearn->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->requires->css(new moodle_url('/mod/neurolearn/styles.css'));

// Register the Moodle audit event (this is what feeds mdl_logstore_standard_log).
$event = \mod_neurolearn\event\course_module_viewed::create([
    'objectid' => $neurolearn->id,
    'context' => $context,
]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('course_modules', $cm);
$event->add_record_snapshot('neurolearn', $neurolearn);
$event->trigger();

// Mark view completion when the activity tracks views.
$completion = new completion_info($course);
if ($completion->is_enabled($cm) && $cm->completionview == COMPLETION_VIEWED) {
    $completion->set_module_viewed($cm);
}

// Option B mitigation: lazy reconciliation if quizzes sync was pending (e.g. after restore/outage).
\mod_neurolearn\quiz_manager::sync_if_pending($neurolearn);

// -----------------------------------------------------------------------------
// Role discrimination: only users with mod/neurolearn:betracked are monitored.
// -----------------------------------------------------------------------------
$can_be_tracked = has_capability('mod/neurolearn:betracked', $context);
$track_teachers_setting = (bool) get_config('mod_neurolearn', 'track_teachers');
$is_teacher = has_capability('mod/neurolearn:viewreports', $context);
$can_manage = has_capability('mod/neurolearn:manage', $context);
$should_track = $can_be_tracked || ($track_teachers_setting && $is_teacher);
$role = $is_teacher ? 'teacher' : 'student';

$auth_data = null;
$tracking_available = true;
if ($should_track) {
    $auth_data = \mod_neurolearn\api_client::request_auth_token(
        $USER->id,
        $neurolearn->id,
        $course->id,
        $role
    );

    if (!empty($auth_data['success']) && !empty($auth_data['token'])) {
        $api_url = \mod_neurolearn\api_client::get_api_url();
        $batch_interval = (int) get_config('mod_neurolearn', 'batch_interval') ?: 5000;

        $tracker_config = [
            'apiUrl' => $api_url,
            'token' => $auth_data['token'],
            'sessionId' => (int) $auth_data['session_id'],
            'userId' => (int) $USER->id,
            'activityId' => (int) $neurolearn->id,
            'courseId' => (int) $course->id,
            'siteId' => \mod_neurolearn\api_client::get_site_id(),
            'cmId' => (int) $cm->id,
            'sesskey' => sesskey(),
            'batchInterval' => $batch_interval,
            'attentionThreshold' => (float) $neurolearn->attention_threshold,
            'minReadingTime' => (int) $neurolearn->min_reading_time,
            'quizSourceMode' => (string) ($neurolearn->quiz_source_mode ?? 'custom_only'),
            'cooldownSeconds' => (int) ($neurolearn->cooldown_seconds ?? 90),
            'maxInterventions' => (int) ($neurolearn->max_interventions ?? 4),
            'allowRepeatQuestions' => !empty($neurolearn->allow_repeat_questions),
            'hysteresisWindows' => 3,
            'graceAfterModalMs' => 20000,
            'isStudent' => true,
            'readingContainerId' => 'neurolearn-reading-container',
        ];

        $PAGE->requires->js_call_amd('mod_neurolearn/event_tracker', 'init', [$tracker_config]);
    } else {
        $tracking_available = false;
    }
}

echo $OUTPUT->header();

// Status / privacy notice.
if (!$should_track) {
    $teacher_buttons = html_writer::link(
        new moodle_url('/mod/neurolearn/report.php', ['id' => $cm->id]),
        '📊 ' . get_string('view_dashboard', 'mod_neurolearn'),
        ['class' => 'btn btn-primary btn-sm mt-2 fw-bold font-weight-bold']
    );
    if ($can_manage) {
        $activeqcount = \mod_neurolearn\quiz_manager::count_active_questions($neurolearn->id);
        $teacher_buttons .= ' ' . html_writer::link(
            new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id]),
            '📝 ' . get_string('manage_quizzes_btn', 'mod_neurolearn', $activeqcount),
            ['class' => 'btn btn-outline-primary btn-sm mt-2 fw-bold font-weight-bold']
        );
    }

    echo html_writer::div(
        html_writer::tag('div',
            html_writer::tag('span', '👨‍🏫 ', ['class' => 'neurolearn-banner-icon']) .
            html_writer::tag('strong', get_string('teacher_mode_notice', 'mod_neurolearn')) .
            html_writer::empty_tag('br') .
            html_writer::tag('span', get_string('teacher_mode_detail', 'mod_neurolearn'), ['class' => 'small text-muted']) .
            html_writer::tag('div', $teacher_buttons, ['class' => 'mt-1']),
            ['class' => 'alert alert-info border-info shadow-sm d-flex flex-column justify-content-between align-items-start']
        ),
        'neurolearn-teacher-banner mb-3'
    );

    // Helpful warning if custom_only mode has 0 active quizzes loaded yet.
    if ($can_manage && ($neurolearn->quiz_source_mode ?? 'custom_only') === 'custom_only') {
        $activeqcount = \mod_neurolearn\quiz_manager::count_active_questions($neurolearn->id);
        if ($activeqcount === 0) {
            echo html_writer::div(
                html_writer::tag('strong', 'ℹ ' . get_string('quiz_empty_warning_title', 'mod_neurolearn')) . ' ' .
                html_writer::tag('span', get_string('quiz_empty_warning_detail', 'mod_neurolearn'), ['class' => 'small']) . ' ' .
                html_writer::link(
                    new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id]),
                    get_string('quiz_add_now', 'mod_neurolearn'),
                    ['class' => 'alert-link fw-bold']
                ),
                'alert alert-warning py-2 px-3 mb-3'
            );
        }
    }
} else if (!$tracking_available) {
    echo html_writer::div(
        html_writer::tag('strong', get_string('tracking_unavailable', 'mod_neurolearn')) .
        html_writer::tag('div', get_string('tracking_unavailable_detail', 'mod_neurolearn'), ['class' => 'small']),
        'alert alert-warning border-warning shadow-sm mb-3'
    );
} else {
    echo html_writer::div(
        html_writer::tag('div',
            html_writer::tag('span', '🧠 ', ['class' => 'neurolearn-status-icon']) .
            html_writer::tag('span', get_string('student_mode_active', 'mod_neurolearn'), ['class' => 'font-weight-bold text-success']) .
            html_writer::tag('span', ' • ' . get_string('monitoring_interval', 'mod_neurolearn'), ['class' => 'text-muted small ml-2']),
            ['class' => 'alert alert-light border shadow-sm py-2 px-3 mb-3 d-flex align-items-center']
        ),
        'neurolearn-student-status'
    );
}

// Privacy notice (transparency).
echo html_writer::div(
    html_writer::tag('strong', get_string('privacy_notice_title', 'mod_neurolearn')) . ' ' .
    html_writer::tag('span', get_string('privacy_notice_detail', 'mod_neurolearn'), ['class' => 'small']),
    'alert alert-secondary py-2 px-3 small mb-3'
);

// Intro.
if (!empty($neurolearn->intro)) {
    echo $OUTPUT->box(format_module_intro('neurolearn', $neurolearn, $cm->id), 'generalbox mod_introbox', 'intro');
}

// Reading container.
echo html_writer::start_div('card shadow-sm border-0 mb-4', ['id' => 'neurolearn-reading-wrapper']);
echo html_writer::start_div('card-body p-4 p-md-5');

echo html_writer::div(
    format_text($neurolearn->reading_content, $neurolearn->reading_format),
    'neurolearn-reading-content typography-article',
    ['id' => 'neurolearn-reading-container']
);

echo html_writer::end_div();
echo html_writer::end_div();

// Finish button for tracked users.
if ($should_track) {
    echo html_writer::div(
        html_writer::tag('button',
            '✓ ' . get_string('finish_reading', 'mod_neurolearn'),
            [
                'id' => 'neurolearn-btn-finish',
                'class' => 'btn btn-success btn-lg px-4 shadow-sm font-weight-bold',
                'type' => 'button',
            ]
        ),
        'text-center my-4'
    );
}

// Mount point for the Active Recall modal.
echo html_writer::div('', 'neurolearn-modal-mountpoint', ['id' => 'neurolearn-modal-root']);

echo $OUTPUT->footer();
