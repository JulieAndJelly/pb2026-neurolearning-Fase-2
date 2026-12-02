<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Standard module index page for NeuroLearn activities.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/neurolearn/lib.php');

$id = required_param('id', PARAM_INT); // Course ID.

$course = $DB->get_record('course', ['id' => $id], '*', MUST_EXIST);
require_course_login($course, true);

$PAGE->set_url('/mod/neurolearn/index.php', ['id' => $id]);
$PAGE->set_title(format_string($course->fullname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context(context_course::instance($course->id));

$modinfo = get_fast_modinfo($course);
$instances = $modinfo->get_instances_of('neurolearn');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('modulenameplural', 'mod_neurolearn'));

if (empty($instances)) {
    echo $OUTPUT->notification(get_string('noneurolearns', 'mod_neurolearn'), 'notifyinfo');
} else {
    $table = new html_table();
    $table->attributes['class'] = 'table table-hover';
    $table->head = [
        get_string('name'),
        get_string('section'),
        get_string('actions'),
    ];

    foreach ($instances as $cm) {
        if (!$cm->uservisible) {
            continue;
        }

        $actions = html_writer::link(
            new moodle_url('/mod/neurolearn/view.php', ['id' => $cm->id]),
            get_string('view')
        );

        if (has_capability('mod/neurolearn:viewreports', $cm->context)) {
            $actions .= ' | ' . html_writer::link(
                new moodle_url('/mod/neurolearn/report.php', ['id' => $cm->id]),
                get_string('view_dashboard', 'mod_neurolearn')
            );
        }

        $table->data[] = [
            html_writer::link(
                new moodle_url('/mod/neurolearn/view.php', ['id' => $cm->id]),
                format_string($cm->name)
            ),
            $cm->sectionnum,
            $actions,
        ];
    }

    echo html_writer::table($table);
}

echo $OUTPUT->footer();
