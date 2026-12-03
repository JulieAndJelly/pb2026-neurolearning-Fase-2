<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Backup structure step for mod_neurolearn (includes v3 custom questions — Option B).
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
            'quiz_source_mode',
            'cooldown_seconds',
            'max_interventions',
            'allow_repeat_questions',
            'grade',
            'timecreated',
            'timemodified',
        ]);

        // Custom flat quiz bank (teacher content: ALWAYS backed up regardless of userinfo).
        $questions = new backup_nested_element('questions');
        $question = new backup_nested_element('question', ['id'], [
            'question_text',
            'options_json',
            'correct_index',
            'correct_answer',
            'difficulty',
            'topic',
            'explanation',
            'sortorder',
            'active',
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

        $neurolearn->add_child($questions);
        $questions->add_child($question);

        $neurolearn->add_child($grades);
        $grades->add_child($grade);

        $neurolearn->set_source_table('neurolearn', ['id' => backup::VAR_ACTIVITYID]);
        $question->set_source_table('neurolearn_questions', ['neurolearn_id' => backup::VAR_PARENTID]);

        if ($userinfo) {
            $grade->set_source_table('neurolearn_grades', ['neurolearn_id' => backup::VAR_PARENTID]);
        }

        return $this->prepare_activity_structure($neurolearn);
    }
}
