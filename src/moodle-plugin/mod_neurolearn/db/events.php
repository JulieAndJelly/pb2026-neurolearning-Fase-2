<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Event observers for the NeuroLearn Activity Module.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\mod_neurolearn\event\session_completed',
        'callback'  => '\mod_neurolearn\observer::session_completed',
        'priority'  => 100,
    ],
];
