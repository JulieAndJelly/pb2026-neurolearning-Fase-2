<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Core library functions for NeuroLearn Activity Module.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Indicates module features.
 *
 * @param string $feature Feature constant
 * @return mixed True if yes, null if not
 */
function neurolearn_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;
        case FEATURE_COMPLETION_HAS_RULES:
            return true;
        case FEATURE_GRADE_OUTCOMES:
            // Outcomes are not implemented by this activity.
            return false;
        default:
            return null;
    }
}

/**
 * Extract only the real database columns from the form data.
 *
 * moodleform_mod returns many course-module fields (instance, cmidnumber,
 * introeditor, completion*, groups, etc.) that are not columns of the
 * neurolearn table. Passing them directly to insert_record()/update_record()
 * would raise an invalid-field error, so they are filtered here.
 *
 * @param stdClass $data
 * @return stdClass
 */
function neurolearn_clean_form_data($data) {
    $fields = [
        'course', 'name', 'intro', 'introformat',
        'reading_content', 'reading_format',
        'min_reading_time', 'attention_threshold',
        'quiz_source_mode', 'cooldown_seconds', 'max_interventions',
        'allow_repeat_questions', 'quizzes_sync_pending', 'quizzes_last_sync',
        'grade',
        'timecreated', 'timemodified',
    ];

    $clean = new stdClass();
    foreach ($fields as $field) {
        if (isset($data->$field)) {
            $clean->$field = $data->$field;
        }
    }

    return $clean;
}

/**
 * Adds a new instance of neurolearn into the database.
 *
 * @param stdClass $neurolearn An object from the form in mod_form.php
 * @param mod_neurolearn_mod_form $mform
 * @return int The id of the newly inserted neurolearn record
 */
function neurolearn_add_instance($neurolearn, $mform = null) {
    global $DB;

    $neurolearn->timecreated = time();
    $neurolearn->timemodified = $neurolearn->timecreated;

    // Convert the intro and reading editors into their database fields.
    if (isset($neurolearn->introeditor)) {
        $neurolearn->intro = $neurolearn->introeditor['text'];
        $neurolearn->introformat = $neurolearn->introeditor['format'];
    }
    if (isset($neurolearn->reading_content_editor)) {
        $neurolearn->reading_content = $neurolearn->reading_content_editor['text'];
        $neurolearn->reading_format = $neurolearn->reading_content_editor['format'];
    }

    $cmidnumber = $neurolearn->cmidnumber ?? '';
    $clean = neurolearn_clean_form_data($neurolearn);
    $id = $DB->insert_record('neurolearn', $clean);

    $clean->id = $id;
    $clean->cmidnumber = $cmidnumber;
    neurolearn_grade_item_update($clean);

    return $id;
}

/**
 * Updates an instance of the neurolearn in the database.
 *
 * @param stdClass $neurolearn An object from the form in mod_form.php
 * @param mod_neurolearn_mod_form $mform
 * @return bool True if successful, false otherwise
 */
function neurolearn_update_instance($neurolearn, $mform = null) {
    global $DB;

    $neurolearn->timemodified = time();

    if (isset($neurolearn->introeditor)) {
        $neurolearn->intro = $neurolearn->introeditor['text'];
        $neurolearn->introformat = $neurolearn->introeditor['format'];
    }
    if (isset($neurolearn->reading_content_editor)) {
        $neurolearn->reading_content = $neurolearn->reading_content_editor['text'];
        $neurolearn->reading_format = $neurolearn->reading_content_editor['format'];
    }

    $cmidnumber = $neurolearn->cmidnumber ?? '';
    $clean = neurolearn_clean_form_data($neurolearn);
    $clean->id = $neurolearn->instance;

    $result = $DB->update_record('neurolearn', $clean);

    $clean->cmidnumber = $cmidnumber;
    neurolearn_grade_item_update($clean);

    return $result;
}

/**
 * Removes an instance of the neurolearn from the database.
 *
 * @param int $id Id of the module instance
 * @return bool True if successful, false otherwise
 */
function neurolearn_delete_instance($id) {
    global $DB;

    if (!$neurolearn = $DB->get_record('neurolearn', ['id' => $id])) {
        return false;
    }

    // Delete the Gradebook item, custom questions and local grade records.
    neurolearn_grade_item_delete($neurolearn);
    $DB->delete_records('neurolearn_questions', ['neurolearn_id' => $id]);
    $DB->delete_records('neurolearn_grades', ['neurolearn_id' => $id]);

    // Soft-delete remote copy in FastAPI (best effort; does not block deletion).
    \mod_neurolearn\api_client::sync_activity_quizzes((int) $id, (int) $neurolearn->course, []);

    // Delete the activity instance.
    $DB->delete_records('neurolearn', ['id' => $id]);

    return true;
}

/**
 * Adds native activity navigation tabs (Moodle 4.x / 5.x secondary navigation):
 *  - "Quizzes (Active Recall)" -> quizzes.php (requires mod/neurolearn:manage)
 *  - "Dashboard Analítico" -> report.php (requires mod/neurolearn:viewreports)
 *
 * @param settings_navigation $settingsnav
 * @param navigation_node $neurolearnnode
 */
function neurolearn_extend_settings_navigation(settings_navigation $settingsnav, navigation_node $neurolearnnode) {
    global $PAGE;

    if (empty($PAGE->cm)) {
        return;
    }

    $context = context_module::instance($PAGE->cm->id);

    if (has_capability('mod/neurolearn:manage', $context)) {
        $quizzesurl = new moodle_url('/mod/neurolearn/quizzes.php', ['id' => $PAGE->cm->id]);
        $neurolearnnode->add(
            get_string('quizzes_tab_nav', 'mod_neurolearn'),
            $quizzesurl,
            navigation_node::TYPE_SETTING,
            null,
            'mod_neurolearn_quizzes'
        );
    }

    if (has_capability('mod/neurolearn:viewreports', $context)) {
        $reporturl = new moodle_url('/mod/neurolearn/report.php', ['id' => $PAGE->cm->id]);
        $neurolearnnode->add(
            get_string('view_dashboard', 'mod_neurolearn'),
            $reporturl,
            navigation_node::TYPE_SETTING,
            null,
            'mod_neurolearn_report'
        );
    }
}

/**
 * Create or update the grade item for given neurolearn activity.
 *
 * @param stdClass $neurolearn object with extra cmidnumber
 * @param mixed $grades optional array/object of grade(s); 'reset' means reset grades in gradebook
 * @return int 0 if ok, error code otherwise
 */
function neurolearn_grade_item_update($neurolearn, $grades = null) {
    $params = [
        'itemname' => $neurolearn->name,
        'idnumber' => $neurolearn->cmidnumber ?? '',
        'gradetype' => GRADE_TYPE_VALUE,
        'grademax' => isset($neurolearn->grade) ? (float) $neurolearn->grade : 100.0,
        'grademin' => 0,
    ];

    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }

    return grade_update('mod/neurolearn', $neurolearn->course, 'mod', 'neurolearn', $neurolearn->id, 0, $grades, $params);
}

/**
 * Delete grade item for given neurolearn activity.
 *
 * @param stdClass $neurolearn
 * @return int 0 if ok, error code otherwise
 */
function neurolearn_grade_item_delete($neurolearn) {
    return grade_update('mod/neurolearn', $neurolearn->course, 'mod', 'neurolearn', $neurolearn->id, 0, null, ['deleted' => 1]);
}

/**
 * Update neurolearn activity grades in Gradebook.
 *
 * @param stdClass $neurolearn
 * @param int $userid specific user only, 0 means all
 * @param bool $nullifnone return null if grade does not exist
 */
function neurolearn_update_grades($neurolearn, $userid = 0, $nullifnone = true) {
    global $DB;

    if ($userid > 0) {
        $record = $DB->get_record('neurolearn_grades', [
            'neurolearn_id' => $neurolearn->id,
            'userid' => $userid,
        ]);
        if ($record) {
            $grade = (object) ['userid' => $userid, 'rawgrade' => $record->final_grade];
            neurolearn_grade_item_update($neurolearn, [$userid => $grade]);
        } else if ($nullifnone) {
            $grade = (object) ['userid' => $userid, 'rawgrade' => null];
            neurolearn_grade_item_update($neurolearn, [$userid => $grade]);
        }
        return;
    }

    $grades = [];
    $records = $DB->get_records('neurolearn_grades', ['neurolearn_id' => $neurolearn->id]);
    foreach ($records as $record) {
        $grades[$record->userid] = (object) [
            'userid' => $record->userid,
            'rawgrade' => $record->final_grade,
        ];
    }

    neurolearn_grade_item_update($neurolearn, $grades);
}

/**
 * Custom helper to persist and sync a student grade after an adaptive session.
 *
 * The final grade is calculated on the server (never trusted from the client)
 * and clamped to the activity's grademax.
 *
 * @param int $neurolearn_id
 * @param int $userid
 * @param float $attention_avg
 * @param int $quizzes_ans
 * @param int $quizzes_cor
 * @param float $final_grade
 * @return bool
 */
function neurolearn_save_student_grade($neurolearn_id, $userid, $attention_avg, $quizzes_ans, $quizzes_cor, $final_grade) {
    global $DB;

    $neurolearn = $DB->get_record('neurolearn', ['id' => $neurolearn_id], '*', MUST_EXIST);
    $grademax = (isset($neurolearn->grade) && (float) $neurolearn->grade > 0) ? (float) $neurolearn->grade : 100.0;
    $final_grade = max(0.0, min($grademax, (float) $final_grade));

    $existing = $DB->get_record('neurolearn_grades', [
        'neurolearn_id' => $neurolearn_id,
        'userid' => $userid,
    ]);

    $data = new stdClass();
    $data->neurolearn_id = $neurolearn_id;
    $data->userid = $userid;
    $data->attention_average = round((float) $attention_avg, 2);
    $data->quizzes_answered = (int) $quizzes_ans;
    $data->quizzes_correct = (int) $quizzes_cor;
    $data->final_grade = round($final_grade, 2);
    $data->timemodified = time();

    if ($existing) {
        $data->id = $existing->id;
        $DB->update_record('neurolearn_grades', $data);
    } else {
        $DB->insert_record('neurolearn_grades', $data);
    }

    neurolearn_update_grades($neurolearn, $userid);

    return true;
}

/**
 * Resets user data for this activity when a course is reset.
 *
 * @param stdClass $data Course reset data
 * @return array Status messages
 */
function neurolearn_reset_userdata($data) {
    global $DB;

    $status = [];
    $componentstr = get_string('modulenameplural', 'mod_neurolearn');

    $instanceids = $DB->get_fieldset_select('neurolearn', 'id', 'course = ?', [$data->courseid]);
    if (!empty($instanceids)) {
        list($insql, $params) = $DB->get_in_or_equal($instanceids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('neurolearn_grades', "neurolearn_id $insql", $params);

        foreach ($instanceids as $instanceid) {
            grade_update('mod/neurolearn', $data->courseid, 'mod', 'neurolearn', $instanceid, 0, null, ['reset' => true]);
        }

        $status[] = [
            'component' => $componentstr,
            'item' => get_string('reset_grades', 'mod_neurolearn'),
            'error' => false,
        ];
    }

    // Reset completion state for all NeuroLearn modules in the course.
    $cmids = $DB->get_fieldset_sql(
        "SELECT cm.id
           FROM {course_modules} cm
           JOIN {modules} m ON m.id = cm.module
          WHERE m.name = :modname AND cm.course = :courseid",
        ['modname' => 'neurolearn', 'courseid' => $data->courseid]
    );
    if (!empty($cmids)) {
        list($cmsql, $cmparams) = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('course_modules_completion', "coursemoduleid $cmsql", $cmparams);

        $status[] = [
            'component' => $componentstr,
            'item' => get_string('reset_completion', 'mod_neurolearn'),
            'error' => false,
        ];
    }

    return $status;
}

/**
 * Returns the completion state for a user in this activity.
 *
 * Supports grade-based custom completion: a student is considered complete
 * when a synced grade record exists.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param int $userid
 * @param bool $type
 * @return bool
 */
function neurolearn_get_completion_state($course, $cm, $userid, $type) {
    global $DB;

    // View completion is handled by Moodle core (FEATURE_COMPLETION_TRACKS_VIEWS).
    if (empty($cm->completion)) {
        return $type;
    }

    // If completion is configured to require a grade, check the local grade
    // table. completiongradeitemnumber can be 0 (first grade item) or a
    // numeric string depending on the DB driver, so it is compared loosely.
    $uses_grade = !empty($cm->completionusegrade)
        || (isset($cm->completiongradeitemnumber)
            && $cm->completiongradeitemnumber !== null
            && $cm->completiongradeitemnumber !== ''
            && (int) $cm->completiongradeitemnumber >= 0);

    if ($uses_grade) {
        $grade = $DB->get_record('neurolearn_grades', [
            'neurolearn_id' => $cm->instance,
            'userid' => $userid,
        ]);
        if (!$grade) {
            return false;
        }
    }

    return $type;
}

/**
 * Marks the activity as viewed/completed for the given user.
 *
 * Called after a session is finalized so view completion is recorded even if
 * the user never returns to the activity page.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param int $userid
 */
function neurolearn_mark_completion($course, $cm, $userid) {
    $completion = new completion_info($course);
    if ($completion->is_enabled($cm) == COMPLETION_TRACKING_AUTOMATIC) {
        $completion->update_state($cm, COMPLETION_COMPLETE, $userid);
    }
}
