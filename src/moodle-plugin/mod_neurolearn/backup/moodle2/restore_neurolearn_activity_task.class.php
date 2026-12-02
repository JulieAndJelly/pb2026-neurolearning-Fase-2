<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Restore task for mod_neurolearn.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/neurolearn/backup/moodle2/restore_neurolearn_stepslib.php');

class restore_neurolearn_activity_task extends restore_activity_task {

    /**
     * No specific settings.
     */
    protected function define_my_settings() {
    }

    /**
     * Define the restore steps.
     */
    protected function define_my_steps() {
        $this->add_step(new restore_neurolearn_activity_structure_step('neurolearn_structure', 'neurolearn.xml'));
    }

    /**
     * Contents to decode.
     *
     * @return array
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content('neurolearn', ['intro', 'reading_content'], 'neurolearn'),
        ];
    }

    /**
     * Rules to decode links.
     *
     * @return array
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('NEUROLEARNVIEWBYID', '/mod/neurolearn/view.php?id=$1', 'course_module'),
            new restore_decode_rule('NEUROLEARNINDEX', '/mod/neurolearn/index.php?id=$1', 'course'),
        ];
    }

    /**
     * Restore log rules.
     *
     * @return array
     */
    public static function define_restore_log_rules() {
        return [
            new restore_log_rule('neurolearn', 'view', 'view.php?id={course_module}', '{neurolearn}'),
        ];
    }
}
