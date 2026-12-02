<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Event observer for NeuroLearn activity events.
 *
 * Note: course_module_viewed is triggered directly from view.php and logged by
 * Moodle's standard logstore; it does not need an observer. The observer below
 * reacts to the plugin's own session_completed event to keep completion in sync.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

class observer {

    /**
     * React to a completed reading session and update completion state.
     *
     * @param \mod_neurolearn\event\session_completed $event
     */
    public static function session_completed(\mod_neurolearn\event\session_completed $event) {
        global $DB;

        $cm = get_coursemodule_from_instance('neurolearn', $event->objectid, $event->courseid);
        if (!$cm) {
            return;
        }

        $course = $DB->get_record('course', ['id' => $event->courseid], '*', MUST_EXIST);
        \neurolearn_mark_completion($course, $cm, $event->userid);
    }
}
