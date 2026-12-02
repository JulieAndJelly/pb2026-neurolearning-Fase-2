<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Backup task for mod_neurolearn.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/neurolearn/backup/moodle2/backup_neurolearn_stepslib.php');

class backup_neurolearn_activity_task extends backup_activity_task {

    /**
     * No specific settings.
     */
    protected function define_my_settings() {
    }

    /**
     * Define the backup steps.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_neurolearn_activity_structure_step('neurolearn_structure', 'neurolearn.xml'));
    }

    /**
     * Encode content links.
     *
     * @param string $content
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;

        $base = preg_quote($CFG->wwwroot, '/');

        $search = [
            "/$base\/mod\/neurolearn\/index.php\?id=(\d+)/",
            "/$base\/mod\/neurolearn\/view.php\?id=(\d+)/",
        ];
        $replace = [
            '$@NEUROLEARNINDEX*$1$@',
            '$@NEUROLEARNVIEWBYID*$1$@',
        ];

        return preg_replace($search, $replace, $content);
    }
}
