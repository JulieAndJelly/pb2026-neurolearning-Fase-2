<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Event for when a NeuroLearn course module is viewed.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn\event;

defined('MOODLE_INTERNAL') || die();

class course_module_viewed extends \core\event\course_module_viewed {

    /**
     * Initialize event data.
     */
    protected function init() {
        $this->data['objecttable'] = 'neurolearn';
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
    }

    /**
     * Returns description of what happened.
     *
     * @return string
     */
    public function get_description() {
        return "El usuario con id '{$this->userid}' visualizó la actividad NeuroLearn con id '{$this->objectid}' en el curso '{$this->courseid}'.";
    }

    /**
     * Return legacy url.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/neurolearn/view.php', ['id' => $this->contextinstanceid]);
    }
}
