<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * External function: finalize a NeuroLearn reading session.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

class finalize_session extends external_api {

    /**
     * Parameters for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'sessionid' => new external_value(PARAM_INT, 'Analytics session id'),
        ]);
    }

    /**
     * Finalize the session on the backend and persist the grade in Moodle.
     *
     * @param int $cmid
     * @param int $sessionid
     * @return array
     */
    public static function execute($cmid, $sessionid) {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'sessionid' => $sessionid,
        ]);

        $cm = get_coursemodule_from_id('neurolearn', $params['cmid'], 0, false, MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        $neurolearn = $DB->get_record('neurolearn', ['id' => $cm->instance], '*', MUST_EXIST);

        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/neurolearn:view', $context);

        // Only tracked users can finalize a tracked session. Teachers are also
        // allowed when the administrator explicitly enabled teacher tracking.
        $track_teachers = (bool) get_config('mod_neurolearn', 'track_teachers');
        $can_finalize = has_capability('mod/neurolearn:betracked', $context)
            || ($track_teachers && has_capability('mod/neurolearn:viewreports', $context));

        if (!$can_finalize) {
            throw new \moodle_exception('notallowed', 'mod_neurolearn');
        }

        // Server-to-server finalization: the backend verifies the HMAC, checks
        // ownership and computes the grade. The client is never trusted.
        $summary = \mod_neurolearn\api_client::finalize_session(
            $params['sessionid'],
            (int) $USER->id,
            (int) $neurolearn->id,
            (int) $course->id,
            (int) $neurolearn->min_reading_time,
            (float) ($neurolearn->grade ?? 100)
        );

        if ($summary === null) {
            throw new \moodle_exception('finalize_failed', 'mod_neurolearn');
        }

        if (empty($summary['completed'])) {
            throw new \moodle_exception('session_too_short', 'mod_neurolearn');
        }

        $saved = \neurolearn_save_student_grade(
            (int) $neurolearn->id,
            (int) $USER->id,
            (float) ($summary['attention_average'] ?? 0),
            (int) ($summary['quizzes_answered'] ?? 0),
            (int) ($summary['quizzes_correct'] ?? 0),
            (float) ($summary['final_grade'] ?? 0)
        );

        \neurolearn_mark_completion($course, $cm, (int) $USER->id);

        $event = \mod_neurolearn\event\session_completed::create([
            'objectid' => $neurolearn->id,
            'context' => $context,
            'other' => ['sessionid' => $params['sessionid']],
        ]);
        $event->trigger();

        return [
            'success' => (bool) $saved,
            'final_grade' => (float) ($summary['final_grade'] ?? 0),
            'grademax' => (float) ($neurolearn->grade ?? 100),
            'attention_average' => (float) ($summary['attention_average'] ?? 0),
            'quizzes_answered' => (int) ($summary['quizzes_answered'] ?? 0),
            'quizzes_correct' => (int) ($summary['quizzes_correct'] ?? 0),
            'message' => get_string('session_saved', 'mod_neurolearn'),
        ];
    }

    /**
     * Return structure for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the grade was saved'),
            'final_grade' => new external_value(PARAM_FLOAT, 'Final grade'),
            'grademax' => new external_value(PARAM_FLOAT, 'Grade maximum'),
            'attention_average' => new external_value(PARAM_FLOAT, 'Average attention score'),
            'quizzes_answered' => new external_value(PARAM_INT, 'Microquizzes answered'),
            'quizzes_correct' => new external_value(PARAM_INT, 'Microquizzes correct'),
            'message' => new external_value(PARAM_TEXT, 'Status message'),
        ]);
    }
}
