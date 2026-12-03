<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Scheduled task: reconcile pending custom quizzes with FastAPI (Option B mitigation).
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn\task;

defined('MOODLE_INTERNAL') || die();

class sync_pending_quizzes extends \core\task\scheduled_task {

    /**
     * Task name shown in Moodle scheduled tasks UI.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_sync_pending_quizzes', 'mod_neurolearn');
    }

    /**
     * Execute reconciliation of activities flagged with quizzes_sync_pending = 1.
     */
    public function execute() {
        $result = \mod_neurolearn\quiz_manager::reconcile_all_pending();
        mtrace(
            "[mod_neurolearn] Reconciliación de quizzes finalizada: " .
            "total={$result['checked']}, sincronizadas={$result['synced']}, fallidas={$result['failed']}."
        );
    }
}
