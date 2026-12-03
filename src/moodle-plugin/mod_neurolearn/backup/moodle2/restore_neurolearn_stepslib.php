<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Restore structure step for mod_neurolearn (restores custom questions & flags deferred sync).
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
        $paths[] = new restore_path_element('neurolearn_question', '/activity/neurolearn/questions/question');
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
        // Safe defaults when restoring backups created with v2.1.
        $data->quiz_source_mode = $data->quiz_source_mode ?? 'custom_only';
        $data->cooldown_seconds = isset($data->cooldown_seconds) ? (int) $data->cooldown_seconds : 90;
        $data->max_interventions = isset($data->max_interventions) ? (int) $data->max_interventions : 4;
        $data->allow_repeat_questions = isset($data->allow_repeat_questions) ? (int) $data->allow_repeat_questions : 0;
        // Option B mitigation: never make blocking cURL calls inside bulk restore;
        // flag pending so cron or first view synchronizes under the new activity_id.
        $data->quizzes_sync_pending = 0;
        $data->quizzes_last_sync = 0;
        $data->timecreated = time();
        $data->timemodified = time();

        $newitemid = $DB->insert_record('neurolearn', $data);
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Process a custom flat quiz question and mark parent activity for deferred FastAPI sync.
     *
     * @param array $data
     */
    protected function process_neurolearn_question($data) {
        global $DB;

        $data = (object) $data;
        unset($data->id);
        $newparentid = $this->get_new_parentid('neurolearn');
        $data->neurolearn_id = $newparentid;
        $data->timecreated = time();
        $data->timemodified = time();

        $DB->insert_record('neurolearn_questions', $data);

        // Mark parent activity pending sync so the new activity_id pushes its restored questions.
        $DB->set_field('neurolearn', 'quizzes_sync_pending', 1, ['id' => $newparentid]);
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
