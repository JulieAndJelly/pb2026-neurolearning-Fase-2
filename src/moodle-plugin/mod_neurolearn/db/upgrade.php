<?php
// This file is part of Moodle - http://moodle.org/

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

    // Migraciones automáticas gestionadas según el versioning estándar de Moodle.
    return true;
}
