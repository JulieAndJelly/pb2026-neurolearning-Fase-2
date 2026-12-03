<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Custom Quiz Manager (Option B: Moodle as source of truth + HMAC sync to FastAPI).
 *
 * Mitigates Option B risks:
 *  - Sets quizzes_sync_pending=1 when FastAPI is unavailable so no teacher work is lost.
 *  - Provides lazy auto-sync on activity open and scheduled-task reconciliation.
 *  - Enforces strict per-activity limits (max 100 questions) to keep .mbz backups lightweight.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn;

defined('MOODLE_INTERNAL') || die();

class quiz_manager {

    const MAX_QUESTIONS_PER_ACTIVITY = 100;

    /**
     * List all custom questions for a NeuroLearn activity.
     *
     * @param int $neurolearnid
     * @param bool $activeonly
     * @return array
     */
    public static function get_questions($neurolearnid, $activeonly = false) {
        global $DB;
        $params = ['neurolearn_id' => (int) $neurolearnid];
        if ($activeonly) {
            $params['active'] = 1;
        }
        return array_values($DB->get_records('neurolearn_questions', $params, 'sortorder ASC, id ASC'));
    }

    /**
     * Count active custom questions for an activity.
     *
     * @param int $neurolearnid
     * @return int
     */
    public static function count_active_questions($neurolearnid) {
        global $DB;
        return (int) $DB->count_records('neurolearn_questions', [
            'neurolearn_id' => (int) $neurolearnid,
            'active' => 1,
        ]);
    }

    /**
     * Create or update a single custom quiz question and trigger sync.
     *
     * @param \stdClass $neurolearn
     * @param array $data Normalized question array from quiz_importer::validate_question_item()
     * @param int $questionid 0 to insert, >0 to update
     * @return array ['questionid' => int, 'sync' => array]
     */
    public static function save_question($neurolearn, array $data, $questionid = 0) {
        global $DB;

        $now = time();
        $record = new \stdClass();
        $record->neurolearn_id = (int) $neurolearn->id;
        $record->question_text = $data['question_text'];
        $record->options_json = json_encode(array_values($data['options']), JSON_UNESCAPED_UNICODE);
        $record->correct_index = (int) $data['correct_index'];
        $record->correct_answer = $data['correct_answer'];
        $record->difficulty = $data['difficulty'] ?? 'Media';
        $record->topic = $data['topic'] ?? ($neurolearn->name ?? 'General');
        $record->explanation = $data['explanation'] ?? '';
        $record->active = isset($data['active']) ? (int) ((bool) $data['active']) : 1;
        $record->timemodified = $now;

        if ($questionid > 0) {
            $existing = $DB->get_record('neurolearn_questions', [
                'id' => (int) $questionid,
                'neurolearn_id' => (int) $neurolearn->id,
            ], '*', MUST_EXIST);
            $record->id = $existing->id;
            $record->sortorder = $existing->sortorder;
            $DB->update_record('neurolearn_questions', $record);
            $savedid = (int) $existing->id;
        } else {
            $currentcount = (int) $DB->count_records('neurolearn_questions', ['neurolearn_id' => (int) $neurolearn->id]);
            if ($currentcount >= self::MAX_QUESTIONS_PER_ACTIVITY) {
                throw new \moodle_exception('error_max_questions', 'mod_neurolearn', '', self::MAX_QUESTIONS_PER_ACTIVITY);
            }
            $maxsort = (int) $DB->get_field_sql(
                'SELECT COALESCE(MAX(sortorder), 0) FROM {neurolearn_questions} WHERE neurolearn_id = ?',
                [(int) $neurolearn->id]
            );
            $record->sortorder = $maxsort + 1;
            $record->timecreated = $now;
            $savedid = (int) $DB->insert_record('neurolearn_questions', $record);
        }

        $sync = self::sync_activity($neurolearn);
        return ['questionid' => $savedid, 'sync' => $sync];
    }

    /**
     * Toggle active state of a custom question and sync.
     *
     * @param \stdClass $neurolearn
     * @param int $questionid
     * @return array Sync result
     */
    public static function toggle_question($neurolearn, $questionid) {
        global $DB;

        $q = $DB->get_record('neurolearn_questions', [
            'id' => (int) $questionid,
            'neurolearn_id' => (int) $neurolearn->id,
        ], '*', MUST_EXIST);

        $q->active = $q->active ? 0 : 1;
        $q->timemodified = time();
        $DB->update_record('neurolearn_questions', $q);

        return self::sync_activity($neurolearn);
    }

    /**
     * Delete a custom question in Moodle and sync (FastAPI performs soft-delete).
     *
     * @param \stdClass $neurolearn
     * @param int $questionid
     * @return array Sync result
     */
    public static function delete_question($neurolearn, $questionid) {
        global $DB;

        $DB->delete_records('neurolearn_questions', [
            'id' => (int) $questionid,
            'neurolearn_id' => (int) $neurolearn->id,
        ]);

        return self::sync_activity($neurolearn);
    }

    /**
     * Bulk import normalized questions in 'append' or 'replace' mode.
     *
     * @param \stdClass $neurolearn
     * @param array $items List of validated question arrays
     * @param string $mode 'append' | 'replace'
     * @return array ['imported' => int, 'sync' => array]
     */
    public static function import_questions($neurolearn, array $items, $mode = 'append') {
        global $DB;

        if (empty($items)) {
            return ['imported' => 0, 'sync' => ['success' => true, 'data' => null, 'error' => null]];
        }

        $transaction = $DB->start_delegated_transaction();
        $now = time();

        if ($mode === 'replace') {
            $DB->delete_records('neurolearn_questions', ['neurolearn_id' => (int) $neurolearn->id]);
            $sort = 0;
            $existingcount = 0;
        } else {
            $existingcount = (int) $DB->count_records('neurolearn_questions', ['neurolearn_id' => (int) $neurolearn->id]);
            $sort = (int) $DB->get_field_sql(
                'SELECT COALESCE(MAX(sortorder), 0) FROM {neurolearn_questions} WHERE neurolearn_id = ?',
                [(int) $neurolearn->id]
            );
        }

        $remainingcapacity = max(0, self::MAX_QUESTIONS_PER_ACTIVITY - $existingcount);
        $toinsert = array_slice($items, 0, $remainingcapacity);
        $imported = 0;

        foreach ($toinsert as $data) {
            $sort++;
            $rec = new \stdClass();
            $rec->neurolearn_id = (int) $neurolearn->id;
            $rec->question_text = $data['question_text'];
            $rec->options_json = json_encode(array_values($data['options']), JSON_UNESCAPED_UNICODE);
            $rec->correct_index = (int) $data['correct_index'];
            $rec->correct_answer = $data['correct_answer'];
            $rec->difficulty = $data['difficulty'] ?? 'Media';
            $rec->topic = $data['topic'] ?? ($neurolearn->name ?? 'General');
            $rec->explanation = $data['explanation'] ?? '';
            $rec->sortorder = $sort;
            $rec->active = isset($data['active']) ? (int) ((bool) $data['active']) : 1;
            $rec->timecreated = $now;
            $rec->timemodified = $now;
            $DB->insert_record('neurolearn_questions', $rec);
            $imported++;
        }

        $transaction->allow_commit();

        $sync = self::sync_activity($neurolearn);
        return ['imported' => $imported, 'sync' => $sync];
    }

    /**
     * Push the full question bank of an activity to FastAPI via HMAC.
     * On failure, sets quizzes_sync_pending = 1 for automatic retry/cron reconciliation.
     *
     * @param \stdClass $neurolearn
     * @return array ['success' => bool, 'data' => array|null, 'error' => string|null]
     */
    public static function sync_activity($neurolearn) {
        global $DB;

        $records = self::get_questions((int) $neurolearn->id, false);
        $payloaditems = [];

        foreach ($records as $rec) {
            $options = json_decode($rec->options_json, true);
            if (!is_array($options) || count($options) < 2) {
                continue;
            }
            $payloaditems[] = [
                'moodle_question_id' => (int) $rec->id,
                'pregunta' => (string) $rec->question_text,
                'opciones' => array_values($options),
                'correct_index' => (int) $rec->correct_index,
                'dificultad' => (string) $rec->difficulty,
                'tema' => (string) $rec->topic,
                'explicacion' => (string) ($rec->explanation ?? ''),
                'activo' => (bool) $rec->active,
            ];
        }

        $result = api_client::sync_activity_quizzes((int) $neurolearn->id, (int) $neurolearn->course, $payloaditems);

        $update = new \stdClass();
        $update->id = (int) $neurolearn->id;
        if (!empty($result['success'])) {
            $update->quizzes_sync_pending = 0;
            $update->quizzes_last_sync = time();
        } else {
            $update->quizzes_sync_pending = 1;
        }
        $DB->update_record('neurolearn', $update);

        return $result;
    }

    /**
     * Lazy auto-reconciliation invoked on activity view when flagged pending (e.g. after restore).
     *
     * @param \stdClass $neurolearn
     * @return bool True if synced (or already synced)
     */
    public static function sync_if_pending(&$neurolearn) {
        if (empty($neurolearn->quizzes_sync_pending)) {
            return true;
        }
        $res = self::sync_activity($neurolearn);
        if (!empty($res['success'])) {
            $neurolearn->quizzes_sync_pending = 0;
            $neurolearn->quizzes_last_sync = time();
            return true;
        }
        return false;
    }

    /**
     * Reconcile all activities across the Moodle site flagged with quizzes_sync_pending = 1.
     * Invoked by the Moodle scheduled task (\mod_neurolearn\task\sync_pending_quizzes).
     *
     * @return array ['checked' => int, 'synced' => int, 'failed' => int]
     */
    public static function reconcile_all_pending() {
        global $DB;

        $pending = $DB->get_records('neurolearn', ['quizzes_sync_pending' => 1]);
        $checked = 0;
        $synced = 0;
        $failed = 0;

        foreach ($pending as $activity) {
            $checked++;
            $res = self::sync_activity($activity);
            if (!empty($res['success'])) {
                $synced++;
            } else {
                $failed++;
            }
        }

        return ['checked' => $checked, 'synced' => $synced, 'failed' => $failed];
    }
}
