<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Form for adding and editing a NeuroLearn activity instance.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

class mod_neurolearn_mod_form extends moodleform_mod {

    public function definition() {
        $mform = $this->_form;

        // ---------------------------------------------------------------------
        // 1. Configuración General
        // ---------------------------------------------------------------------
        $mform->addElement('header', 'general', get_string('general', 'mod_neurolearn'));

        $mform->addElement('text', 'name', get_string('name', 'mod_neurolearn'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $this->standard_intro_elements();

        // ---------------------------------------------------------------------
        // 2. Contenido de Lectura Educativa
        // ---------------------------------------------------------------------
        $mform->addElement('header', 'readinghdr', get_string('reading_content', 'mod_neurolearn'));

        $mform->addElement('editor', 'reading_content_editor', get_string('reading_content', 'mod_neurolearn'), null, [
            'maxfiles' => 0,
            'maxbytes' => 0,
            'trusttext' => false,
            'noclean' => false
        ]);
        $mform->setType('reading_content_editor', PARAM_RAW);
        $mform->addHelpButton('reading_content_editor', 'reading_content', 'mod_neurolearn');
        $mform->addRule('reading_content_editor', null, 'required', null, 'client');

        // ---------------------------------------------------------------------
        // 3. Parámetros del Motor de Machine Learning
        // ---------------------------------------------------------------------
        $mform->addElement('header', 'mlparameters', get_string('settings_general', 'mod_neurolearn'));

        $mform->addElement('text', 'min_reading_time', get_string('min_reading_time', 'mod_neurolearn'));
        $mform->setType('min_reading_time', PARAM_INT);
        $mform->setDefault('min_reading_time', 60);
        $mform->addHelpButton('min_reading_time', 'min_reading_time', 'mod_neurolearn');

        $threshold_options = [
            '0.25' => '0.25 (Muy tolerante - Pocos microquices)',
            '0.40' => '0.40 (Recomendado - Balance neurocognitivo)',
            '0.55' => '0.55 (Sensible - Detecta fatiga temprana)',
            '0.70' => '0.70 (Alta exigencia de foco continuo)'
        ];
        $mform->addElement('select', 'attention_threshold', get_string('attention_threshold', 'mod_neurolearn'), $threshold_options);
        $mform->setDefault('attention_threshold', '0.40');
        $mform->addHelpButton('attention_threshold', 'attention_threshold', 'mod_neurolearn');

        // ---------------------------------------------------------------------
        // 3b. Parámetros de Active Recall y Banco de Quizzes Personalizados (v3)
        // ---------------------------------------------------------------------
        $mform->addElement('header', 'activerecallhdr', get_string('active_recall_settings', 'mod_neurolearn'));

        $source_options = [
            'custom_only' => get_string('quiz_source_custom_only', 'mod_neurolearn'),
            'custom_with_fallback' => get_string('quiz_source_custom_fallback', 'mod_neurolearn'),
        ];
        $mform->addElement('select', 'quiz_source_mode', get_string('quiz_source_mode', 'mod_neurolearn'), $source_options);
        $mform->setDefault('quiz_source_mode', 'custom_only');
        $mform->addHelpButton('quiz_source_mode', 'quiz_source_mode', 'mod_neurolearn');

        $mform->addElement('text', 'cooldown_seconds', get_string('cooldown_seconds', 'mod_neurolearn'));
        $mform->setType('cooldown_seconds', PARAM_INT);
        $mform->setDefault('cooldown_seconds', 90);
        $mform->addHelpButton('cooldown_seconds', 'cooldown_seconds', 'mod_neurolearn');

        $mform->addElement('text', 'max_interventions', get_string('max_interventions', 'mod_neurolearn'));
        $mform->setType('max_interventions', PARAM_INT);
        $mform->setDefault('max_interventions', 4);
        $mform->addHelpButton('max_interventions', 'max_interventions', 'mod_neurolearn');

        $mform->addElement('advcheckbox', 'allow_repeat_questions', get_string('allow_repeat_questions', 'mod_neurolearn'));
        $mform->setDefault('allow_repeat_questions', 0);
        $mform->addHelpButton('allow_repeat_questions', 'allow_repeat_questions', 'mod_neurolearn');

        // ---------------------------------------------------------------------
        // 4. Elementos estándar de Moodle (Calificación, Grupos, Restricciones)
        // ---------------------------------------------------------------------
        $this->standard_grading_coursemodule_elements();
        $this->standard_coursemodule_elements();

        // 5. Botones de acción
        $this->add_action_buttons();
    }

    public function data_preprocessing(&$default_values) {
        parent::data_preprocessing($default_values);

        if ($this->current && !empty($this->current->id)) {
            $default_values['reading_content_editor'] = [
                'text' => $this->current->reading_content ?? '',
                'format' => $this->current->reading_format ?? FORMAT_HTML
            ];
        }
    }

    /**
     * Validate the activity parameters before saving.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (isset($data['min_reading_time']) && (int) $data['min_reading_time'] < 0) {
            $errors['min_reading_time'] = get_string('error_min_reading_time', 'mod_neurolearn');
        }

        if (isset($data['attention_threshold'])) {
            $threshold = (float) $data['attention_threshold'];
            if ($threshold < 0.10 || $threshold > 0.90) {
                $errors['attention_threshold'] = get_string('error_attention_threshold', 'mod_neurolearn');
            }
        }

        if (isset($data['grade']) && (float) $data['grade'] <= 0) {
            $errors['grade'] = get_string('error_grade', 'mod_neurolearn');
        }

        if (isset($data['cooldown_seconds'])) {
            $cd = (int) $data['cooldown_seconds'];
            if ($cd < 30 || $cd > 600) {
                $errors['cooldown_seconds'] = get_string('error_cooldown_seconds', 'mod_neurolearn');
            }
        }

        if (isset($data['max_interventions'])) {
            $maxint = (int) $data['max_interventions'];
            if ($maxint < 0 || $maxint > 20) {
                $errors['max_interventions'] = get_string('error_max_interventions', 'mod_neurolearn');
            }
        }

        return $errors;
    }
}
