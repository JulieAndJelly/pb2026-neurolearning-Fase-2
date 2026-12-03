<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Custom Quizzes Management Tab (Option B: flat CRUD + CSV/JSON/Aiken import + HMAC sync).
 *
 * Allows teachers to attach 1 or more plain-text/structured quizzes per reading activity (Tema X)
 * with zero Generative AI and zero RAG.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT); // Course Module ID.
$action = optional_param('action', 'list', PARAM_ALPHA);
$questionid = optional_param('questionid', 0, PARAM_INT);

$cm = get_coursemodule_from_id('neurolearn', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$neurolearn = $DB->get_record('neurolearn', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/neurolearn:manage', $context);

$baseurl = new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id]);

// -----------------------------------------------------------------------------
// 1. Downloadable flat templates (CSV / JSON / Aiken) — no HTML output.
// -----------------------------------------------------------------------------
if ($action === 'template') {
    $fmt = optional_param('format', 'csv', PARAM_ALPHA);
    $tpl = \mod_neurolearn\quiz_importer::generate_template($fmt, $neurolearn->name);
    header('Content-Type: ' . $tpl['mimetype']);
    header('Content-Disposition: attachment; filename="' . $tpl['filename'] . '"');
    header('X-Content-Type-Options: nosniff');
    echo $tpl['content'];
    exit;
}

// -----------------------------------------------------------------------------
// 2. Direct write actions protected by sesskey (CSRF).
// -----------------------------------------------------------------------------
if ($action === 'sync') {
    require_sesskey();
    $sync = \mod_neurolearn\quiz_manager::sync_activity($neurolearn);
    if (!empty($sync['success'])) {
        redirect($baseurl, get_string('quiz_sync_success', 'mod_neurolearn'), null, \core\output\notification::NOTIFY_SUCCESS);
    } else {
        $detail = !empty($sync['error']) ? ' (' . s(mb_substr((string) $sync['error'], 0, 140)) . ')' : '';
        redirect($baseurl, get_string('quiz_sync_pending_notice', 'mod_neurolearn') . $detail, null, \core\output\notification::NOTIFY_WARNING);
    }
}

if ($action === 'toggle' && $questionid > 0) {
    require_sesskey();
    $sync = \mod_neurolearn\quiz_manager::toggle_question($neurolearn, $questionid);
    $msg = !empty($sync['success'])
        ? get_string('quiz_updated_synced', 'mod_neurolearn')
        : get_string('quiz_saved_sync_pending', 'mod_neurolearn');
    $type = !empty($sync['success']) ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING;
    redirect($baseurl, $msg, null, $type);
}

if ($action === 'delete' && $questionid > 0) {
    require_sesskey();
    $sync = \mod_neurolearn\quiz_manager::delete_question($neurolearn, $questionid);
    $msg = !empty($sync['success'])
        ? get_string('quiz_deleted_synced', 'mod_neurolearn')
        : get_string('quiz_saved_sync_pending', 'mod_neurolearn');
    $type = !empty($sync['success']) ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING;
    redirect($baseurl, $msg, null, $type);
}

if ($action === 'confirmimport') {
    require_sesskey();
    $rawpayload = required_param('payloadjson', PARAM_RAW);
    $importmode = optional_param('importmode', 'append', PARAM_ALPHA);
    $items = json_decode($rawpayload, true);

    if (!is_array($items) || empty($items)) {
        redirect($baseurl, get_string('quiz_import_nothing', 'mod_neurolearn'), null, \core\output\notification::NOTIFY_ERROR);
    }

    // Re-validate server-side before saving.
    $cleanitems = [];
    foreach ($items as $idx => $item) {
        if (!is_array($item)) {
            continue;
        }
        $check = \mod_neurolearn\quiz_importer::validate_question_item([
            'question_text' => $item['question_text'] ?? '',
            'options' => $item['options'] ?? [],
            'correct' => $item['correct_index'] ?? null,
            'correct_is_zero_based' => true,
            'difficulty' => $item['difficulty'] ?? 'Media',
            'topic' => $item['topic'] ?? $neurolearn->name,
            'explanation' => $item['explanation'] ?? '',
            'active' => $item['active'] ?? 1,
        ], $neurolearn->name, '#' . ($idx + 1));
        if ($check['error'] === null && $check['question'] !== null) {
            $cleanitems[] = $check['question'];
        }
    }

    if (empty($cleanitems)) {
        redirect($baseurl, get_string('quiz_import_nothing', 'mod_neurolearn'), null, \core\output\notification::NOTIFY_ERROR);
    }

    $res = \mod_neurolearn\quiz_manager::import_questions($neurolearn, $cleanitems, $importmode === 'replace' ? 'replace' : 'append');
    $msg = get_string('quiz_import_done', 'mod_neurolearn', $res['imported']);
    if (empty($res['sync']['success'])) {
        $msg .= ' ' . get_string('quiz_sync_pending_notice', 'mod_neurolearn');
        redirect($baseurl, $msg, null, \core\output\notification::NOTIFY_WARNING);
    }
    redirect($baseurl, $msg, null, \core\output\notification::NOTIFY_SUCCESS);
}

// -----------------------------------------------------------------------------
// 3. Forms: create/edit single question or dry-run flat import.
// -----------------------------------------------------------------------------
$PAGE->set_url($baseurl);
$PAGE->set_title(get_string('quizzes_tab_title', 'mod_neurolearn') . ' - ' . format_string($neurolearn->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->requires->css(new moodle_url('/mod/neurolearn/styles.css'));

$qform = null;
if ($action === 'add' || $action === 'edit' || $action === 'save') {
    $qform = new \mod_neurolearn\form\question_form($baseurl, [
        'cmid' => $cm->id,
        'questionid' => $questionid,
        'defaulttopic' => $neurolearn->name,
    ]);

    if ($qform->is_cancelled()) {
        redirect($baseurl);
    }

    if ($formdata = $qform->get_data()) {
        $options = [];
        $indexmap = [];
        for ($i = 0; $i < 6; $i++) {
            $field = 'option_' . $i;
            $val = trim((string) ($formdata->$field ?? ''));
            if ($val !== '') {
                $indexmap[$i] = count($options);
                $options[] = $val;
            }
        }
        $mappedcorrect = $indexmap[(int) $formdata->correct_index] ?? 0;

        $validated = \mod_neurolearn\quiz_importer::validate_question_item([
            'question_text' => $formdata->question_text,
            'options' => $options,
            'correct' => $mappedcorrect,
            'correct_is_zero_based' => true,
            'difficulty' => $formdata->difficulty,
            'topic' => $formdata->topic,
            'explanation' => $formdata->explanation,
            'active' => !empty($formdata->active) ? 1 : 0,
        ], $neurolearn->name);

        if ($validated['error'] !== null) {
            redirect($baseurl, $validated['error'], null, \core\output\notification::NOTIFY_ERROR);
        }

        $saved = \mod_neurolearn\quiz_manager::save_question($neurolearn, $validated['question'], (int) $formdata->questionid);
        $msg = !empty($saved['sync']['success'])
            ? get_string('quiz_saved_synced', 'mod_neurolearn')
            : get_string('quiz_saved_sync_pending', 'mod_neurolearn');
        $type = !empty($saved['sync']['success'])
            ? \core\output\notification::NOTIFY_SUCCESS
            : \core\output\notification::NOTIFY_WARNING;
        redirect($baseurl, $msg, null, $type);
    }

    if ($action === 'edit' && $questionid > 0) {
        $existing = $DB->get_record('neurolearn_questions', [
            'id' => $questionid,
            'neurolearn_id' => $neurolearn->id,
        ], '*', MUST_EXIST);
        $opts = json_decode($existing->options_json, true) ?: [];
        $defaults = [
            'questionid' => $existing->id,
            'question_text' => $existing->question_text,
            'correct_index' => (int) $existing->correct_index,
            'difficulty' => $existing->difficulty,
            'topic' => $existing->topic,
            'explanation' => $existing->explanation,
            'active' => (int) $existing->active,
        ];
        foreach ($opts as $idx => $optval) {
            $defaults['option_' . $idx] = $optval;
        }
        $qform->set_data($defaults);
    }
}

$importform = null;
$importpreview = null;
$importmode = 'append';
if ($action === 'import') {
    $importform = new \mod_neurolearn\form\import_form($baseurl, ['cmid' => $cm->id]);
    if ($importform->is_cancelled()) {
        redirect($baseurl);
    }
    if ($impdata = $importform->get_data()) {
        $raw = (string) $importform->get_file_content('quizfile');
        $filename = (string) $importform->get_new_filename('quizfile');
        $importmode = ($impdata->importmode === 'replace') ? 'replace' : 'append';
        $importpreview = \mod_neurolearn\quiz_importer::parse($raw, $impdata->format, $neurolearn->name, $filename);
    }
}

// -----------------------------------------------------------------------------
// 4. Render UI.
// -----------------------------------------------------------------------------
echo $OUTPUT->header();

echo html_writer::div(
    html_writer::tag('h2', '📝 ' . get_string('quizzes_tab_title', 'mod_neurolearn'), ['class' => 'h3 fw-bold mb-1']) .
    html_writer::tag('p', get_string('activity_label', 'mod_neurolearn') . ': ' . format_string($neurolearn->name), ['class' => 'text-muted mb-3']),
    'neurolearn-quizzes-header'
);

// Sync status bar (Option B mitigation visibility).
$questions = \mod_neurolearn\quiz_manager::get_questions($neurolearn->id, false);
$activecount = 0;
foreach ($questions as $q) {
    if (!empty($q->active)) {
        $activecount++;
    }
}
$remotestatus = \mod_neurolearn\api_client::get_activity_quizzes_status($neurolearn->id, $course->id);
$syncpending = !empty($neurolearn->quizzes_sync_pending);

if ($syncpending) {
    $statusclass = 'alert-warning';
    $statustext = '⚠ ' . get_string('quiz_sync_status_pending', 'mod_neurolearn');
} else if ($remotestatus === null) {
    $statusclass = 'alert-warning';
    $statustext = '⚠ ' . get_string('quiz_sync_status_unreachable', 'mod_neurolearn');
} else {
    $statusclass = 'alert-light border';
    $statustext = '✓ ' . get_string('quiz_sync_status_ok', 'mod_neurolearn')
        . ' • ' . get_string('quiz_remote_active_count', 'mod_neurolearn', (int) ($remotestatus['active_custom_count'] ?? 0));
}

echo html_writer::start_div("alert {$statusclass} d-flex flex-wrap justify-content-between align-items-center mb-4 py-2 px-3");
echo html_writer::tag('div',
    html_writer::tag('strong', $statustext) .
    html_writer::tag('span', ' (' . get_string('quiz_local_count', 'mod_neurolearn', $activecount) . ')', ['class' => 'text-muted small ms-1'])
);
echo html_writer::link(
    new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'sync', 'sesskey' => sesskey()]),
    '🔄 ' . get_string('quiz_sync_now', 'mod_neurolearn'),
    ['class' => 'btn btn-outline-primary btn-sm']
);
echo html_writer::end_div();

// Action buttons bar.
if ($action === 'list') {
    echo html_writer::start_div('d-flex flex-wrap gap-2 mb-4');
    echo html_writer::link(
        new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'add']),
        '+ ' . get_string('quiz_add_question', 'mod_neurolearn'),
        ['class' => 'btn btn-primary btn-sm']
    ) . ' ';
    echo html_writer::link(
        new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'import']),
        '⬆ ' . get_string('quiz_import_btn', 'mod_neurolearn'),
        ['class' => 'btn btn-outline-success btn-sm']
    ) . ' ';
    echo html_writer::link(
        new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'template', 'format' => 'csv']),
        '⬇ CSV',
        ['class' => 'btn btn-outline-secondary btn-sm']
    ) . ' ';
    echo html_writer::link(
        new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'template', 'format' => 'json']),
        '⬇ JSON',
        ['class' => 'btn btn-outline-secondary btn-sm']
    ) . ' ';
    echo html_writer::link(
        new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'template', 'format' => 'aiken']),
        '⬇ Aiken',
        ['class' => 'btn btn-outline-secondary btn-sm']
    );
    echo html_writer::end_div();
}

// Render add/edit form.
if ($qform !== null) {
    echo html_writer::start_div('card border-0 shadow-sm mb-4');
    echo html_writer::start_div('card-body p-4');
    $qform->display();
    echo html_writer::end_div();
    echo html_writer::end_div();
}

// Render import form + dry-run preview.
if ($importform !== null) {
    echo html_writer::start_div('card border-0 shadow-sm mb-4');
    echo html_writer::start_div('card-body p-4');
    echo html_writer::tag('p', get_string('quiz_import_help_plain', 'mod_neurolearn'), ['class' => 'text-muted small']);
    $importform->display();

    if ($importpreview !== null) {
        echo html_writer::tag('hr', '');
        echo html_writer::tag('h4', get_string('quiz_import_preview_title', 'mod_neurolearn') . ' (' . strtoupper($importpreview['detected_format']) . ')', ['class' => 'h5 mt-3']);

        if (!empty($importpreview['errors'])) {
            $errlist = html_writer::start_tag('ul', ['class' => 'mb-0']);
            foreach ($importpreview['errors'] as $err) {
                $errlist .= html_writer::tag('li', s($err));
            }
            $errlist .= html_writer::end_tag('ul');
            echo html_writer::div(
                html_writer::tag('strong', get_string('quiz_import_errors_found', 'mod_neurolearn')) . $errlist,
                'alert alert-danger'
            );
        }

        if (!empty($importpreview['questions'])) {
            $ptable = new html_table();
            $ptable->attributes['class'] = 'table table-sm table-bordered';
            $ptable->head = ['#', get_string('quiz_field_question', 'mod_neurolearn'), get_string('quiz_field_correct', 'mod_neurolearn'), get_string('quiz_field_difficulty', 'mod_neurolearn'), get_string('quiz_field_topic', 'mod_neurolearn')];
            foreach ($importpreview['questions'] as $idx => $pq) {
                $ptable->data[] = [
                    $idx + 1,
                    s($pq['question_text']),
                    s($pq['correct_answer']),
                    s($pq['difficulty']),
                    s($pq['topic']),
                ];
            }
            echo html_writer::table($ptable);

            $confirmurl = new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'confirmimport']);
            echo html_writer::start_tag('form', ['method' => 'post', 'action' => $confirmurl->out(false), 'class' => 'mt-3']);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'importmode', 'value' => s($importmode)]);
            echo html_writer::empty_tag('input', [
                'type' => 'hidden',
                'name' => 'payloadjson',
                'value' => json_encode($importpreview['questions'], JSON_UNESCAPED_UNICODE),
            ]);
            echo html_writer::tag('button',
                '✓ ' . get_string('quiz_import_confirm_btn', 'mod_neurolearn', count($importpreview['questions'])),
                ['type' => 'submit', 'class' => 'btn btn-success']
            );
            echo html_writer::end_tag('form');
        }
    }
    echo html_writer::end_div();
    echo html_writer::end_div();
}

// Render list table when in list mode.
if ($action === 'list') {
    echo html_writer::start_div('card border-0 shadow-sm mb-4');
    echo html_writer::start_div('card-body p-4');

    if (empty($questions)) {
        echo html_writer::div(get_string('quiz_empty_bank', 'mod_neurolearn'), 'alert alert-info mb-0');
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'table table-hover align-middle mb-0';
        $table->head = [
            '#',
            get_string('quiz_field_question', 'mod_neurolearn'),
            get_string('quiz_field_correct', 'mod_neurolearn'),
            get_string('quiz_field_topic', 'mod_neurolearn'),
            get_string('quiz_field_difficulty', 'mod_neurolearn'),
            get_string('quiz_field_status', 'mod_neurolearn'),
            get_string('quiz_actions', 'mod_neurolearn'),
        ];

        foreach ($questions as $idx => $q) {
            $isactive = !empty($q->active);
            $statusbadge = $isactive
                ? html_writer::tag('span', get_string('quiz_status_active', 'mod_neurolearn'), ['class' => 'badge bg-success badge-success'])
                : html_writer::tag('span', get_string('quiz_status_inactive', 'mod_neurolearn'), ['class' => 'badge bg-secondary badge-secondary']);

            $editlink = html_writer::link(
                new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'edit', 'questionid' => $q->id]),
                get_string('edit'),
                ['class' => 'btn btn-outline-primary btn-sm']
            );
            $togglelink = html_writer::link(
                new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'toggle', 'questionid' => $q->id, 'sesskey' => sesskey()]),
                $isactive ? get_string('quiz_disable', 'mod_neurolearn') : get_string('quiz_enable', 'mod_neurolearn'),
                ['class' => 'btn btn-outline-secondary btn-sm']
            );
            $deletelink = html_writer::link(
                new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $cm->id, 'action' => 'delete', 'questionid' => $q->id, 'sesskey' => sesskey()]),
                get_string('delete'),
                ['class' => 'btn btn-outline-danger btn-sm']
            );

            $table->data[] = [
                $idx + 1,
                html_writer::tag('strong', s($q->question_text)),
                s($q->correct_answer),
                s($q->topic),
                s($q->difficulty),
                $statusbadge,
                $editlink . ' ' . $togglelink . ' ' . $deletelink,
            ];
        }

        echo html_writer::table($table);
    }

    echo html_writer::end_div();
    echo html_writer::end_div();
}

// Footer navigation buttons.
echo html_writer::div(
    html_writer::link(
        new moodle_url('/mod/neurolearn/view.php', ['id' => $cm->id]),
        '← ' . get_string('back_to_reading', 'mod_neurolearn'),
        ['class' => 'btn btn-outline-secondary']
    ) . ' ' .
    html_writer::link(
        new moodle_url('/mod/neurolearn/report.php', ['id' => $cm->id]),
        '📊 ' . get_string('view_dashboard', 'mod_neurolearn'),
        ['class' => 'btn btn-outline-primary']
    ),
    'mt-3'
);

echo $OUTPUT->footer();
