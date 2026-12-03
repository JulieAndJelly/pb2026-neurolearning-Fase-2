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
$string['privacy:metadata:neurolearn_api:events'] = 'Microinteractions (scroll, clicks, movement, keyboard, touch and tab visibility) used to infer attention.';

// v3: Neurocognitive settings & Custom Activity Quizzes (Option B)
$string['setting_site_id'] = 'Site / Campus Identifier (Multi-instance)';
$string['setting_site_id_desc'] = 'Unique identifier for this Moodle site (e.g. espoch-grado, default) to prevent activity ID collisions across shared deployments.';
$string['task_sync_pending_quizzes'] = 'Reconcile pending custom quiz banks with FastAPI';

$string['active_recall_settings'] = 'Active Recall & Custom Quiz Bank (Topic X)';
$string['quiz_source_mode'] = 'Microquiz question source';
$string['quiz_source_mode_help'] = 'In "Custom only" mode, only questions uploaded in the Quizzes tab of this activity are displayed (prevents off-topic generic questions).';
$string['quiz_source_custom_only'] = 'Only custom questions for this reading (Recommended)';
$string['quiz_source_custom_fallback'] = 'Custom first, fallback to generic demo bank if empty';
$string['cooldown_seconds'] = 'Post-quiz wait time (seconds)';
$string['cooldown_seconds_help'] = 'Mandatory refractory period measured after the student answers and closes the modal (neuroscience recommendation: 90-120s, with +50% progressive backoff).';
$string['max_interventions'] = 'Maximum microquizzes per session';
$string['max_interventions_help'] = 'Cap on Active Recall interventions per session to prevent cognitive overload (0 = unlimited, recommended: 4).';
$string['allow_repeat_questions'] = 'Allow repeating questions within a session';
$string['allow_repeat_questions_help'] = 'When unchecked (recommended), each question in this activity bank is shown at most once per session.';
$string['error_cooldown_seconds'] = 'Post-quiz wait time must be between 30 and 600 seconds.';
$string['error_max_interventions'] = 'Maximum microquizzes must be between 0 and 20.';
$string['error_max_questions'] = 'Maximum limit of {$a} questions per activity reached.';

$string['quizzes_tab_nav'] = 'Quizzes (Active Recall)';
$string['quizzes_tab_title'] = 'Custom Quiz Bank (Topic X)';
$string['manage_quizzes_btn'] = 'Manage Quizzes ({$a})';
$string['quiz_empty_warning_title'] = 'No custom questions uploaded yet:';
$string['quiz_empty_warning_detail'] = 'This activity is in "Custom only" mode and has no topic questions yet. Microquizzes will not trigger until you add at least one question.';
$string['quiz_add_now'] = 'Add questions now →';
$string['quiz_empty_bank'] = 'There are no custom questions in this activity yet. Add one manually or import a flat file (CSV, JSON or Aiken).';

$string['quiz_sync_status_ok'] = 'Quiz bank synchronized with NeuroLearn engine';
$string['quiz_sync_status_pending'] = 'Sync pending with FastAPI (changes are safely stored in Moodle and will retry automatically)';
$string['quiz_sync_status_unreachable'] = 'Could not verify FastAPI connection (check internal URL and HMAC secret; questions remain safely stored in Moodle)';
$string['quiz_remote_active_count'] = 'AI Engine: {$a} active';
$string['quiz_local_count'] = 'Moodle: {$a} active';
$string['quiz_sync_now'] = 'Sync now';
$string['quiz_sync_success'] = 'Quiz bank synchronized successfully with NeuroLearn engine.';
$string['quiz_sync_pending_notice'] = 'Could not reach FastAPI right now; flagged for automatic background sync.';
$string['quiz_saved_synced'] = 'Question saved and synchronized with NeuroLearn engine.';
$string['quiz_saved_sync_pending'] = 'Question saved in Moodle. FastAPI sync pending (will retry automatically).';
$string['quiz_updated_synced'] = 'Question state updated and synchronized.';
$string['quiz_deleted_synced'] = 'Question deleted and synchronized (previous history preserved).';

$string['quiz_add_question'] = 'New question';
$string['quiz_edit_question'] = 'Edit question';
$string['quiz_save_question'] = 'Save question';
$string['quiz_field_question'] = 'Question prompt';
$string['quiz_field_option'] = 'Option {$a}';
$string['quiz_field_correct'] = 'Correct answer';
$string['quiz_field_difficulty'] = 'Difficulty';
$string['quiz_field_topic'] = 'Topic / Subtopic';
$string['quiz_field_explanation'] = 'Explanation / Feedback (optional)';
$string['quiz_field_active'] = 'Active question';
$string['quiz_field_status'] = 'Status';
$string['quiz_actions'] = 'Actions';
$string['quiz_status_active'] = 'Active';
$string['quiz_status_inactive'] = 'Inactive';
$string['quiz_enable'] = 'Enable';
$string['quiz_disable'] = 'Disable';
$string['difficulty_easy'] = 'Easy';
$string['difficulty_medium'] = 'Medium';
$string['difficulty_hard'] = 'Hard';
$string['error_quiz_question_short'] = 'Please enter a question prompt of at least 3 characters.';
$string['error_quiz_min_options'] = 'Please provide at least 2 valid options.';
$string['error_quiz_duplicate_option'] = 'This option is duplicated.';
$string['error_quiz_correct_empty'] = 'The selected correct answer corresponds to an empty option.';

$string['quiz_import_btn'] = 'Import flat file';
$string['quiz_import_heading'] = 'Import questions from flat file (CSV / JSON / Aiken)';
$string['quiz_import_help_plain'] = 'Upload a plain structured file without generative AI or RAG (max 512 KB and 100 questions). A preview is shown before saving.';
$string['quiz_import_format'] = 'File format';
$string['quiz_format_auto'] = 'Auto-detect (CSV / JSON / Aiken)';
$string['quiz_import_mode'] = 'Import mode';
$string['quiz_import_mode_append'] = 'Append to existing questions';
$string['quiz_import_mode_replace'] = 'Replace current bank for this activity';
$string['quiz_import_file'] = 'Questions file (.csv, .json, .txt)';
$string['quiz_import_preview_btn'] = 'Analyze & preview';
$string['quiz_import_preview_title'] = 'Import preview';
$string['quiz_import_errors_found'] = 'Validation issues found in file:';
$string['quiz_import_confirm_btn'] = 'Confirm & import {$a} questions';
$string['quiz_import_nothing'] = 'No valid questions to import.';
$string['quiz_import_done'] = 'Successfully imported {$a} questions.';
