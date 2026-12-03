<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Spanish language strings for NeuroLearn Activity Module.
 *
 * @package    mod_neurolearn
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['modulename'] = 'NeuroLearn Adaptativo';
$string['modulenameplural'] = 'Lecturas Adaptativas NeuroLearn';
$string['modulename_help'] = 'El módulo NeuroLearn permite a los docentes crear lecturas interactivas que monitorizan la atención del estudiante mediante Machine Learning pasivo y disparan microquices de Active Recall para reactivar la concentración.';
$string['pluginname'] = 'NeuroLearn Adaptativo';
$string['pluginadministration'] = 'Administración de NeuroLearn';
$string['noneurolearns'] = 'No hay actividades NeuroLearn en este curso.';

// Capacidades
$string['neurolearn:addinstance'] = 'Añadir una nueva lectura adaptativa NeuroLearn';
$string['neurolearn:view'] = 'Ver contenido de la lectura NeuroLearn';
$string['neurolearn:betracked'] = 'Ser monitorizado por el motor de atención NeuroLearn';
$string['neurolearn:viewreports'] = 'Ver reporte de analítica y curvas de atención';
$string['neurolearn:manage'] = 'Gestionar parámetros avanzados del motor cognitivo';

// Formulario de edición docente
$string['general'] = 'Configuración General';
$string['name'] = 'Título de la Lectura';
$string['reading_content'] = 'Contenido Educativo de la Lectura';
$string['reading_content_help'] = 'Pegue o redacte el contenido que el estudiante deberá asimilar. Durante su lectura, el modelo ML analizará su interacción motriz.';
$string['min_reading_time'] = 'Tiempo Mínimo de Lectura (segundos)';
$string['min_reading_time_help'] = 'Tiempo promedio estimado para completar la lectura. No se dispararán microquices ni se consolidará la nota antes de este tiempo.';
$string['attention_threshold'] = 'Sensibilidad / Umbral de Baja Atención';
$string['attention_threshold_help'] = 'Puntaje entre 0.10 y 0.90 por debajo del cual el motor disparará un microquiz de Active Recall. Recomendado: 0.40.';
$string['grade_settings'] = 'Calificación en Libro de Calificaciones';
$string['error_min_reading_time'] = 'El tiempo mínimo de lectura no puede ser negativo.';
$string['error_attention_threshold'] = 'El umbral de atención debe estar entre 0.10 y 0.90.';
$string['error_grade'] = 'La calificación máxima debe ser mayor que cero.';

// Visor de lectura (view.php)
$string['teacher_mode_notice'] = 'Modo Docente / Vista Previa: El seguimiento de atención y telemetría de IA están inactivos para su rol.';
$string['teacher_mode_detail'] = 'Su rol no es monitorizado. Puede revisar la lectura y consultar el dashboard analítico del curso.';
$string['student_mode_active'] = 'Sesión Activa: Su concentración está siendo asistida por NeuroLearn en tiempo real.';
$string['tracking_unavailable'] = 'Seguimiento temporalmente no disponible';
$string['tracking_unavailable_detail'] = 'No fue posible establecer la sesión segura con el motor neurocognitivo. La lectura sigue disponible; intente recargar la página o contacte al administrador.';
$string['monitoring_interval'] = 'Microinteracciones anónimas cada 5 segundos';
$string['privacy_notice_title'] = 'Aviso de privacidad:';
$string['privacy_notice_detail'] = 'Solo se registran microinteracciones (scroll, clics, movimiento y visibilidad de pestaña) con fines pedagógicos. No se captura contenido de teclado ni datos sensibles.';
$string['view_dashboard'] = 'Ver Dashboard Analítico';
$string['reading_in_progress'] = 'Lectura en progreso... Mantén tu enfoque.';
$string['finish_reading'] = 'Completar y Guardar Sesión';
$string['session_saved'] = 'Sesión completada y sincronizada exitosamente con el Libro de Calificaciones.';
$string['session_too_short'] = 'La sesión aún no alcanza el tiempo mínimo de lectura configurado. Continúe leyendo antes de finalizar.';
$string['finalize_failed'] = 'No fue posible consolidar la sesión con el motor neurocognitivo. Intente nuevamente.';
$string['notallowed'] = 'No tiene permiso para finalizar esta sesión.';
$string['no_analytics_yet'] = 'Aún no hay datos analíticos suficientes para esta actividad.';

// Microquiz y Active Recall
$string['quiz_title'] = '🧠 Estímulo Cognitivo: Active Recall';
$string['quiz_subtitle'] = 'Detectamos una breve caída de atención. Reactiva tu corteza prefrontal respondiendo esta pregunta clave:';
$string['quiz_submit'] = 'Verificar Respuesta';
$string['quiz_correct'] = '¡Excelente! Respuesta correcta. Atención reactivada.';
$string['quiz_incorrect'] = 'No del todo correcta, pero la recuperación activa fortalece tus vías sinápticas. ¡Continúa con la lectura!';
$string['quiz_continue'] = 'Continuar Lectura';

// Reporte y Métricas (report.php)
$string['report_title'] = 'Panel de Analítica Neurocognitiva';
$string['activity_label'] = 'Actividad';
$string['cohort'] = 'Cohorte';
$string['average_focus'] = 'Enfoque promedio';
$string['cognitive_retention'] = 'Retención cognitiva';
$string['total_students'] = 'Estudiantes Evaluados';
$string['average_attention'] = 'Promedio General de Atención';
$string['interventions_triggered'] = 'Microquices Desplegados';
$string['retention_rate'] = 'Tasa de Acierto Cognitivo';
$string['attention_timeline'] = 'Curva Temporal de Atención Sostenida';
$string['student_details'] = 'Detalle Individual por Alumno';
$string['student'] = 'Estudiante';
$string['microquizzes'] = 'Microquices';
$string['correct_answers'] = 'Aciertos';
$string['moodle_grade'] = 'Nota Moodle';
$string['last_session'] = 'Última sesión';
$string['userid'] = 'Usuario';
$string['back_to_reading'] = 'Volver a la lectura';
$string['recalculate_grades'] = 'Recalcular calificaciones';
$string['grades_recalculated'] = 'Calificaciones recalculadas y sincronizadas con el Libro de Calificaciones.';
$string['no_students_yet'] = 'Todavía no hay estudiantes con sesiones consolidadas en esta actividad.';

// Reinicio de curso
$string['reset_grades'] = 'Eliminar calificaciones de NeuroLearn';
$string['reset_completion'] = 'Reiniciar estado de finalización de NeuroLearn';

// Eventos
$string['event_session_completed'] = 'Sesión de lectura NeuroLearn completada';

// Ajustes de Administración (settings.php)
$string['settings_general'] = 'Conexión con Microservicio NeuroLearn FastAPI';
$string['settings_general_desc'] = 'Parámetros de conexión HTTP y autenticación HMAC para el motor de Machine Learning.';
$string['setting_api_url'] = 'URL de la API NeuroLearn (Cliente / Navegador)';
$string['setting_api_url_desc'] = 'Dirección pública del microservicio FastAPI accesible desde el navegador del estudiante (ej. http://localhost:8010).';
$string['setting_internal_api_url'] = 'URL Interna de la API NeuroLearn (Servidor a Servidor)';
$string['setting_internal_api_url_desc'] = 'Dirección interna de red privada utilizada por PHP cURL dentro de Docker o Kubernetes (ej. http://neurolearn_api:8000).';
$string['setting_secret_key'] = 'Clave Secreta Compartida (HMAC-SHA256)';
$string['setting_secret_key_desc'] = 'Secreto compartido para firmar los handshakes criptográficos de sesión entre Moodle y FastAPI. Debe coincidir exactamente con MOODLE_NEUROLEARN_SECRET_KEY del backend. Sin este valor el seguimiento no funciona.';
$string['setting_api_verify_ssl'] = 'Verificar certificado SSL de la API';
$string['setting_api_verify_ssl_desc'] = 'Mantenga activado en producción. Desactívelo solo en entornos locales con certificados autofirmados.';
$string['setting_api_ca_cert'] = 'Ruta del certificado CA de la API';
$string['setting_api_ca_cert_desc'] = 'Ruta absoluta al certificado CA (PEM) usado para validar el TLS del microservicio. Opcional.';
$string['setting_track_teachers'] = 'Habilitar Seguimiento a Docentes';
$string['setting_track_teachers_desc'] = 'Si se desmarca (recomendado), SOLO los usuarios con rol de Estudiante son monitorizados, garantizando la pureza de los datos analíticos.';
$string['setting_batch_interval'] = 'Frecuencia de Envío de Lotes (ms)';
$string['setting_batch_interval_desc'] = 'Frecuencia en milisegundos con la que el navegador despacha las microinteracciones al servidor (Por defecto: 5000 ms).';

// Privacidad (GDPR / Moodle Privacy API)
$string['privacy:metadata'] = 'El módulo NeuroLearn almacena calificaciones consolidadas y envía telemetría anónima de microinteracciones al motor neurocognitivo.';
$string['privacy:metadata:neurolearn_grades'] = 'Registro local de calificaciones consolidadas por estudiante y actividad.';
$string['privacy:metadata:neurolearn_grades:neurolearn_id'] = 'Identificador de la actividad NeuroLearn.';
$string['privacy:metadata:neurolearn_grades:userid'] = 'Identificador del estudiante en Moodle.';
$string['privacy:metadata:neurolearn_grades:attention_average'] = 'Promedio de atención calculado durante la sesión.';
$string['privacy:metadata:neurolearn_grades:quizzes_answered'] = 'Cantidad de microquices respondidos.';
$string['privacy:metadata:neurolearn_grades:quizzes_correct'] = 'Cantidad de microquices respondidos correctamente.';
$string['privacy:metadata:neurolearn_grades:final_grade'] = 'Calificación final sincronizada con el Libro de Calificaciones.';
$string['privacy:metadata:neurolearn_grades:timemodified'] = 'Fecha de la última actualización del registro.';
$string['privacy:metadata:neurolearn_api'] = 'Servicio externo FastAPI que procesa la telemetría de microinteracciones para estimar atención.';
$string['privacy:metadata:neurolearn_api:userid'] = 'Identificador seudonimizado del estudiante enviado al motor analítico.';
$string['privacy:metadata:neurolearn_api:activityid'] = 'Identificador de la actividad enviada al motor analítico.';
$string['privacy:metadata:neurolearn_api:events'] = 'Microinteracciones (scroll, clics, movimiento, teclado, táctil y visibilidad de pestaña) usadas para inferir atención.';

// v3: Parámetros neurocognitivos y Quizzes Personalizados por Actividad (Opción B)
$string['setting_site_id'] = 'Identificador de Sitio / Campus (Multi-instancia)';
$string['setting_site_id_desc'] = 'Identificador único de esta plataforma Moodle (ej. espoch-grado, default) para evitar colisiones de IDs de actividad en despliegues compartidos.';
$string['task_sync_pending_quizzes'] = 'Reconciliar bancos de quizzes pendientes con FastAPI';

$string['active_recall_settings'] = 'Active Recall y Banco de Quizzes (Tema X)';
$string['quiz_source_mode'] = 'Origen de las preguntas del microquiz';
$string['quiz_source_mode_help'] = 'En modo "Solo personalizados" únicamente se muestran las preguntas cargadas en la pestaña Quizzes de esta actividad (evita preguntas genéricas fuera de tema).';
$string['quiz_source_custom_only'] = 'Solo preguntas personalizadas de esta lectura (Recomendado)';
$string['quiz_source_custom_fallback'] = 'Personalizadas primero, con respaldo genérico demo si está vacío';
$string['cooldown_seconds'] = 'Tiempo de espera post-quiz (segundos)';
$string['cooldown_seconds_help'] = 'Período refractario obligatorio medido desde que el estudiante responde y cierra el modal (recomendado por neurociencia: 90 a 120 s, con incremento progresivo +50%).';
$string['max_interventions'] = 'Máximo de microquices por sesión';
$string['max_interventions_help'] = 'Tope de intervenciones de Active Recall por sesión para evitar saturación cognitiva (0 = sin límite, recomendado: 4).';
$string['allow_repeat_questions'] = 'Permitir repetir preguntas en la misma sesión';
$string['allow_repeat_questions_help'] = 'Si se desmarca (recomendado), cada pregunta del banco de esta actividad se muestra como máximo una vez por sesión.';
$string['error_cooldown_seconds'] = 'El tiempo de espera post-quiz debe estar entre 30 y 600 segundos.';
$string['error_max_interventions'] = 'El máximo de microquices debe estar entre 0 y 20.';
$string['error_max_questions'] = 'Se alcanzó el límite máximo de {$a} preguntas por actividad.';

$string['quizzes_tab_nav'] = 'Quizzes (Active Recall)';
$string['quizzes_tab_title'] = 'Banco de Quizzes Personalizados (Tema X)';
$string['manage_quizzes_btn'] = 'Gestionar Quizzes ({$a})';
$string['quiz_empty_warning_title'] = 'Sin preguntas personalizadas cargadas:';
$string['quiz_empty_warning_detail'] = 'Esta actividad está en modo "Solo personalizadas" y aún no tiene preguntas del tema. Los microquices no se dispararán hasta que agregue al menos una pregunta.';
$string['quiz_add_now'] = 'Cargar preguntas ahora →';
$string['quiz_empty_bank'] = 'Todavía no hay preguntas personalizadas en esta actividad. Agregue una manualmente o importe un archivo plano (CSV, JSON o Aiken).';

$string['quiz_sync_status_ok'] = 'Banco sincronizado con el motor NeuroLearn';
$string['quiz_sync_status_pending'] = 'Sincronización pendiente con FastAPI (los cambios están a salvo en Moodle y se reintentarán automáticamente)';
$string['quiz_sync_status_unreachable'] = 'No se pudo verificar conexión con FastAPI (revise URL interna y clave HMAC; los datos siguen a salvo en Moodle)';
$string['quiz_remote_active_count'] = 'Motor IA: {$a} activas';
$string['quiz_local_count'] = 'Moodle: {$a} activas';
$string['quiz_sync_now'] = 'Sincronizar ahora';
$string['quiz_sync_success'] = 'Banco de quizzes sincronizado correctamente con el motor NeuroLearn.';
$string['quiz_sync_pending_notice'] = 'No se pudo conectar con FastAPI ahora; quedó marcado para sincronización automática.';
$string['quiz_saved_synced'] = 'Pregunta guardada y sincronizada con el motor NeuroLearn.';
$string['quiz_saved_sync_pending'] = 'Pregunta guardada en Moodle. Sincronización con FastAPI pendiente (se reintentará automáticamente).';
$string['quiz_updated_synced'] = 'Estado de la pregunta actualizado y sincronizado.';
$string['quiz_deleted_synced'] = 'Pregunta eliminada y sincronizada (historial previo preservado).';

$string['quiz_add_question'] = 'Nueva pregunta';
$string['quiz_edit_question'] = 'Editar pregunta';
$string['quiz_save_question'] = 'Guardar pregunta';
$string['quiz_field_question'] = 'Enunciado de la pregunta';
$string['quiz_field_option'] = 'Opción {$a}';
$string['quiz_field_correct'] = 'Respuesta correcta';
$string['quiz_field_difficulty'] = 'Dificultad';
$string['quiz_field_topic'] = 'Tema / Subtema';
$string['quiz_field_explanation'] = 'Explicación / Retroalimentación (opcional)';
$string['quiz_field_active'] = 'Pregunta activa';
$string['quiz_field_status'] = 'Estado';
$string['quiz_actions'] = 'Acciones';
$string['quiz_status_active'] = 'Activa';
$string['quiz_status_inactive'] = 'Inactiva';
$string['quiz_enable'] = 'Activar';
$string['quiz_disable'] = 'Desactivar';
$string['difficulty_easy'] = 'Fácil';
$string['difficulty_medium'] = 'Media';
$string['difficulty_hard'] = 'Difícil';
$string['error_quiz_question_short'] = 'Ingrese un enunciado de al menos 3 caracteres.';
$string['error_quiz_min_options'] = 'Debe ingresar al menos 2 opciones válidas.';
$string['error_quiz_duplicate_option'] = 'Esta opción está duplicada.';
$string['error_quiz_correct_empty'] = 'La respuesta correcta seleccionada corresponde a una opción vacía.';

$string['quiz_import_btn'] = 'Importar archivo plano';
$string['quiz_import_heading'] = 'Importar preguntas desde archivo plano (CSV / JSON / Aiken)';
$string['quiz_import_help_plain'] = 'Suba un archivo plano sin IA ni RAG (máximo 512 KB y 100 preguntas). Se mostrará una vista previa antes de guardar.';
$string['quiz_import_format'] = 'Formato del archivo';
$string['quiz_format_auto'] = 'Detección automática (CSV / JSON / Aiken)';
$string['quiz_import_mode'] = 'Modo de carga';
$string['quiz_import_mode_append'] = 'Agregar a las preguntas existentes';
$string['quiz_import_mode_replace'] = 'Reemplazar el banco actual de esta actividad';
$string['quiz_import_file'] = 'Archivo de preguntas (.csv, .json, .txt)';
$string['quiz_import_preview_btn'] = 'Analizar y previsualizar';
$string['quiz_import_preview_title'] = 'Vista previa de importación';
$string['quiz_import_errors_found'] = 'Se encontraron observaciones en el archivo:';
$string['quiz_import_confirm_btn'] = 'Confirmar e importar {$a} preguntas';
$string['quiz_import_nothing'] = 'No hay preguntas válidas para importar.';
$string['quiz_import_done'] = 'Se importaron {$a} preguntas correctamente.';
