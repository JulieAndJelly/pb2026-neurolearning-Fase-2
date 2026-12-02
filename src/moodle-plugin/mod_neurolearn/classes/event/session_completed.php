<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Event fired when a NeuroLearn reading session is completed.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn\event;

defined('MOODLE_INTERNAL') || die();

class session_completed extends \core\event\base {

    /**
     * Initialize event data.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'neurolearn';
    }

    /**
     * Human readable name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_session_completed', 'mod_neurolearn');
    }

    /**
     * Description of what happened.
     *
     * @return string
     */
    public function get_description() {
        $session = isset($this->other['sessionid']) ? $this->other['sessionid'] : '?';
        return "The user with id '{$this->userid}' completed a NeuroLearn reading session '{$session}' " .
            "for the activity with id '{$this->objectid}' in the course with id '{$this->courseid}'.";
    }

    /**
     * URL of the activity.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/neurolearn/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Mapping for restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'neurolearn', 'restore' => 'neurolearn'];
    }
}
