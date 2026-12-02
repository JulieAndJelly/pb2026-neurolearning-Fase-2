# Auditoría técnica — `mod_neurolearn` (Fase 2)

**Proyecto:** NeuroLearn — PoliByte Innovation Challenge 2026
**Componente auditado:** plugin de Moodle `mod_neurolearn` + integración con la API FastAPI
**Fecha de auditoría:** 2026-12-01
**Entorno:** stack Docker `neurolearn` (Moodle 5.3.1, PostgreSQL 17, FastAPI, PostgreSQL 15)
**Alcance:** instalación, formulario de actividad, vista de estudiante, dashboard docente, Gradebook, backup/restore, eventos, privacidad, ZIP de distribución.
**Naturaleza:** auditoría de solo lectura. No se modificó la configuración del sitio; las pruebas que crearon datos se revirtieron al finalizar.

---

## 0. Cómo está documentado este informe (método)

Para que cualquier integrante pueda replicar o ampliar la auditoría, el documento usa siempre la misma estructura de cinco bloques:

1. **Bitácora de pruebas (sección 4):** qué se quiso comprobar, con qué comando, qué salió y qué conclusión dejó. Es la parte que explica *cómo se encontraron los errores*.
2. **Hallazgo (sección 5):** ficha con severidad, síntoma, evidencia literal, causa raíz, archivos implicados y corrección sugerida.
3. **Criterio de aceptación:** prueba objetiva que debe pasar después de corregir.
4. **Matriz de trazabilidad (sección 6):** relación hallazgo → archivo → estado.
5. **Anexos:** caso del ZIP, scripts reproducibles y checklist final.

Regla de oro: **ningún hallazgo se registra sin evidencia ejecutable** (comando + salida). Así la persona que corrige puede reproducir el fallo antes de tocar código y verificar la corrección después.

---

## 1. Resumen ejecutivo

| Severidad | Cantidad | Hallazgos |
|---|---|---|
| 🔴 Crítica | 4 | H-01 backup/restore, H-02 borrado bloqueado, H-03 Gradebook sin sincronización, H-04 Privacy API |
| 🟠 Alta | 5 | H-05 `index.php`, H-06 eventos, H-07 reset de curso, H-08 último lote, H-09 gráfico ficticio |
| 🟡 Media | 3 | H-10 parámetros inertes, H-11 sin web services, H-12 XSS potencial |
| 🟢 Baja | 1 | H-13 detalles varios |

**Lo que sí funciona:** instalación y validación del ZIP, alta/edición de la actividad desde el formulario, `view.php`, `report.php` con control de permisos, archivos de idioma completos y bundles AMD servidos correctamente.

**Mensaje para la defensa:** el plugin *se ve* funcional (tracking + modal + dashboard), pero **no cierra el ciclo con Moodle**: no guarda notas, no registra eventos, no se puede respaldar y no se puede borrar con la papelera activa.

---

## 2. Entorno y alcance

| Elemento | Valor |
|---|---|
| Moodle | 5.3.1 (Build 20261112) |
| `$CFG->wwwroot` | `http://localhost:8090` |
| Contenedor Moodle | `neurolearn-moodle_app-1` |
| BD Moodle | `neurolearn-moodle_db-1` (PostgreSQL 17) |
| API | `neurolearn-neurolearn_api-1` (FastAPI, `http://localhost:8010`) |
| BD analítica | `neurolearn-neurolearn_db-1` (PostgreSQL 15) |
| Curso demo | `NEURO-TEST`, `course id=2` |
| Actividad demo | `mdl_course_modules.id=2`, instancia `mdl_neurolearn.id=1` |

Comandos base usados durante toda la auditoría:

```bash
# Estado del stack
docker compose ps

# Consola SQL de Moodle
docker exec neurolearn-moodle_db-1 psql -U moodleuser -d moodledb -c "SELECT ..."

# Ejecutar PHP dentro del contenedor (siempre como daemon)
docker cp script.php neurolearn-moodle_app-1:/tmp/script.php
docker exec -u daemon neurolearn-moodle_app-1 php /tmp/script.php
```

> **Importante:** los scripts CLI deben ejecutarse con `-u daemon`. Si se ejecutan como `root`, dejan cachés y ficheros con propietario incorrecto en `moodledata` y aparecen errores de permisos posteriores.

---

## 3. Técnicas aplicadas

| Técnica | Qué permite detectar | Herramienta |
|---|---|---|
| Validación con el instalador oficial | ZIP inválido, componente mal declarado, permisos de escritura | `tool_installaddon_installer`, `core\update\validator` |
| Prueba de formulario por HTTP | Que el alta/edición funcione de verdad (no solo que renderice) | `curl` + POST multipart con todos los campos |
| Consultas SQL de verificación | Notas, eventos, observers, grade items | `psql` |
| Ejecución real de backup | Clases de backup/restore ausentes | `backup_controller` |
| Borrado real de módulo | Interacción con la Papelera de reciclaje | `course_delete_module()` |
| API de privacidad | Cumplimiento GDPR | `core_privacy\manager::component_is_compliant()` |
| Revisión de código | Lógica JS, XSS, parámetros muertos | lectura de `amd/src`, `lib.php`, `view.php` |

---

## 4. Bitácora de pruebas (paso a paso)

### P-01 — Verificar que el plugin está instalado y operativo

**Objetivo:** confirmar el punto de partida.
**Procedimiento:**

```bash
docker compose ps
docker exec neurolearn-moodle_db-1 psql -U moodleuser -d moodledb -t -c \
  "SELECT 'cm='||cm.id||' inst='||cm.instance FROM mdl_course_modules cm
   JOIN mdl_modules m ON m.id=cm.module WHERE m.name='neurolearn';"
```

**Resultado:** stack *healthy*, `cm=2 inst=1`, curso `NEURO-TEST` (`id=2`).
**Conclusión:** el plugin está instalado y la actividad demo existe. Se puede auditar.

---

### P-02 — Validar el ZIP con el instalador real de Moodle

**Objetivo:** saber si el `mod_neurolearn.zip` actual es instalable por la UI.
**Procedimiento (PHP CLI):**

```php
$installer = tool_installaddon_installer::instance();
$pluginman = core_plugin_manager::instance();
var_dump($pluginman->get_plugin_zip_root_dir($zip));      // raíz del paquete
var_dump($installer->detect_plugin_component($zip));       // componente declarado
// y después:
$cm = new \core\update\code_manager();
$files = $cm->unzip_plugin_file($zip, $tmp, 'neurolearn');
$validator = \core\update\validator::instance($tmp, $files);
$validator->assert_plugin_type('mod');
$validator->assert_moodle_version($CFG->version);
$validator->execute();
```

**Resultado:**

```
root dir: 'mod_neurolearn'
componente detectado: 'mod_neurolearn'
unzip_plugin_file(root='neurolearn')... OK (33 rutas)
resultado: VALIDO
  [OK] Name of the plugin to be installed "neurolearn"
  [OK] Full component name "mod_neurolearn"
  [Warning] Target location already exists and will be removed
```

**Conclusión:** el ZIP actual **sí es válido**. El problema histórico de subida no era el contenido del plugin, sino los permisos del ZIP (ver Anexo A).

---

### P-03 — Reproducir el fallo de subida con los ZIP que quedaron guardados

**Objetivo:** explicar por qué la subida fallaba.
**Procedimiento:** se localizaron los intentos en el volumen de Moodle 5.3:

```bash
docker run --rm -v moodle53_moodledata:/v alpine \
  sh -c "ls -lanR /v/temp/tool_installaddon"
```

Se encontraron **7 intentos** (`plugin.zip`, 19-nov 04:28–04:32). Se copiaron y se inspeccionaron los modos POSIX:

```python
import zipfile
z = zipfile.ZipFile("plugin.zip")
print(sorted({oct((i.external_attr >> 16) & 0o777) for i in z.infolist()}))
```

**Resultado:**

```
ZIP A (442.090 bytes, 196 entradas): modos = ['0o0']   -> sin permiso de lectura
ZIP B (440.950 bytes, 186 entradas): modos = ['0o666'] -> correcto
```

Se reprodujo el flujo de Moodle con el ZIP A:

```
1) detect_plugin_component() -> false
   Warning: file_get_contents(.../version.php): Failed to open stream: No such file or directory
2) unzip_plugin_file()       -> EXCEPCIÓN core_plugin/corrupted_archive_structure
```

**Conclusión:** confirmado. El ZIP tenía los archivos en modo `000`; Linux no puede leerlos y Moodle aborta. Ver Anexo A para la causa y la solución.

---

### P-04 — Probar el alta de actividad desde el formulario (no solo el render)

**Objetivo:** verificar el flujo real de creación.
**Procedimiento:** login por HTTP, `GET` del formulario, extracción de **todos** los campos ocultos y `POST` multipart con:

```
name, introeditor[text|format|itemid],
reading_content_editor[text|format],
min_reading_time, attention_threshold,
grade[modgrade_type]=point, grade[modgrade_point]=80,
availabilityconditionsjson={"op":"&","c":[],"showc":[]},
visible, cmidnumber, groupmode, groupingid, completion, ...
```

**Resultado:** `POST HTTP 200`, redirección al curso y registro creado:

```
 id | name                      | grade | reading_format | len
----+---------------------------+-------+----------------+-----
  4 | Actividad con nota 80     |    80 |              1 |  46
```

El grade item se creó con `grademax = 80`.
**Conclusión:** el formulario **funciona** (alta y edición). Los errores que aparecieron en intentos previos eran por POST incompletos, no por el plugin.

---

### P-05 — Verificar la vista del estudiante y el reporte del docente

**Procedimiento:** sesiones HTTP separadas (`admin` y `estudiante`).

| Petición | Resultado |
|---|---|
| `GET /mod/neurolearn/view.php?id=2` como estudiante | **200** + tracker AMD + contenedor de lectura + botón finalizar + banner alumno |
| `GET /mod/neurolearn/report.php?id=2` como estudiante | **404** (permiso denegado, correcto) |
| `GET /mod/neurolearn/report.php?id=2` como admin | **200** + `<canvas id="neurolearn-attention-chart">` |
| `GET /mod/neurolearn/index.php?id=2` | **404** (archivo inexistente → H-05) |

**Conclusión:** vistas y permisos OK; falta el `index.php`.

---

### P-06 — Probar el backup real del curso

**Objetivo:** comprobar que `FEATURE_BACKUP_MOODLE2` está implementado.
**Procedimiento:**

```php
$bc = new backup_controller(backup::TYPE_1COURSE, 2, backup::FORMAT_MOODLE,
    backup::INTERACTIVE_NO, backup::MODE_GENERAL, $admin->id);
$bc->execute_plan();
```

**Resultado:**

```
plugin_supports(FEATURE_BACKUP_MOODLE2) = TRUE
existe .../backup_neurolearn_activity_task.class.php = NO
BACKUP ERROR: Error :: Class "backup_neurolearn_activity_task" not found
```

**Conclusión:** el backup del curso **falla** (H-01).

---

### P-07 — Intentar borrar la actividad

**Objetivo:** comprobar el ciclo de vida.
**Procedimiento:**

```php
course_delete_module($cmid);
```

**Resultado:**

```
!!! Exception - Class "backup_neurolearn_activity_task" not found !!!
Stack: course_delete_module()
  -> tool_recyclebin_pre_course_module_delete()
  -> backup_controller
  -> backup_factory::get_backup_activity_task()
```

**Conclusión:** con la Papelera de reciclaje activa (por defecto), la actividad **no se puede borrar** (H-02). Se pudo limpiar desactivando temporalmente `tool_recyclebin/coursebinenable`.

---

### P-08 — Verificar el Gradebook

**Procedimiento:**

```sql
SELECT COUNT(*) FROM mdl_neurolearn_grades;                    -- 0
SELECT COUNT(*) FROM mdl_grade_grades gg
  JOIN mdl_grade_items gi ON gi.id = gg.itemid
 WHERE gi.itemmodule = 'neurolearn';                           -- 0
```

Y búsqueda en el código:

```bash
grep -rn "neurolearn_save_student_grade" src/moodle-plugin
```

**Resultado:** solo aparece la **definición** (`lib.php:186`), ninguna llamada. `db/services.php` está vacío.
**Conclusión:** el Gradebook nunca recibe notas (H-03).

---

### P-09 — Verificar eventos y observers

```sql
SELECT COUNT(*) FROM mdl_logstore_standard_log WHERE component='mod_neurolearn'; -- 0
SELECT COUNT(*) FROM mdl_events_handlers;  -- ningún observer de neurolearn
```

Revisión de `view.php`: el evento se **crea** pero nunca se dispara:

```php
$event = \mod_neurolearn\event\course_module_viewed::create([...]);
// falta $event->trigger();
```

**Conclusión:** 0 eventos registrados; `classes/observer.php` nunca se ejecuta (H-06).

---

### P-10 — Verificar la Privacy API

```php
class_exists('mod_neurolearn\privacy\provider');                 // false
$mgr->component_is_compliant('mod_neurolearn');                  // false
```

**Conclusión:** el plugin no es conforme a la API de privacidad (H-04).

---

### P-11 — Verificar el reset de curso

```bash
curl "http://localhost:8090/course/reset.php?id=2"
```

En el HTML aparece el campo `unsupneurolearn` → Moodle marca el módulo como **no soportado** para reset (H-07).

---

### P-12 — Verificar parámetros del formulario en el runtime

```bash
grep -rn "attentionThreshold\|min_reading_time" src/
```

**Resultado:** `attentionThreshold` solo se define en `view.php:68` y no se usa en el JS; `min_reading_time` solo existe en formulario, BD e idioma. El backend usa un umbral fijo (`neuro_engine.py:47`).
**Conclusión:** ambos ajustes son inertes (H-10).

---

### P-13 — Revisar los módulos AMD

Lectura de `amd/src/*.js`:

- `finishSession()` marca `readingFinished = true` **antes** de `dispatchBatch()`, y `dispatchBatch()` retorna si `readingFinished` → **se pierde el último lote** (H-08).
- `dashboard_widget.js` usa una **serie inventada** si no hay datos (H-09).
- `active_recall_modal.js` inserta contenido de la API con `innerHTML` sin escapar (H-12).

---

### P-14 — Verificar idiomas y bundles

```
claves EN: 50 | claves ES: 50 | usadas: 28
USADAS SIN DEFINIR EN EN: []
USADAS SIN DEFINIR EN ES: []
DEFINIDAS EN EN PERO NO EN ES: []
```

Los 3 bundles (`event_tracker.min.js`, `active_recall_modal.min.js`, `dashboard_widget.min.js`) responden **200**.
**Conclusión:** idiomas y AMD correctos.

---

## 5. Hallazgos

> Convención: **Síntoma** (lo que ve el usuario) → **Evidencia** (salida real) → **Causa** → **Corrección** → **Criterio de aceptación**.

---

### 🔴 H-01 — Backup/restore declarado pero no implementado

- **Severidad:** Crítica
- **Componente:** `mod_neurolearn` / backup
- **Síntoma:** cualquier backup del curso falla; no se puede exportar ni duplicar el curso.
- **Evidencia:**

```
plugin_supports(FEATURE_BACKUP_MOODLE2) = TRUE
existe .../backup/moodle2/backup_neurolearn_activity_task.class.php = NO
BACKUP ERROR: Class "backup_neurolearn_activity_task" not found
```

- **Causa raíz:** `lib.php:30-31` declara `FEATURE_BACKUP_MOODLE2 => true`, pero no existe la carpeta `backup/moodle2/` con las 4 clases obligatorias.
- **Archivos:**
  - `lib.php` (línea 30)
  - faltan:
    - `backup/moodle2/backup_neurolearn_activity_task.class.php`
    - `backup/moodle2/backup_neurolearn_stepslib.php`
    - `backup/moodle2/restore_neurolearn_activity_task.class.php`
    - `backup/moodle2/restore_neurolearn_stepslib.php`
- **Corrección sugerida:**
  1. **Parche inmediato (5 min):** cambiar `FEATURE_BACKUP_MOODLE2` a `false` en `lib.php`. Esto desbloquea backup y borrado, aunque el curso se respalde sin los datos internos de la actividad.
  2. **Solución definitiva:** implementar las 4 clases siguiendo el patrón de un módulo simple (p. ej. `mod_page`). En `backup_neurolearn_stepslib.php` añadir la tabla `neurolearn` como `backup->add_table('/neurolearn', 'neurolearn', ['id' => 'neurolearn.id'])` y los campos del módulo; en el restore, mapear `oldid` → `newid` y reinsertar. Las notas (`neurolearn_grades`) son datos de usuario: normalmente **no** se respaldan, pero sí deben limpiarse en el reset.
- **Criterio de aceptación:**

```bash
# 1) backup completo del curso sin excepciones
# 2) borrar la actividad con la papelera activa y verificar que desaparece
```

---

### 🔴 H-02 — La actividad no se puede borrar (papelera de reciclaje)

- **Severidad:** Crítica (consecuencia directa de H-01)
- **Síntoma:** al pulsar "Eliminar" en la actividad, Moodle lanza un error y no la borra.
- **Evidencia:**

```
course_delete_module()
 -> core_courseformat\local\cmactions::delete()
 -> tool_recyclebin_pre_course_module_delete()
 -> backup_controller
 -> Class "backup_neurolearn_activity_task" not found
```

- **Causa raíz:** la papelera intenta respaldar el módulo antes de borrarlo; el backup falla (H-01) y aborta el borrado.
- **Corrección:** la misma de H-01. Con `FEATURE_BACKUP_MOODLE2 => false` o con las clases implementadas, el borrado funciona.
- **Criterio de aceptación:** crear una actividad, borrarla con `coursebinenable=1` y comprobar que `mdl_course_modules` ya no la contiene.

---

### 🔴 H-03 — El Gradebook nunca recibe notas

- **Severidad:** Crítica
- **Componente:** `lib.php`, `db/services.php`, `amd/src/event_tracker.js`, `report.php`
- **Síntoma:** el profesor ve "0 estudiantes", "0% retención" y "0 intervenciones" aunque el alumno haya leído y respondido microquices. La calificación del curso queda vacía.
- **Evidencia:**

```
mdl_neurolearn_grades ................ 0 filas
mdl_grade_grades (itemmodule=neurolearn) ... 0 filas
grep "neurolearn_save_student_grade" -> solo lib.php:186 (definición)
db/services.php -> $functions = []; $services = [];
```

Además, el botón de fin de sesión afirma:

> "Tus métricas de concentración y respuestas fueron guardadas en Moodle."

…pero `finishSession()` solo envía el último lote a FastAPI; **no llama a Moodle**.

- **Causa raíz:** el plugin calcula/recibe métricas pero no existe un canal de vuelta API → Moodle. La función de persistencia existe pero nadie la invoca; no hay endpoint AJAX ni web service.
- **Corrección sugerida (dos opciones):**

  **Opción A — endpoint AJAX (más simple):**
  1. Crear `ajax.php` en la raíz del plugin:
     ```php
     require_once('../../config.php');
     require_sesskey();
     $cmid = required_param('cmid', PARAM_INT);
     // validar sesión, capability y que el usuario sea el dueño de la sesión
     // recibir attention_avg, quizzes_ans, quizzes_cor, final_grade
     neurolearn_save_student_grade($neurolearn->id, $USER->id, ...);
     echo json_encode(['ok' => true]);
     ```
  2. En `event_tracker.js`, al finalizar, hacer `fetch(M.cfg.wwwroot + '/mod/neurolearn/ajax.php', {method:'POST', body: new URLSearchParams({...})})` con `sesskey: M.cfg.sesskey`.
  3. Calcular `final_grade` (p. ej. `0.6 * quizzes + 0.4 * attention`) y pasarla.

  **Opción B — web service (más formal):**
  1. Crear `classes/external/save_grade.php` con `execute()` y `execute_parameters()`.
  2. Declararlo en `db/services.php`.
  3. Llamarlo desde el JS con token, o desde la API con un token de servicio.

- **Criterio de aceptación:**

```sql
SELECT COUNT(*) FROM mdl_neurolearn_grades;   -- > 0 tras una sesión
SELECT COUNT(*) FROM mdl_grade_grades gg
  JOIN mdl_grade_items gi ON gi.id=gg.itemid
 WHERE gi.itemmodule='neurolearn';              -- > 0
```

Y el dashboard debe mostrar el estudiante y su nota.

---

### 🔴 H-04 — Privacy API (GDPR) sin proveedor

- **Severidad:** Crítica (cumplimiento)
- **Evidencia:**

```php
class_exists('mod_neurolearn\privacy\provider');   // false
component_is_compliant('mod_neurolearn');          // false
```

- **Causa raíz:** falta `classes/privacy/provider.php`. El plugin guarda datos personales (`neurolearn_grades`: `userid`, atención, respuestas), por lo que **no** basta un `null_provider`.
- **Corrección:** implementar `mod_neurolearn\privacy\provider` con:
  - `get_metadata(collection $collection)` → declarar `neurolearn_grades` con `userid`.
  - `get_contexts_for_userid($userid)` → contextos de módulo con datos del usuario.
  - `export_user_data($contextlist)` → exportar filas de `neurolearn_grades`.
  - `delete_data_for_user($contextlist)` → borrar filas.
  - (opcional) `delete_data_for_all_users_in_context($context)`.
- **Criterio de aceptación:** `component_is_compliant('mod_neurolearn') === true` y la herramienta *Data privacy* muestra el plugin sin advertencias.

---

### 🟠 H-05 — Falta `index.php`

- **Severidad:** Alta
- **Síntoma:** `http://localhost:8090/mod/neurolearn/index.php?id=2` devuelve **404**.
- **Causa:** no existe `mod/neurolearn/index.php`.
- **Corrección:** añadir `index.php` estándar de módulo (listar instancias del curso, con `require_login`, `context_course`, tabla de actividades y enlaces a `view.php`). Ver plantilla de `mod/page/index.php`.
- **Criterio de aceptación:** la URL devuelve 200 y lista las actividades del curso.

---

### 🟠 H-06 — Los eventos no se disparan

- **Severidad:** Alta
- **Síntoma:** `mdl_logstore_standard_log` no registra ninguna visualización de la actividad; no hay trazabilidad nativa de Moodle.
- **Evidencia:**

```
mdl_logstore_standard_log (component=mod_neurolearn) = 0
observers de neurolearn en mdl_events_handlers   = 0
```

- **Causa raíz:**
  1. `view.php:26-29` crea el evento pero **nunca** llama `->trigger()`.
  2. No existe `db/events.php`, por lo que `classes/observer.php` jamás se registra.
- **Corrección:**
  ```php
  // view.php, después de require_capability(...)
  $event->trigger();
  ```
  Y si se quiere observer, crear `db/events.php`:
  ```php
  $observers = [[
      'eventname' => '\mod_neurolearn\event\course_module_viewed',
      'callback'  => '\mod_neurolearn\observer::course_module_viewed',
  ]];
  ```
  Si no se necesita observer, eliminar `classes/observer.php` para no dejar código muerto.
- **Criterio de aceptación:** tras una visita, `SELECT COUNT(*) FROM mdl_logstore_standard_log WHERE component='mod_neurolearn'` > 0.

---

### 🟠 H-07 — Reset de curso no soportado

- **Severidad:** Alta
- **Síntoma:** en *Reiniciar curso*, el módulo aparece como `unsupneurolearn` ("no soportado"); las notas locales no se limpian.
- **Causa:** falta `neurolearn_reset_userdata($data)`.
- **Corrección:** implementar en `lib.php`:
  ```php
  function neurolearn_reset_userdata($data) {
      global $DB;
      $status = [];
      $instances = $DB->get_records('neurolearn', ['course' => $data->courseid]);
      foreach ($instances as $inst) {
          $DB->delete_records('neurolearn_grades', ['neurolearn_id' => $inst->id]);
          // grade_item reset si corresponde
      }
      $status[] = ['component' => get_string('modulename', 'mod_neurolearn'),
                   'item' => 'Notas NeuroLearn reiniciadas', 'error' => false];
      return $status;
  }
  ```
- **Criterio de aceptación:** el módulo aparece en el formulario de reset y las filas desaparecen tras ejecutarlo.

---

### 🟠 H-08 — Se pierde el último lote de eventos

- **Severidad:** Alta
- **Evidencia (`amd/src/event_tracker.js`):**

```js
async function finishSession() {
    readingFinished = true;      // <-- primero
    clearInterval(timerId);
    await dispatchBatch();       // <-- retorna de inmediato por el guard
    ...
}
async function dispatchBatch() {
    if (isDispatching || !config || !config.isStudent || readingFinished) return;
    ...
}
```

- **Causa:** el guard de `dispatchBatch()` impide enviar el lote final.
- **Corrección:** invertir el orden o añadir un parámetro `force`:
  ```js
  async function finishSession() {
      clearInterval(timerId);
      await dispatchBatch(true);   // force = true, ignora readingFinished
      readingFinished = true;
      ...
  }
  async function dispatchBatch(force = false) {
      if (isDispatching || !config || !config.isStudent) return;
      if (readingFinished && !force) return;
      ...
  }
  ```
- **Criterio de aceptación:** al pulsar "Finalizar lectura", la API recibe el último lote (verificar en logs/DB de la API).

---

### 🟠 H-09 — El dashboard dibuja datos ficticios

- **Severidad:** Alta (integridad académica)
- **Evidencia (`amd/src/dashboard_widget.js:32-37`):**

```js
let points = data && data.length > 0 ? data : [
    { t: '0s', s: 85 }, { t: '15s', s: 80 }, { t: '30s', s: 72 },
    { t: '45s', s: 58 }, { t: '60s', s: 38 }, { t: '75s', s: 82 }, ...
];
```

Con `timeline = []` (sin datos reales) el panel igual muestra una curva de atención "creíble".
- **Causa:** fallback de demostración dentro del render.
- **Corrección:** eliminar la serie ficticia y mostrar un estado vacío:
  ```js
  if (!data || !data.length) {
      ctx.fillStyle = '#64748b';
      ctx.font = '14px sans-serif';
      ctx.fillText('Aún no hay datos de atención para esta actividad.', 40, 80);
      return;
  }
  ```
- **Criterio de aceptación:** con 0 sesiones, el canvas muestra "sin datos" (no una curva).

---

### 🟡 H-10 — `attention_threshold` y `min_reading_time` son inertes

- **Severidad:** Media
- **Evidencia:** `attentionThreshold` solo aparece en `view.php:68` y no se usa en `event_tracker.js`; `min_reading_time` solo en `mod_form.php`, `install.xml` y lang. El backend fija el umbral en `neuro_engine.py:47` (`attention_score >= 0.48`).
- **Corrección:** decidir una de dos:
  1. **Usarlos:** enviar `attention_threshold` en el payload de `events/batch` y aplicarlo en `evaluate_intervention_trigger()`; usar `min_reading_time` para validar la sesión o para el cálculo de la nota.
  2. **Eliminarlos** del formulario y de la BD para no prometer configuración inexistente.
- **Criterio de aceptación:** cambiar el umbral en el formulario altera el comportamiento del motor (o el campo ya no existe).

---

### 🟡 H-11 — Sin web services

- **Severidad:** Media
- **Evidencia:** `db/services.php` → `$functions = []; $services = [];`
- **Impacto:** no hay integración formal API ↔ Moodle (bloquea la opción B de H-03).
- **Corrección:** declarar al menos `mod_neurolearn_save_grade` y `mod_neurolearn_get_activity` si se opta por web services.

---

### 🟡 H-12 — XSS potencial en el modal

- **Severidad:** Media
- **Evidencia (`amd/src/active_recall_modal.js`):** `quiz.pregunta`, `opt` y `data.feedback` se insertan con `innerHTML`:

```js
optionsHtml += `<span ...>${opt}</span>`;
overlay.innerHTML = `... ${quiz.pregunta} ...`;
feedback.innerHTML = `... ${data.feedback} ...`;
```

- **Riesgo:** si el banco de preguntas o el feedback llegan a contener HTML/JS (por ejemplo, editados desde la BD o generados por un LLM), se ejecuta en el navegador del alumno.
- **Corrección:** escapar antes de insertar:
  ```js
  const esc = (s) => String(s).replace(/[&<>"']/g, c => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
  }[c]));
  ```
  o construir los nodos con `textContent`.
- **Criterio de aceptación:** una pregunta con `<img src=x onerror=alert(1)>` se muestra como texto.

---

### 🟢 H-13 — Detalles varios

| Ítem | Evidencia | Acción |
|---|---|---|
| `FEATURE_GRADE_OUTCOMES` declarado sin soporte | `lib.php:28-29` | quitarlo o implementar outcomes |
| Capacidad `mod/neurolearn:manage` nunca usada | `db/access.php:65-73` | usarla o eliminarla |
| No hay `styles.css` | todo el estilo es inline | mover estilos a `styles.css` |
| No hay tests PHPUnit | no existe `tests/` | añadir tests básicos de `lib.php` |
| Clave HMAC por defecto hardcodeada | `settings.php:41-46`, `api_client.php:52-55` | forzar cambio en producción y no versionar el secreto |

---

### ℹ️ H-14 — Nota (no es del plugin)

En Moodle 5.3.1 el string `corrupted_archive_structure` **no está definido** en el core, por lo que el error de un ZIP inválido se muestra como `[[corrupted_archive_structure]]`. Es un defecto del core, no del plugin; conviene mencionarlo en la documentación para no confundir al jurado.

---

## 6. Matriz de trazabilidad y plan de corrección

| ID | Hallazgo | Archivo(s) | Esfuerzo | Depende de |
|---|---|---|---|---|
| H-01 | Backup/restore | `lib.php`, `backup/moodle2/*` | M | — |
| H-02 | Borrado bloqueado | (H-01) | S | H-01 |
| H-03 | Gradebook | `ajax.php` o `classes/external/*`, `db/services.php`, `event_tracker.js` | L | — |
| H-04 | Privacy API | `classes/privacy/provider.php` | M | — |
| H-05 | `index.php` | `index.php` | S | — |
| H-06 | Eventos | `view.php`, `db/events.php` | S | — |
| H-07 | Reset | `lib.php` | S | — |
| H-08 | Último lote | `amd/src/event_tracker.js` + build | S | — |
| H-09 | Gráfico ficticio | `amd/src/dashboard_widget.js` + build | S | — |
| H-10 | Parámetros inertes | `view.php`, `event_tracker.js`, `neuro_engine.py` | M | — |
| H-11 | Web services | `db/services.php` | M | H-03 |
| H-12 | XSS | `amd/src/active_recall_modal.js` + build | S | — |
| H-13 | Varios | varios | S | — |

**Orden recomendado:**

1. **H-01/H-02** (parche de `FEATURE_BACKUP_MOODLE2=false` si hay poco tiempo).
2. **H-03** (es lo que el jurado va a probar: nota en el libro de calificaciones).
3. **H-04** (cumplimiento).
4. **H-05, H-06, H-07** (integración nativa con Moodle).
5. **H-08, H-09, H-12** (JS; recordar **recompilar** `amd/build` con `npx terser` y regenerar el ZIP).
6. **H-10, H-11, H-13** (mejoras).

> Cada cambio en `amd/src` exige regenerar el bundle en `amd/build`; si no, el navegador sigue usando el JS viejo.

---

## Anexo A — Caso del ZIP sin permisos (documentación del incidente)

**Hecho:** la subida del plugin por la pantalla *Instalar plugin desde ZIP* fallaba porque el ZIP tenía los archivos sin permiso de lectura.

**Evidencia:**

- 7 intentos guardados en `moodledata/temp/tool_installaddon/<hash>/plugin.zip`.
- Uno de ellos (196 entradas) tenía **todos** los modos en `000`.
- Reproducción:

```
detect_plugin_component() -> false
  Warning: file_get_contents(.../version.php): Failed to open stream: No such file or directory
unzip_plugin_file()       -> core_plugin/corrupted_archive_structure
```

**Causa raíz:** el ZIP se generó en Windows con `Compress-Archive` (o un script que usa `zipfile.writestr` sin `external_attr`). Esos métodos **no guardan permisos POSIX**; al descomprimir en Linux los archivos quedan en `000`.

Verificación de la causa:

```python
# Un ZIP creado con Compress-Archive produce:
# board/lib.php      modo=0o0
# board/version.php  modo=0o0
```

**Solución:**

- Generar el ZIP en WSL/Linux con `zip -r`, o con 7-Zip, o con el script `docs/generar_zip_plugin.py`.
- Verificar antes de subir:

```bash
zipinfo -l mod_neurolearn.zip | head
# debe mostrar -rw-r--r-- (nunca ----------)
```

**Estado:** RESUELTO para el ZIP actual de NeuroLearn (validador oficial: `VALIDO`, permisos `666`).

**Nota de despliegue (Bitnami):** el stack instala el plugin con `MOODLE_PLUGINS`. Bitnami solo reinstala cuando cambia la URL o el `sha256` declarado. Si se regenera el ZIP con el mismo nombre, hay que actualizar el `sha256` o añadir un parámetro a la URL (p. ej. `...zip?v=2026-12-01`); de lo contrario el contenedor sigue usando la versión anterior.

---

## Anexo B — Scripts reproducibles

Los scripts usados están pensados para ejecutarse dentro del contenedor:

```bash
docker cp <script>.php neurolearn-moodle_app-1:/tmp/<script>.php
docker exec -u daemon neurolearn-moodle_app-1 php /tmp/<script>.php
```

| Script | Qué comprueba |
|---|---|
| `validar_zip.php` | raíz, componente, extracción y validador oficial del ZIP |
| `auditar_plugin.php` | archivos estándar, features, privacy, ciclo de vida, capacidades, servicios |
| `probar_backup.php` | ejecución real de `backup_controller` |
| `auditar_privacidad.php` | conformidad GDPR, observers y conteo de notas/eventos |

El contenido de referencia de estos scripts está en las secciones P-02, P-06, P-08, P-09 y P-10.

---

## Anexo C — Checklist de verificación post-corrección

- [ ] El curso se respalda sin excepciones.
- [ ] La actividad se puede borrar con la papelera activa.
- [ ] Tras una sesión de estudiante, `mdl_neurolearn_grades` tiene filas.
- [ ] El libro de calificaciones muestra la nota del estudiante.
- [ ] El dashboard muestra el estudiante y la nota (no 0).
- [ ] Con 0 sesiones, el gráfico dice "sin datos" (no una curva).
- [ ] `component_is_compliant('mod_neurolearn') === true`.
- [ ] `GET /mod/neurolearn/index.php?id=2` devuelve 200.
- [ ] `mdl_logstore_standard_log` registra la visita.
- [ ] El reset de curso limpia las notas.
- [ ] El último lote de eventos llega a la API.
- [ ] Una pregunta con HTML se muestra como texto.
- [ ] El ZIP pasa el validador oficial y `zipinfo` muestra `-rw-r--r--`.

---

*Documento de auditoría técnica — NeuroLearn, PoliByte Innovation Challenge 2026.*
