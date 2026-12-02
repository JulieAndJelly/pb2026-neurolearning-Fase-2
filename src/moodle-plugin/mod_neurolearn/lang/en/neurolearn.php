<?php
// This file is part of Moodle - http://moodle.org/

/**
 * English language strings for NeuroLearn Activity Module.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['modulename'] = 'NeuroLearn Adaptive';
$string['modulenameplural'] = 'NeuroLearn Adaptive Readings';
$string['modulename_help'] = 'NeuroLearn enables teachers to create interactive reading assignments with passive ML attention tracking and active recall microquizzes to sustain focus.';
$string['pluginname'] = 'NeuroLearn Adaptive';
$string['pluginadministration'] = 'NeuroLearn Administration';
$string['noneurolearns'] = 'There are no NeuroLearn activities in this course.';

// Capabilities
$string['neurolearn:addinstance'] = 'Add a new NeuroLearn reading activity';
$string['neurolearn:view'] = 'View NeuroLearn reading content';
$string['neurolearn:betracked'] = 'Be tracked by NeuroLearn attention model';
$string['neurolearn:viewreports'] = 'View analytics and attention reports';
$string['neurolearn:manage'] = 'Manage advanced cognitive engine parameters';

// Form strings
$string['general'] = 'General Settings';
$string['name'] = 'Reading Title';
$string['reading_content'] = 'Educational Reading Content';
$string['reading_content_help'] = 'Enter or paste the educational reading text for students.';
$string['min_reading_time'] = 'Minimum Reading Time (seconds)';
$string['min_reading_time_help'] = 'Estimated average time to complete the reading. Microquizzes and grade consolidation are blocked before this time.';
$string['attention_threshold'] = 'Low Attention Sensitivity Threshold';
$string['attention_threshold_help'] = 'Score between 0.10 and 0.90 below which Active Recall will be triggered. Recommended: 0.40.';
$string['grade_settings'] = 'Gradebook Settings';
$string['error_min_reading_time'] = 'Minimum reading time cannot be negative.';
$string['error_attention_threshold'] = 'Attention threshold must be between 0.10 and 0.90.';
$string['error_grade'] = 'Maximum grade must be greater than zero.';

// View strings
$string['teacher_mode_notice'] = 'Teacher / Preview Mode: ML attention tracking is disabled for your role.';
$string['teacher_mode_detail'] = 'Your role is not tracked. You can review the reading and open the course analytics dashboard.';
$string['student_mode_active'] = 'Active Session: Your focus is assisted by NeuroLearn real-time ML.';
$string['tracking_unavailable'] = 'Tracking temporarily unavailable';
$string['tracking_unavailable_detail'] = 'The secure session with the neurocognitive engine could not be established. The reading remains available; reload the page or contact the administrator.';
$string['monitoring_interval'] = 'Anonymous microinteractions every 5 seconds';
$string['privacy_notice_title'] = 'Privacy notice:';
$string['privacy_notice_detail'] = 'Only microinteractions (scroll, clicks, movement and tab visibility) are recorded for pedagogical purposes. No keystrokes or sensitive data are captured.';
$string['view_dashboard'] = 'Open Analytics Dashboard';
$string['reading_in_progress'] = 'Reading in progress... Stay focused.';
$string['finish_reading'] = 'Complete and Save Session';
$string['session_saved'] = 'Session completed and synchronized with Gradebook.';
$string['session_too_short'] = 'The session has not reached the configured minimum reading time yet. Keep reading before finishing.';
$string['finalize_failed'] = 'The session could not be consolidated with the neurocognitive engine. Please try again.';
$string['notallowed'] = 'You are not allowed to finalize this session.';
$string['no_analytics_yet'] = 'There is not enough analytics data for this activity yet.';

// Quiz modal strings
$string['quiz_title'] = '🧠 Cognitive Trigger: Active Recall';
$string['quiz_subtitle'] = 'A temporary dip in attention was detected. Reactivate your prefrontal cortex with this question:';
$string['quiz_submit'] = 'Check Answer';
$string['quiz_correct'] = 'Excellent! Correct answer. Focus restored.';
$string['quiz_incorrect'] = 'Not quite, but active retrieval strengthens long-term memory. Keep reading!';
$string['quiz_continue'] = 'Resume Reading';

// Reports
$string['report_title'] = 'Neurocognitive Analytics Dashboard';
$string['activity_label'] = 'Activity';
$string['cohort'] = 'Cohort';
$string['average_focus'] = 'Average focus';
$string['cognitive_retention'] = 'Cognitive retention';
$string['total_students'] = 'Total Students Evaluated';
$string['average_attention'] = 'Average Attention Score';
$string['interventions_triggered'] = 'Active Recall Quizzes Triggered';
$string['retention_rate'] = 'Cognitive Retention Rate';
$string['attention_timeline'] = 'Sustained Attention Timeline';
$string['student_details'] = 'Individual Student Breakdown';
$string['student'] = 'Student';
$string['microquizzes'] = 'Microquizzes';
$string['correct_answers'] = 'Correct answers';
$string['moodle_grade'] = 'Moodle grade';
$string['last_session'] = 'Last session';
$string['userid'] = 'User';
$string['back_to_reading'] = 'Back to reading';
$string['recalculate_grades'] = 'Recalculate grades';
$string['grades_recalculated'] = 'Grades recalculated and synchronized with the Gradebook.';
$string['no_students_yet'] = 'There are no students with consolidated sessions in this activity yet.';

// Course reset
$string['reset_grades'] = 'Delete NeuroLearn grades';
$string['reset_completion'] = 'Reset NeuroLearn completion state';

// Events
$string['event_session_completed'] = 'NeuroLearn reading session completed';

// Admin settings
$string['settings_general'] = 'NeuroLearn FastAPI Microservice Connection';
$string['settings_general_desc'] = 'HTTP connection and HMAC authentication parameters for the local ML engine.';
$string['setting_api_url'] = 'NeuroLearn API URL (Client / Browser)';
$string['setting_api_url_desc'] = 'Public base URL of FastAPI microservice accessible by student browsers (e.g., http://localhost:8010).';
$string['setting_internal_api_url'] = 'NeuroLearn Internal API URL (Server-to-Server)';
$string['setting_internal_api_url_desc'] = 'Private internal network URL used by PHP cURL inside Docker or Kubernetes (e.g., http://neurolearn_api:8000).';
$string['setting_secret_key'] = 'Shared Secret Key (HMAC-SHA256)';
$string['setting_secret_key_desc'] = 'Secret key used to cryptographically sign session handshakes between Moodle and FastAPI. It must exactly match the backend MOODLE_NEUROLEARN_SECRET_KEY. Tracking is disabled without it.';
$string['setting_api_verify_ssl'] = 'Verify API SSL certificate';
$string['setting_api_verify_ssl_desc'] = 'Keep enabled in production. Disable only for local environments with self-signed certificates.';
$string['setting_api_ca_cert'] = 'API CA certificate path';
$string['setting_api_ca_cert_desc'] = 'Absolute path to the CA certificate (PEM) used to validate the microservice TLS. Optional.';
$string['setting_track_teachers'] = 'Enable Teacher Tracking';
$string['setting_track_teachers_desc'] = 'If unchecked (recommended), ONLY student roles are tracked, preserving ML data integrity.';
$string['setting_batch_interval'] = 'Batch Interval (ms)';
$string['setting_batch_interval_desc'] = 'Frequency in milliseconds for client-side event dispatching (Default: 5000 ms).';

// Privacy (GDPR / Moodle Privacy API)
$string['privacy:metadata'] = 'The NeuroLearn module stores consolidated grades and sends anonymous microinteraction telemetry to the neurocognitive engine.';
$string['privacy:metadata:neurolearn_grades'] = 'Local consolidated grade records per student and activity.';
$string['privacy:metadata:neurolearn_grades:neurolearn_id'] = 'Identifier of the NeuroLearn activity.';
$string['privacy:metadata:neurolearn_grades:userid'] = 'Moodle student identifier.';
$string['privacy:metadata:neurolearn_grades:attention_average'] = 'Average attention score calculated during the session.';
$string['privacy:metadata:neurolearn_grades:quizzes_answered'] = 'Number of microquizzes answered.';
$string['privacy:metadata:neurolearn_grades:quizzes_correct'] = 'Number of microquizzes answered correctly.';
$string['privacy:metadata:neurolearn_grades:final_grade'] = 'Final grade synchronized with the Gradebook.';
$string['privacy:metadata:neurolearn_grades:timemodified'] = 'Timestamp of the last record update.';
$string['privacy:metadata:neurolearn_api'] = 'External FastAPI service that processes microinteraction telemetry to estimate attention.';
$string['privacy:metadata:neurolearn_api:userid'] = 'Pseudonymized student identifier sent to the analytics engine.';
$string['privacy:metadata:neurolearn_api:activityid'] = 'Activity identifier sent to the analytics engine.';
$string['privacy:metadata:neurolearn_api:events'] = 'Microinteractions (scroll, clicks, movement, tab visibility) used to infer attention.';
