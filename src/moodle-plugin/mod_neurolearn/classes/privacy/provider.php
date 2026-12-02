<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Privacy provider for the NeuroLearn Activity Module.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {

    /**
     * Describe the data stored by this plugin.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('neurolearn_grades', [
            'neurolearn_id' => 'privacy:metadata:neurolearn_grades:neurolearn_id',
            'userid' => 'privacy:metadata:neurolearn_grades:userid',
            'attention_average' => 'privacy:metadata:neurolearn_grades:attention_average',
            'quizzes_answered' => 'privacy:metadata:neurolearn_grades:quizzes_answered',
            'quizzes_correct' => 'privacy:metadata:neurolearn_grades:quizzes_correct',
            'final_grade' => 'privacy:metadata:neurolearn_grades:final_grade',
            'timemodified' => 'privacy:metadata:neurolearn_grades:timemodified',
        ], 'privacy:metadata:neurolearn_grades');

        $collection->add_external_location_link('neurolearn_api', [
            'userid' => 'privacy:metadata:neurolearn_api:userid',
            'activityid' => 'privacy:metadata:neurolearn_api:activityid',
            'events' => 'privacy:metadata:neurolearn_api:events',
        ], 'privacy:metadata:neurolearn_api');

        return $collection;
    }

    /**
     * Return the contexts that contain data for the given user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();

        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {neurolearn} n ON n.id = cm.instance
                  JOIN {neurolearn_grades} g ON g.neurolearn_id = n.id
                 WHERE g.userid = :userid";

        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'neurolearn',
            'userid' => $userid,
        ]);

        return $contextlist;
    }

    /**
     * Add the users with data in the given context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }

        $sql = "SELECT g.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {neurolearn} n ON n.id = cm.instance
                  JOIN {neurolearn_grades} g ON g.neurolearn_id = n.id
                 WHERE cm.id = :cmid";

        $userlist->add_from_sql('userid', $sql, [
            'modname' => 'neurolearn',
            'cmid' => $context->instanceid,
        ]);
    }

    /**
     * Export all user data for the approved contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }

            $cm = get_coursemodule_from_id('neurolearn', $context->instanceid);
            if (!$cm) {
                continue;
            }

            $records = $DB->get_records('neurolearn_grades', [
                'neurolearn_id' => $cm->instance,
                'userid' => $userid,
            ]);

            if (empty($records)) {
                continue;
            }

            $data = [];
            foreach ($records as $record) {
                $data[] = (object) [
                    'attention_average' => $record->attention_average,
                    'quizzes_answered' => $record->quizzes_answered,
                    'quizzes_correct' => $record->quizzes_correct,
                    'final_grade' => $record->final_grade,
                    'timemodified' => \core_privacy\local\request\transform::datetime($record->timemodified),
                ];
            }

            writer::with_context($context)->export_data(
                [get_string('pluginname', 'mod_neurolearn')],
                (object) ['grades' => $data]
            );
        }
    }

    /**
     * Delete all data for all users in the given context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if (!$context instanceof \context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('neurolearn', $context->instanceid);
        if (!$cm) {
            return;
        }

        $DB->delete_records('neurolearn_grades', ['neurolearn_id' => $cm->instance]);

        $neurolearn = $DB->get_record('neurolearn', ['id' => $cm->instance]);
        if ($neurolearn) {
            \neurolearn_grade_item_update($neurolearn, 'reset');
        }
    }

    /**
     * Delete all data for the given user in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }

            $cm = get_coursemodule_from_id('neurolearn', $context->instanceid);
            if (!$cm) {
                continue;
            }

            $DB->delete_records('neurolearn_grades', [
                'neurolearn_id' => $cm->instance,
                'userid' => $userid,
            ]);

            $neurolearn = $DB->get_record('neurolearn', ['id' => $cm->instance]);
            if ($neurolearn) {
                \neurolearn_update_grades($neurolearn, $userid, true);
            }
        }
    }

    /**
     * Delete data for the approved users in the given context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;

        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('neurolearn', $context->instanceid);
        if (!$cm) {
            return;
        }

        $userids = $userlist->get_userids();
        if (empty($userids)) {
            return;
        }

        list($insql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['neurolearnid'] = $cm->instance;

        $DB->delete_records_select(
            'neurolearn_grades',
            "neurolearn_id = :neurolearnid AND userid $insql",
            $params
        );

        $neurolearn = $DB->get_record('neurolearn', ['id' => $cm->instance]);
        if ($neurolearn) {
            foreach ($userids as $userid) {
                \neurolearn_update_grades($neurolearn, $userid, true);
            }
        }
    }
}
