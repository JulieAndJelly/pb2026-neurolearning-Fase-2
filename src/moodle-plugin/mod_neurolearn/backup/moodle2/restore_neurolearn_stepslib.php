<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Restore structure step for mod_neurolearn.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

class restore_neurolearn_activity_structure_step extends restore_activity_structure_step {

    /**
     * Define the structure to restore.
     *
     * @return array
     */
    protected function define_structure() {
        $paths = [];
        $paths[] = new restore_path_element('neurolearn', '/activity/neurolearn');
        $paths[] = new restore_path_element('neurolearn_grade', '/activity/neurolearn/grades/grade');

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Process the activity instance.
     *
     * @param array $data
     */
    protected function process_neurolearn($data) {
        global $DB;

        $data = (object) $data;
        unset($data->id);
        $data->course = $this->get_courseid();
        $data->timecreated = time();
        $data->timemodified = time();

        $newitemid = $DB->insert_record('neurolearn', $data);
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Process a grade record.
     *
     * @param array $data
     */
    protected function process_neurolearn_grade($data) {
        global $DB;

        $data = (object) $data;
        unset($data->id);
        $data->neurolearn_id = $this->get_new_parentid('neurolearn');
        $data->userid = $this->get_mappingid('user', $data->userid);

        if (!empty($data->userid)) {
            $DB->insert_record('neurolearn_grades', $data);
        }
    }

    /**
     * After execute: restore embedded files.
     */
    protected function after_execute() {
        $this->add_related_files('mod_neurolearn', 'intro', null);
    }
}
