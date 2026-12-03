<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Upgrade code for NeuroLearn module.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Execute mod_neurolearn upgrade from previous versions.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_neurolearn_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121500) {
        // 1. Añadir campos v3 de configuración neurocognitiva y sincronización a mdl_neurolearn.
        $table = new xmldb_table('neurolearn');

        $fields = [
            new xmldb_field('quiz_source_mode', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL, null, 'custom_only', 'attention_threshold'),
            new xmldb_field('cooldown_seconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '90', 'quiz_source_mode'),
            new xmldb_field('max_interventions', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '4', 'cooldown_seconds'),
            new xmldb_field('allow_repeat_questions', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'max_interventions'),
            new xmldb_field('quizzes_sync_pending', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'allow_repeat_questions'),
            new xmldb_field('quizzes_last_sync', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'quizzes_sync_pending'),
        ];

        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $syncindex = new xmldb_index('sync_pending_idx', XMLDB_INDEX_NOTUNIQUE, ['quizzes_sync_pending']);
        if (!$dbman->index_exists($table, $syncindex)) {
            $dbman->add_index($table, $syncindex);
        }

        // 2. Crear tabla mdl_neurolearn_questions (Opción B: Moodle como fuente de verdad).
        $qtable = new xmldb_table('neurolearn_questions');

        $qtable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $qtable->add_field('neurolearn_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $qtable->add_field('question_text', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $qtable->add_field('options_json', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $qtable->add_field('correct_index', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $qtable->add_field('correct_answer', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $qtable->add_field('difficulty', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'Media');
        $qtable->add_field('topic', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, 'General');
        $qtable->add_field('explanation', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $qtable->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $qtable->add_field('active', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1');
        $qtable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $qtable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $qtable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $qtable->add_key('neurolearn_q_fk', XMLDB_KEY_FOREIGN, ['neurolearn_id'], 'neurolearn', ['id']);
        $qtable->add_index('neurolearn_q_active_idx', XMLDB_INDEX_NOTUNIQUE, ['neurolearn_id', 'active', 'sortorder']);

        if (!$dbman->table_exists($qtable)) {
            $dbman->create_table($qtable);
        }

        upgrade_mod_savepoint(true, 2026121500, 'neurolearn');
    }

    return true;
}
