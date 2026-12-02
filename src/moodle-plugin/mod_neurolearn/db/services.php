<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Web service definitions for the NeuroLearn Activity Module.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    // Finalize a reading session, consolidate the grade and sync the Gradebook.
    'mod_neurolearn_finalize_session' => [
        'classname' => 'mod_neurolearn\\external\\finalize_session',
        'methodname' => 'execute',
        'classpath' => 'mod/neurolearn/classes/external/finalize_session.php',
        'description' => 'Finalize a NeuroLearn session and synchronize the grade with the Gradebook.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/neurolearn:view',
    ],
];

$services = [
    // Service used by the AMD tracker (core/ajax) and by external integrations.
    'NeuroLearn session service' => [
        'functions' => ['mod_neurolearn_finalize_session'],
        'restrictedusers' => 0,
        'enabled' => 1,
        'shortname' => 'mod_neurolearn',
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ],
];
