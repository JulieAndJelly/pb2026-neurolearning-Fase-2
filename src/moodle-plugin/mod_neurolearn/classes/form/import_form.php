<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Form for flat-file quiz upload (CSV / JSON / Aiken) with dry-run preview.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class import_form extends \moodleform {

    public function definition() {
        $mform = $this->_form;
        $custom = $this->_customdata ?? [];
        $cmid = (int) ($custom['cmid'] ?? 0);

        $mform->addElement('hidden', 'id', $cmid);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('hidden', 'action', 'import');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('header', 'importhdr', get_string('quiz_import_heading', 'mod_neurolearn'));

        $formats = [
            'auto' => get_string('quiz_format_auto', 'mod_neurolearn'),
            'csv' => 'CSV (.csv)',
            'json' => 'JSON (.json)',
            'aiken' => 'Aiken (.txt)',
        ];
        $mform->addElement('select', 'format', get_string('quiz_import_format', 'mod_neurolearn'), $formats);
        $mform->setDefault('format', 'auto');

        $modes = [
            'append' => get_string('quiz_import_mode_append', 'mod_neurolearn'),
            'replace' => get_string('quiz_import_mode_replace', 'mod_neurolearn'),
        ];
        $mform->addElement('select', 'importmode', get_string('quiz_import_mode', 'mod_neurolearn'), $modes);
        $mform->setDefault('importmode', 'append');

        $mform->addElement('filepicker', 'quizfile', get_string('quiz_import_file', 'mod_neurolearn'), null, [
            'maxbytes' => \mod_neurolearn\quiz_importer::MAX_FILE_BYTES,
            'accepted_types' => ['.csv', '.json', '.txt'],
        ]);
        $mform->addRule('quizfile', null, 'required', null, 'client');

        $this->add_action_buttons(true, get_string('quiz_import_preview_btn', 'mod_neurolearn'));
    }
}
