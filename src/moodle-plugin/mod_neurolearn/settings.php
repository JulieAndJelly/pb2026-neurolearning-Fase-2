<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Administration settings for NeuroLearn Activity Module.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    // Encabezado general
    $settings->add(new admin_setting_heading(
        'mod_neurolearn/general_heading',
        get_string('settings_general', 'mod_neurolearn'),
        get_string('settings_general_desc', 'mod_neurolearn')
    ));

    // URL pública / Host del servicio FastAPI (para clientes / navegadores)
    $settings->add(new admin_setting_configtext(
        'mod_neurolearn/api_url',
        get_string('setting_api_url', 'mod_neurolearn'),
        get_string('setting_api_url_desc', 'mod_neurolearn'),
        'http://localhost:8010',
        PARAM_URL
    ));

    // URL interna del servicio FastAPI (para comunicación server-to-server PHP cURL en Docker/K8s)
    $settings->add(new admin_setting_configtext(
        'mod_neurolearn/internal_api_url',
        get_string('setting_internal_api_url', 'mod_neurolearn'),
        get_string('setting_internal_api_url_desc', 'mod_neurolearn'),
        'http://neurolearn_api:8000',
        PARAM_RAW_TRIMMED
    ));

    // Clave secreta compartida HMAC-SHA256 para firma de peticiones.
    // No se define un valor por defecto: el administrador DEBE configurarla y
    // debe coincidir con MOODLE_NEUROLEARN_SECRET_KEY del backend.
    $settings->add(new admin_setting_configpasswordunmask(
        'mod_neurolearn/secret_key',
        get_string('setting_secret_key', 'mod_neurolearn'),
        get_string('setting_secret_key_desc', 'mod_neurolearn'),
        ''
    ));

    // Configuración de Rol: ¿Habilitar seguimiento de docentes?
    // Por defecto apagado (0), asegurando que SOLO los alumnos sean monitorizados.
    $settings->add(new admin_setting_configcheckbox(
        'mod_neurolearn/track_teachers',
        get_string('setting_track_teachers', 'mod_neurolearn'),
        get_string('setting_track_teachers_desc', 'mod_neurolearn'),
        0
    ));

    // Verificación TLS del microservicio (activada por defecto).
    $settings->add(new admin_setting_configcheckbox(
        'mod_neurolearn/api_verify_ssl',
        get_string('setting_api_verify_ssl', 'mod_neurolearn'),
        get_string('setting_api_verify_ssl_desc', 'mod_neurolearn'),
        1
    ));

    // Ruta opcional al certificado CA (PEM) para TLS interno.
    $settings->add(new admin_setting_configtext(
        'mod_neurolearn/api_ca_cert',
        get_string('setting_api_ca_cert', 'mod_neurolearn'),
        get_string('setting_api_ca_cert_desc', 'mod_neurolearn'),
        '',
        PARAM_PATH
    ));

    // Identificador de sitio/campus para aislar actividades en despliegues multi-instancia (Opción B).
    $settings->add(new admin_setting_configtext(
        'mod_neurolearn/site_id',
        get_string('setting_site_id', 'mod_neurolearn'),
        get_string('setting_site_id_desc', 'mod_neurolearn'),
        'default',
        PARAM_ALPHANUMEXT
    ));

    // Intervalo de Batching en milisegundos (Por defecto 5000 ms = 5s)
    $settings->add(new admin_setting_configtext(
        'mod_neurolearn/batch_interval',
        get_string('setting_batch_interval', 'mod_neurolearn'),
        get_string('setting_batch_interval_desc', 'mod_neurolearn'),
        5000,
        PARAM_INT
    ));
}
