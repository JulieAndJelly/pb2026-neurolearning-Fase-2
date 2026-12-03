<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Form for creating or editing a single flat Active Recall question (Tema X).
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class question_form extends \moodleform {

    public function definition() {
        $mform = $this->_form;
        $custom = $this->_customdata ?? [];
        $cmid = (int) ($custom['cmid'] ?? 0);
        $questionid = (int) ($custom['questionid'] ?? 0);
        $defaulttopic = (string) ($custom['defaulttopic'] ?? 'General');

        $mform->addElement('hidden', 'id', $cmid);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('hidden', 'action', 'save');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('hidden', 'questionid', $questionid);
        $mform->setType('questionid', PARAM_INT);

        $mform->addElement('header', 'qhdr', $questionid > 0
            ? get_string('quiz_edit_question', 'mod_neurolearn')
            : get_string('quiz_add_question', 'mod_neurolearn'));

        $mform->addElement('textarea', 'question_text', get_string('quiz_field_question', 'mod_neurolearn'), [
            'rows' => 3,
            'cols' => 70,
            'maxlength' => 1000,
        ]);
        $mform->setType('question_text', PARAM_RAW_TRIMMED);
        $mform->addRule('question_text', null, 'required', null, 'client');

        $optionlabels = ['A', 'B', 'C', 'D', 'E', 'F'];
        foreach ($optionlabels as $idx => $letter) {
            $fieldname = 'option_' . $idx;
            $label = get_string('quiz_field_option', 'mod_neurolearn', $letter);
            $mform->addElement('text', $fieldname, $label, ['size' => 70, 'maxlength' => 500]);
            $mform->setType($fieldname, PARAM_RAW_TRIMMED);
            if ($idx < 2) {
                $mform->addRule($fieldname, null, 'required', null, 'client');
            }
        }

        $correctchoices = [
            0 => get_string('quiz_field_option', 'mod_neurolearn', 'A'),
            1 => get_string('quiz_field_option', 'mod_neurolearn', 'B'),
            2 => get_string('quiz_field_option', 'mod_neurolearn', 'C'),
            3 => get_string('quiz_field_option', 'mod_neurolearn', 'D'),
            4 => get_string('quiz_field_option', 'mod_neurolearn', 'E'),
            5 => get_string('quiz_field_option', 'mod_neurolearn', 'F'),
        ];
        $mform->addElement('select', 'correct_index', get_string('quiz_field_correct', 'mod_neurolearn'), $correctchoices);
        $mform->setType('correct_index', PARAM_INT);
        $mform->setDefault('correct_index', 0);

        $difficulties = [
            'Facil' => get_string('difficulty_easy', 'mod_neurolearn'),
            'Media' => get_string('difficulty_medium', 'mod_neurolearn'),
            'Dificil' => get_string('difficulty_hard', 'mod_neurolearn'),
        ];
        $mform->addElement('select', 'difficulty', get_string('quiz_field_difficulty', 'mod_neurolearn'), $difficulties);
        $mform->setDefault('difficulty', 'Media');

        $mform->addElement('text', 'topic', get_string('quiz_field_topic', 'mod_neurolearn'), ['size' => 50, 'maxlength' => 100]);
        $mform->setType('topic', PARAM_TEXT);
        $mform->setDefault('topic', $defaulttopic);

        $mform->addElement('textarea', 'explanation', get_string('quiz_field_explanation', 'mod_neurolearn'), [
            'rows' => 2,
            'cols' => 70,
            'maxlength' => 1000,
        ]);
        $mform->setType('explanation', PARAM_RAW_TRIMMED);

        $mform->addElement('advcheckbox', 'active', get_string('quiz_field_active', 'mod_neurolearn'));
        $mform->setDefault('active', 1);

        $this->add_action_buttons(true, get_string('quiz_save_question', 'mod_neurolearn'));
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $qtext = trim((string) ($data['question_text'] ?? ''));
        if (mb_strlen($qtext) < 3) {
            $errors['question_text'] = get_string('error_quiz_question_short', 'mod_neurolearn');
        }

        $options = [];
        $seen = [];
        $indexmap = [];
        for ($i = 0; $i < 6; $i++) {
            $val = trim((string) ($data['option_' . $i] ?? ''));
            if ($val === '') {
                continue;
            }
            $lower = mb_strtolower($val);
            if (isset($seen[$lower])) {
                $errors['option_' . $i] = get_string('error_quiz_duplicate_option', 'mod_neurolearn');
            }
            $seen[$lower] = true;
            $indexmap[$i] = count($options);
            $options[] = $val;
        }

        if (count($options) < 2) {
            $errors['option_1'] = get_string('error_quiz_min_options', 'mod_neurolearn');
        }

        $selectedraw = (int) ($data['correct_index'] ?? -1);
        if (!isset($indexmap[$selectedraw])) {
            $errors['correct_index'] = get_string('error_quiz_correct_empty', 'mod_neurolearn');
        }

        return $errors;
    }
}
