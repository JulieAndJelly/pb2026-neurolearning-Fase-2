<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * HTTP client and HMAC handshake connector for the NeuroLearn FastAPI service.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_neurolearn;

defined('MOODLE_INTERNAL') || die();

class api_client {

    /**
     * Base URL for browser clients (student telemetry).
     *
     * @return string
     */
    public static function get_api_url() {
        $url = get_config('mod_neurolearn', 'api_url');
        return !empty($url) ? rtrim($url, '/') : 'http://localhost:8010';
    }

    /**
     * Base URL for server-to-server cURL calls (Docker/Kubernetes internal network).
     *
     * @return string
     */
    public static function get_server_api_url() {
        $env_url = getenv('NEUROLEARN_API_INTERNAL_URL');
        if (!empty($env_url)) {
            return rtrim($env_url, '/');
        }
        $cfg_internal = get_config('mod_neurolearn', 'internal_api_url');
        if (!empty($cfg_internal)) {
            return rtrim($cfg_internal, '/');
        }
        return self::get_api_url();
    }

    /**
     * Site / campus identifier used to avoid activity_id collisions across Moodle instances.
     *
     * @return string
     */
    public static function get_site_id() {
        $siteid = trim((string) get_config('mod_neurolearn', 'site_id'));
        if ($siteid === '' || $siteid === 'default') {
            $env = trim((string) getenv('NEUROLEARN_SITE_ID'));
            if ($env !== '') {
                $siteid = $env;
            }
        }
        if ($siteid === '') {
            return 'default';
        }
        return substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $siteid), 0, 64) ?: 'default';
    }

    /**
     * Shared HMAC secret. There is NO hard-coded fallback: it must be configured
     * by the administrator and match the backend environment.
     *
     * @return string
     */
    public static function get_secret_key() {
        $env = getenv('MOODLE_NEUROLEARN_SECRET_KEY');
        if (!empty($env)) {
            return $env;
        }
        return (string) get_config('mod_neurolearn', 'secret_key');
    }

    /**
     * Apply common TLS/CA options to a cURL handle.
     *
     * @param resource|\CurlHandle $ch
     */
    protected static function apply_tls_options($ch) {
        // Secure by default: only disable verification when explicitly set to 0.
        $verify = get_config('mod_neurolearn', 'api_verify_ssl');
        $verify = ($verify === '0' || $verify === 0 || $verify === 'false') ? false : true;
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verify);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verify ? 2 : 0);

        $cacert = get_config('mod_neurolearn', 'api_ca_cert');
        if (!empty($cacert) && file_exists($cacert)) {
            curl_setopt($ch, CURLOPT_CAINFO, $cacert);
        }
    }

    /**
     * Build the canonical HMAC string used by the backend.
     *
     * @param array $parts
     * @return string
     */
    protected static function canonical(array $parts) {
        return implode(':', $parts);
    }

    /**
     * Format a grade exactly as the Python backend does for HMAC canonicalization.
     *
     * @param float $value
     * @return string
     */
    protected static function format_grade($value) {
        $formatted = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        return $formatted === '' ? '0' : $formatted;
    }

    /**
     * Perform the HMAC-SHA256 handshake and obtain an ephemeral JWT.
     *
     * @param int $userid
     * @param int $activityid
     * @param int $courseid
     * @param string $role 'student' | 'teacher'
     * @return array ['success' => bool, 'token' => string|null, 'error' => string|null]
     */
    public static function request_auth_token($userid, $activityid, $courseid, $role = 'student') {
        $api_url = self::get_server_api_url() . '/api/v1/moodle/auth/token';
        $secret = self::get_secret_key();

        if ($secret === '') {
            return [
                'success' => false,
                'token' => null,
                'error' => 'La clave secreta HMAC no está configurada en el plugin.',
            ];
        }

        $timestamp = time();
        $nonce = bin2hex(random_bytes(16));

        $canonical = self::canonical([$userid, $activityid, $courseid, $role, $timestamp, $nonce]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $payload = [
            'user_id' => (int) $userid,
            'activity_id' => (int) $activityid,
            'course_id' => (int) $courseid,
            'site_id' => self::get_site_id(),
            'role' => $role,
            'timestamp' => $timestamp,
            'nonce' => $nonce,
            'signature' => $signature,
        ];

        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        self::apply_tls_options($ch);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($curl_error || $http_code !== 200) {
            return [
                'success' => false,
                'token' => null,
                'error' => "HTTP $http_code: " . ($curl_error ?: $response),
            ];
        }

        $json = json_decode($response, true);
        return [
            'success' => true,
            'token' => $json['access_token'] ?? null,
            'session_id' => $json['session_id'] ?? null,
            'expires_in' => $json['expires_in'] ?? 7200,
        ];
    }

    /**
     * Finalize a session server-to-server and obtain the consolidated metrics.
     *
     * The backend verifies the HMAC signature, checks that the session belongs
     * to the user/activity, computes the grade and marks the session complete.
     *
     * @param int $sessionid
     * @param int $userid
     * @param int $activityid
     * @param int $courseid
     * @param int $minreadingtime
     * @param float $grademax
     * @return array|null
     */
    public static function finalize_session($sessionid, $userid, $activityid, $courseid, $minreadingtime = 0, $grademax = 100.0) {
        $secret = self::get_secret_key();
        if ($secret === '') {
            return null;
        }

        $timestamp = time();
        $nonce = bin2hex(random_bytes(16));
        $canonical = self::canonical([
            'finalize', $sessionid, $userid, $activityid, $courseid, $minreadingtime, self::format_grade($grademax), $timestamp, $nonce,
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $payload = [
            'user_id' => (int) $userid,
            'activity_id' => (int) $activityid,
            'course_id' => (int) $courseid,
            'min_reading_time' => (int) $minreadingtime,
            'grade_max' => (float) $grademax,
            'timestamp' => $timestamp,
            'nonce' => $nonce,
            'signature' => $signature,
        ];

        $url = self::get_server_api_url() . "/api/v1/sessions/{$sessionid}/finalize";
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        self::apply_tls_options($ch);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($curl_error || $http_code !== 200 || !$response) {
            if (function_exists('debugging')) {
                debugging(
                    '[mod_neurolearn] finalize_session failed: HTTP ' . $http_code . ' ' . ($curl_error ?: (string) $response),
                    DEBUG_DEVELOPER
                );
            }
            return null;
        }

        $json = json_decode($response, true);
        return is_array($json) ? $json : null;
    }

    /**
     * Fetch consolidated analytics for the teacher dashboard.
     *
     * The request is authenticated with a server-to-server HMAC signature so the
     * analytics endpoint is no longer publicly readable.
     *
     * @param int $activityid
     * @param int $courseid
     * @return array
     */
    public static function get_activity_analytics($activityid, $courseid = 0) {
        $secret = self::get_secret_key();
        $timestamp = time();
        $nonce = bin2hex(random_bytes(16));
        $canonical = self::canonical(['analytics', $activityid, $courseid, $timestamp, $nonce]);
        $signature = $secret !== '' ? hash_hmac('sha256', $canonical, $secret) : '';

        $url = self::get_server_api_url() . "/api/v1/analytics/activity/{$activityid}";
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
            'X-NeuroLearn-Activity: ' . (int) $activityid,
            'X-NeuroLearn-Course: ' . (int) $courseid,
            'X-NeuroLearn-Timestamp: ' . $timestamp,
            'X-NeuroLearn-Nonce: ' . $nonce,
            'X-NeuroLearn-Signature: ' . $signature,
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        self::apply_tls_options($ch);
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code === 200 && $response) {
            return json_decode($response, true) ?: [];
        }
        return [];
    }

    /**
     * Synchronize the full custom quiz bank of an activity to FastAPI (Option B).
     *
     * Canonical HMAC string:
     *   sync_quizzes:{activity_id}:{course_id}:{site_id}:{body_sha256}:{timestamp}:{nonce}
     *
     * @param int $activityid
     * @param int $courseid
     * @param array $questions Normalized question items
     * @return array ['success' => bool, 'data' => array|null, 'error' => string|null]
     */
    public static function sync_activity_quizzes($activityid, $courseid, array $questions) {
        $secret = self::get_secret_key();
        if ($secret === '') {
            return [
                'success' => false,
                'data' => null,
                'error' => 'La clave secreta HMAC no está configurada en el plugin.',
            ];
        }

        $siteid = self::get_site_id();
        $payload = [
            'course_id' => (int) $courseid,
            'site_id' => $siteid,
            'questions' => array_values($questions),
        ];

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return [
                'success' => false,
                'data' => null,
                'error' => 'No se pudo serializar el lote de preguntas a JSON.',
            ];
        }

        $timestamp = time();
        $nonce = bin2hex(random_bytes(16));
        $body_sha256 = hash('sha256', $body);
        $canonical = self::canonical([
            'sync_quizzes', (int) $activityid, (int) $courseid, $siteid, $body_sha256, $timestamp, $nonce,
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $url = self::get_server_api_url() . '/api/v1/activities/' . ((int) $activityid) . '/quizzes/sync';
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-NeuroLearn-Activity: ' . (int) $activityid,
            'X-NeuroLearn-Course: ' . (int) $courseid,
            'X-NeuroLearn-Site: ' . $siteid,
            'X-NeuroLearn-Timestamp: ' . $timestamp,
            'X-NeuroLearn-Nonce: ' . $nonce,
            'X-NeuroLearn-Body-Sha256: ' . $body_sha256,
            'X-NeuroLearn-Signature: ' . $signature,
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        self::apply_tls_options($ch);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($curl_error || $http_code !== 200 || !$response) {
            return [
                'success' => false,
                'data' => null,
                'error' => "HTTP $http_code: " . ($curl_error ?: (string) $response),
            ];
        }

        $json = json_decode($response, true);
        return [
            'success' => is_array($json),
            'data' => is_array($json) ? $json : null,
            'error' => is_array($json) ? null : 'Respuesta JSON inválida de FastAPI.',
        ];
    }

    /**
     * Fetch current custom quiz sync status from FastAPI.
     *
     * @param int $activityid
     * @param int $courseid
     * @return array|null
     */
    public static function get_activity_quizzes_status($activityid, $courseid) {
        $secret = self::get_secret_key();
        if ($secret === '') {
            return null;
        }

        $siteid = self::get_site_id();
        $timestamp = time();
        $nonce = bin2hex(random_bytes(16));
        $canonical = self::canonical([
            'quizzes_status', (int) $activityid, (int) $courseid, $siteid, $timestamp, $nonce,
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $url = self::get_server_api_url() . '/api/v1/activities/' . ((int) $activityid) . '/quizzes/status';
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
            'X-NeuroLearn-Activity: ' . (int) $activityid,
            'X-NeuroLearn-Course: ' . (int) $courseid,
            'X-NeuroLearn-Site: ' . $siteid,
            'X-NeuroLearn-Timestamp: ' . $timestamp,
            'X-NeuroLearn-Nonce: ' . $nonce,
            'X-NeuroLearn-Signature: ' . $signature,
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        self::apply_tls_options($ch);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code === 200 && $response) {
            $json = json_decode($response, true);
            return is_array($json) ? $json : null;
        }
        return null;
    }
}
