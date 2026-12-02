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
$string['privacy:metadata:neurolearn_api:events'] = 'Microinteracciones (scroll, clics, movimiento, visibilidad de pestaña) usadas para inferir atención.';
