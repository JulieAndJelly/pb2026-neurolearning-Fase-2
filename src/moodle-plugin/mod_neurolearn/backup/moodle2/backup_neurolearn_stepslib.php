<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Backup structure step for mod_neurolearn.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

class backup_neurolearn_activity_structure_step extends backup_activity_structure_step {

    /**
     * Define the structure to back up.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $neurolearn = new backup_nested_element('neurolearn', ['id'], [
            'course',
            'name',
            'intro',
            'introformat',
            'reading_content',
            'reading_format',
            'min_reading_time',
            'attention_threshold',
            'grade',
            'timecreated',
            'timemodified',
        ]);

        $grades = new backup_nested_element('grades');
        $grade = new backup_nested_element('grade', ['id'], [
            'userid',
            'attention_average',
            'quizzes_answered',
            'quizzes_correct',
            'final_grade',
            'timemodified',
        ]);

        $neurolearn->add_child($grades);
        $grades->add_child($grade);

        $neurolearn->set_source_table('neurolearn', ['id' => backup::VAR_ACTIVITYID]);

        if ($userinfo) {
            $grade->set_source_table('neurolearn_grades', ['neurolearn_id' => backup::VAR_PARENTID]);
        }

        return $this->prepare_activity_structure($neurolearn);
    }
}
