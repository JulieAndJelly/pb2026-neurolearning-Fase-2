<?php
/**
 * Crea un curso de demostracion con una actividad NeuroLearn y un usuario estudiante,
 * configura las URLs del plugin y valida el handshake HMAC contra FastAPI.
 *
 * Uso (dentro del stack Docker):
 *   docker compose exec -u daemon moodle_app php /opt/neurolearn-scripts/seed_demo.php
 *
 * @package    mod_neurolearn
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require('/bitnami/moodle/config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->libdir . '/moodlelib.php');
require_once($CFG->dirroot . '/mod/neurolearn/lib.php');

$USER = get_admin();
\core\session\manager::set_user(get_admin());

echo "== Configurando URLs del plugin ==\n";
set_config('api_url', 'http://localhost:8010', 'mod_neurolearn');
set_config('internal_api_url', 'http://neurolearn_api:8000', 'mod_neurolearn');
set_config('batch_interval', '5000', 'mod_neurolearn');
set_config('track_teachers', '0', 'mod_neurolearn');
set_config('api_verify_ssl', '1', 'mod_neurolearn');

// El secreto HMAC NUNCA se escribe en el repositorio ni en la base de datos
// como valor fijo. api_client.php lo lee del entorno del contenedor.
$shared_secret = getenv('MOODLE_NEUROLEARN_SECRET_KEY');
if (!empty($shared_secret)) {
    set_config('secret_key', $shared_secret, 'mod_neurolearn');
    echo "Secreto HMAC tomado de MOODLE_NEUROLEARN_SECRET_KEY.\n";
} else {
    echo "AVISO: MOODLE_NEUROLEARN_SECRET_KEY no está definido. Configure el secreto en la administración del plugin.\n";
}
echo "OK\n";

echo "== Categoria ==\n";
$catname = 'NeuroLearn Demo';
$cat = $DB->get_record('course_categories', ['name' => $catname]);
if (!$cat) {
    $cat = core_course_category::create((object)[
        'name' => $catname,
        'parent' => 0,
        'idnumber' => '',
        'description' => 'Categoria de pruebas NeuroLearn',
    ]);
}
echo "categoria id={$cat->id}\n";

echo "== Curso ==\n";
$course = $DB->get_record('course', ['shortname' => 'NEURO-TEST']);
if (!$course) {
    $course = create_course((object)[
        'fullname' => 'Curso de Prueba NeuroLearn',
        'shortname' => 'NEURO-TEST',
        'category' => $cat->id,
        'summary' => '<p>Curso de demostracion para probar el plugin mod_neurolearn.</p>',
        'summaryformat' => FORMAT_HTML,
        'format' => 'topics',
        'numsections' => 3,
        'visible' => 1,
        'startdate' => time(),
    ]);
}
echo "curso id={$course->id}\n";

echo "== Actividad NeuroLearn ==\n";
$module = $DB->get_record('modules', ['name' => 'neurolearn'], '*', MUST_EXIST);
$cmrec = $DB->get_record('course_modules', ['course' => $course->id, 'module' => $module->id]);
if (!$cmrec) {
    $content = '<h3>La neurociencia de la atencion sostenida</h3>'
        . '<p>La atencion sostenida es la capacidad de mantener el foco en una tarea durante periodos prolongados. '
        . 'En el aprendizaje universitario, la lectura pasiva sin interaccion suele provocar <em>mind-wandering</em> '
        . 'tras 8 a 12 minutos continuos.</p>'
        . '<p>NeuroLearn detecta de forma pasiva (sin camara) los patrones cinematicos del cursor y el scroll. '
        . 'Cuando el modelo Random Forest estima una caida de atencion, activa un microquiz de recuperacion activa '
        . 'para reactivar la corteza prefrontal.</p>'
        . '<p>Este texto es solo de demostracion: desplazate lentamente por la pagina, deja de mover el mouse y '
        . 'observa como el motor adaptativo dispara el modal de Active Recall.</p>';

    $mi = (object)[
        'modulename' => 'neurolearn',
        'course' => $course->id,
        'section' => 0,
        'visible' => 1,
        'visibleoncoursepage' => 1,
        'name' => 'Lectura adaptativa de prueba',
        'introeditor' => ['text' => '<p>Actividad de demostracion NeuroLearn.</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
        'reading_content_editor' => ['text' => $content, 'format' => FORMAT_HTML, 'itemid' => 0],
        'min_reading_time' => 60,
        'attention_threshold' => '0.40',
        'quiz_source_mode' => 'custom_only',
        'cooldown_seconds' => 90,
        'max_interventions' => 4,
        'allow_repeat_questions' => 0,
        'grade' => 100,
        'cmidnumber' => '',
        'groupmode' => 0,
        'groupingid' => 0,
        'completion' => 0,
        'completionview' => 0,
        'completionexpected' => 0,
    ];
    $mi = create_module($mi);
    $cmrec = $DB->get_record('course_modules', ['id' => $mi->coursemodule], '*', MUST_EXIST);
}
echo "course module id={$cmrec->id} instancia={$cmrec->instance}\n";

echo "== Sembrando banco plano de quizzes personalizados (Tema X) ==\n";
$neurolearnrec = $DB->get_record('neurolearn', ['id' => $cmrec->instance], '*', MUST_EXIST);
if (\mod_neurolearn\quiz_manager::count_active_questions($neurolearnrec->id) === 0) {
    $demoquestions = [
        [
            'question_text' => '¿Tras cuántos minutos de lectura pasiva suele aparecer el fenómeno de mind-wandering?',
            'options' => [
                'Entre 8 y 12 minutos continuos',
                'Después de 90 minutos continuos',
                'Únicamente al terminar la lectura',
                'En menos de 5 segundos',
            ],
            'correct_index' => 0,
            'correct_answer' => 'Entre 8 y 12 minutos continuos',
            'difficulty' => 'Facil',
            'topic' => 'Atención Sostenida',
            'explanation' => 'La lectura pasiva sin interacción suele decaer tras 8 a 12 minutos continuos.',
            'active' => 1,
        ],
        [
            'question_text' => '¿Cómo detecta NeuroLearn los patrones de atención del estudiante sin invadir su privacidad?',
            'options' => [
                'Grabando video permanente con cámara web',
                'Analizando de forma pasiva patrones cinemáticos de cursor, scroll y visibilidad de pestaña',
                'Leyendo los archivos locales del estudiante',
                'Solicitando contraseñas externas',
            ],
            'correct_index' => 1,
            'correct_answer' => 'Analizando de forma pasiva patrones cinemáticos de cursor, scroll y visibilidad de pestaña',
            'difficulty' => 'Media',
            'topic' => 'Atención Sostenida',
            'explanation' => 'NeuroLearn opera sin cámaras usando telemetría pasiva y un clasificador Random Forest local.',
            'active' => 1,
        ],
        [
            'question_text' => '¿Qué región cerebral busca reactivar el microquiz de Active Recall al detectar baja atención sostenida?',
            'options' => [
                'La corteza prefrontal',
                'El bulbo raquídeo exclusivamente',
                'La retina periférica',
                'El cerebelo motor reflejo',
            ],
            'correct_index' => 0,
            'correct_answer' => 'La corteza prefrontal',
            'difficulty' => 'Media',
            'topic' => 'Atención Sostenida',
            'explanation' => 'La recuperación activa estimula la corteza prefrontal y favorece la consolidación en memoria a largo plazo.',
            'active' => 1,
        ],
    ];
    $imp = \mod_neurolearn\quiz_manager::import_questions($neurolearnrec, $demoquestions, 'append');
    echo "Quizzes demo importados: {$imp['imported']} | Sync FastAPI: " . (!empty($imp['sync']['success']) ? 'OK' : 'PENDIENTE') . "\n";
} else {
    echo "La actividad ya cuenta con quizzes personalizados.\n";
}

echo "== Usuario estudiante ==\n";
$student = $DB->get_record('user', ['username' => 'estudiante', 'deleted' => 0]);
if (!$student) {
    $student = create_user_record('estudiante', 'Student123!', 'manual');
    if (!$student) {
        echo "ERROR creando usuario\n";
        exit(1);
    }
    $student->firstname = 'Estudiante';
    $student->lastname = 'Demo';
    $student->email = 'estudiante@neurolearn.local';
    $student->city = 'Riobamba';
    $student->country = 'EC';
    $student->confirmed = 1;
    $DB->update_record('user', $student);
    $student = $DB->get_record('user', ['id' => $student->id]);
}
echo "estudiante id={$student->id} (usuario: estudiante / Student123!)\n";

echo "== Matriculando estudiante ==\n";
$studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
$manual = null;
foreach (enrol_get_instances($course->id, false) as $inst) {
    if ($inst->enrol === 'manual') {
        $manual = $inst;
        break;
    }
}
if (!$manual) {
    $enrol = enrol_get_plugin('manual');
    $instid = $enrol->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED, 'roleid' => $studentrole->id]);
    $manual = $DB->get_record('enrol', ['id' => $instid], '*', MUST_EXIST);
}
if (!is_enrolled(context_course::instance($course->id), $student->id, '', true)) {
    enrol_get_plugin('manual')->enrol_user($manual, $student->id, $studentrole->id);
}
echo "OK\n";

echo "== Prueba de handshake HMAC contra FastAPI ==\n";
$auth = \mod_neurolearn\api_client::request_auth_token($student->id, $cmrec->instance, $course->id, 'student');
if (!empty($auth['success']) && !empty($auth['token'])) {
    echo "HANDSHAKE OK: token=" . substr($auth['token'], 0, 25) . "... session_id=" . ($auth['session_id'] ?? '-') . "\n";
} else {
    echo "HANDSHAKE FALLO: " . ($auth['error'] ?? 'desconocido') . "\n";
}

echo "\n== LISTO ==\n";
echo "Moodle:      http://localhost:8090\n";
echo "Curso:       http://localhost:8090/course/view.php?id={$course->id}\n";
echo "Actividad:   http://localhost:8090/mod/neurolearn/view.php?id={$cmrec->id}\n";
echo "Admin:       admin / Admin123!\n";
echo "Estudiante:  estudiante / Student123!\n";
echo "API docs:    http://localhost:8010/docs\n";
