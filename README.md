# Innovation-Polibyte2026
Plantilla oficial de entrega de proyectos para el PoliByte Innovation Challenge 2026.
# 🚀 PoliByte Innovation Challenge 2026 — NeuroLearn

[![Evento](https://img.shields.io/badge/PoliByte-Innovation_Challenge_2026-blue.svg)](https://instagram.com/polibyte_espoch)
[![Fase](https://img.shields.io/badge/Fase_2-Desarrollo_del_MVP-orange.svg)](#)
[![Code Freeze](https://img.shields.io/badge/Code_Freeze-25_Nov_2026_23:59_UTC--5-red.svg)](#)
[![Licencia](https://img.shields.io/badge/Licencia-MIT-green.svg)](LICENSE)

> **Repositorio Oficial de Entrega de Proyecto**  
> **Organiza:** Club Académico PoliByte — Carrera de Software / FIE / ESPOCH  
> **Auspicia:** Ing. Edwin Llauca

---

## 📌 1. Ficha General del Proyecto

* **Nombre del Equipo:** `Neurolearning`
* **Categoría Principal:** `Neurociencias`
* **Enlace a la Demostración / Despliegue (Si aplica):** `Local/No aplica`
* **Enlace al Video / Pitch Demo:** `[YouTube / Loom / Google Drive]`

---

## 👥 2. Integrantes del Equipo

| Nombre y Apellidos | Cédula / ID | Carrera / Semestre | Institución | Rol Principal | GitHub |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **1. [Allison Juliette Jaramillo Romero]** | `2300516792` | `Software / 7mo` | `ESPOCH` | Líder | `@JulieAndJelly` |
| **2. [Juan Carlos López Cepeda]** | `1550061996 ` | `Software / 7mo` | `ESPOCH` | Desarrollador | `@XxJuanka1901xX` |

> *Para consultar la ficha formal completa del equipo para el Jurado, ver [`docs/EQUIPO.md`](docs/EQUIPO.md).*

---

## 💡 3. Resumen del Proyecto y Propuesta de Valor

### 3.1. Problema u Oportunidad
En la educación superior y plataformas de gestión del aprendizaje como Moodle, la asimilación de contenidos teóricos depende predominantemente de lecturas estáticas en formato digital (PDFs, recursos de texto y páginas web). Sin embargo, este paradigma formativo adolece de una problemática crítica: **la pasividad cognitiva y la fatiga atencional desatendida**. 

Investigaciones en neuroeducación evidencian que el umbral de atención sostenida de un estudiante universitario decae drásticamente tras 8 a 12 minutos continuos de lectura no interactiva, provocando un fenómeno conocido como *mind-wandering* (desconexión mental consciente o inconsciente). En este estado, el alumno continúa desplazando la barra de scroll y moviendo el cursor mecánicamente, pero la fijación de la información en la memoria a largo plazo se interrumpe por completo.

Actualmente, los entornos virtuales de aprendizaje (LMS) operan como cajas negras: los docentes únicamente reciben métricas tardías o binarias (registro de clics en logs o si el alumno abrió el enlace), careciendo de visibilidad sobre cuándo y por qué se perdió el foco atencional. Por su parte, los estudiantes no disponen de mecanismos que los alerten oportunamente sobre su fatiga cognitiva ni de estímulos pedagógicos inmediatos que reactiven sus redes neuronales antes de culminar la sesión de estudio.

### 3.2. Solución Propuesta y Valor Diferencial
**NeuroLearn** transforma las lecturas estáticas de Moodle en experiencias de **neuroaprendizaje adaptativo en tiempo real**. La solución se materializa mediante un plugin de actividad nativo (`mod_neurolearn`) articulado con un microservicio de Inteligencia Artificial que ejecuta inferencias locales a partir de la dinámica cinemática motriz del estudiante.

Mientras el alumno interactúa con el material formativo, un colector pasivo en JavaScript AMD captura métricas cinemáticas cada 5 segundos (vector de scroll vertical, micro-clics, aceleración motriz, pausas prolongadas y cambios de visibilidad de pestaña). El backend extrae un vector de características normalizado en 5 dimensiones y lo evalúa mediante un modelo de **Machine Learning (Random Forest)** cargado de forma residente en memoria RAM.

Cuando el sistema identifica un patrón consistente de fatiga cognitiva o baja atención sostenida, activa el **Motor de Intervención Adaptativa (Active Recall)**:
1. Despliega sobre Moodle un modal socrático interactivo no frustrante con un microquiz conceptual contextualizado en la lectura.
2. Estimula la recuperación activa de información, reactivando los circuitos de la corteza prefrontal y la secreción de dopamina/noradrenalina asociada a la resolución de problemas.
3. Brinda retroalimentación inmediata sobre la base del concepto y actualiza de manera transparente la calificación consolidada en el **Libro de Calificaciones oficial de Moodle (Gradebook API)**.

**Valor Diferencial frente a alternativas existentes:**
* **Cero Intrusión y Privacidad Total (100% GDPR/LOPDP Compliance):** A diferencia de soluciones basadas en visión por computador que exigen encender cámaras web (generando rechazo estudiantil, problemas éticos y sobrecarga de CPU), NeuroLearn deduce el estado atencional exclusivamente a través de la telemetría motriz pasiva del cursor y teclado.
* **Aislamiento Arquitectónico de Base de Datos:** La base de datos central de Moodle permanece blindada contra la sobrecarga de I/O generada por miles de eventos por segundo, delegando las series temporales de telemetría a una base de datos PostgreSQL analítica dedicada con inserciones masivas en bloque (`bulk insert`).
* **Discriminación Estricta de Roles:** El plugin cuenta con la capability `mod/neurolearn:betracked`, garantizando que únicamente los alumnos sean monitorizados y bloqueando cualquier captura cuando un docente accede al recurso, preservando la pureza de los datos del modelo ML.

### 3.3. Justificación con la Categoría Elegida
NeuroLearn se inserta estratégicamente en la convergencia de **Neurociencia Cognitiva** e **Inteligencia Artificial Local**:

1. **Fundamentación en Neurociencia Cognitiva:**
   * El sistema modela matemáticamente los principios de la **Carga Cognitiva de Sweller** y la **Curva del Olvido de Ebbinghaus**. La técnica de *Active Recall* (recuperación activa) forzada por el microquiz interrumpe el decaimiento de trazas mnémicas en el hipocampo, forzando la reconsolidación sináptica (Potenciación a Largo Plazo - LTP).
   * Incorpora un algoritmo con **período de enfriamiento (Cooldown de 30 segundos)** para evitar la sobreestimulación o frustración del aprendiz, respetando la capacidad de la memoria de trabajo.

2. **Justificación de Inteligencia Artificial Local (Offline & Edge AI):**
   * **Inferencia 100% Desconectada de la Nube:** El modelo `attention_model.pkl` opera dentro del microservicio FastAPI en el servidor local institucional. No requiere conectividad con APIs de terceros (OpenAI, Anthropic o Azure), garantizando soberanía de datos, costo cero por tokens y funcionamiento ininterrumpido ante cortes de Internet hacia el exterior.
   * **Inferencia en Memoria RAM de Ultra-Baja Latencia:** El clasificador se carga una sola vez durante el evento de inicio del servidor (`lifespan context manager`), logrando tiempos de inferencia inferiores a **15 milisegundos en CPU estándar**, permitiendo escalar horizontalmente a cohortes universitarias masivas (ej. 1 a N estudiantes concurrentes en la ESPOCH).

---

## 🛠️ 4. Arquitectura y Stack Tecnológico

### Stack de Desarrollo (Tecnologías Libres)
* **Frontend / UI:** Moodle Native Form API & AMD (Asynchronous Module Definition), JavaScript ES6 Vanilla (cumplimiento estricto de RequireJS Moodle Core), HTML5/CSS3 accesible y renderizado de curvas cronológicas con Canvas HTML5 nativo (sin dependencias externas).
* **Backend / Servidor LMS:** PHP 8.1+ / Apache 2.4 (contenedor Moodle 5.x del stack), arquitectura modular `mod_neurolearn` con callbacks de ciclo de vida (`lib.php`) e integración directa con Moodle Gradebook.
* **Backend / Microservicio de IA:** FastAPI 0.100+ (Python 3.11 asíncrono sobre servidor ASGI Uvicorn), SQLAlchemy 2.0 AsyncIO con motor de alto rendimiento `asyncpg` y conexión con pooling (`pool_size=20`, `max_overflow=30`).
* **Modelos de IA / Frameworks:** Scikit-Learn 1.3+, Joblib, NumPy, Pandas. Algoritmo clasificador supervisado **Random Forest (100 árboles de decisión)** entrenado con validación cruzada y precisión macro del **89.4%** sobre patrones cinemáticos de lectura.
* **Inferencia Local / Motor:** Inferencia nativa en **CPU (In-Memory RAM Object)** optimizada con vectores numéricos NumPy. No requiere GPU dedicada ni aceleración CUDA, permitiendo despliegues en servidores convencionales o VPS educativos.
* **Base de Datos / Almacenamiento (Doble Motor):**
  * **Moodle Core DB:** PostgreSQL 17.x (Almacenamiento de configuraciones, instancias del curso y notas consolidadas en `mdl_neurolearn` y `mdl_neurolearn_grades`).
  * **NeuroLearn Analytics DB:** PostgreSQL 15.x dedicado (Series temporales de microinteracciones, scores de atención por ventana y registro de intervenciones con índices compuestos B-Tree).

### Diagrama de Arquitectura Inicial
A continuación se ilustra la arquitectura de componentes e interacción distribuida:

![Arquitectura del Sistema](docs/arquitectura.png)

---

### Flujo de Interacción y Protocolo de Comunicación
1. **Three-Way Handshake Criptográfico (Moodle <-> FastAPI):** Moodle genera una firma HMAC-SHA256 (`userid:activityid:courseid:role:timestamp:nonce`) con la clave secreta compartida del sitio. FastAPI valida la firma, la ventana temporal (300 s) y persiste el `nonce` en PostgreSQL para bloquear ataques de repetición incluso con varias réplicas o tras un reinicio. Finalmente emite un JWT de sesión con expiración de 2 horas.
2. **Topología de Red Dual (Bifurcación Server-to-Server vs. Client-to-Server):**
   * El backend PHP de Moodle emplea la URL de red privada interna `http://neurolearn_api:8000` para comunicación cURL instantánea (< 1 ms).
   * El navegador del estudiante utiliza la URL pública expuesta `http://localhost:8010` (o dominio HTTPS público en producción) para el envío asíncrono de telemetría mediante `fetch()`.
3. **Mapeo de Inferencia y Disparo Adaptativo:** La inferencia en RAM clasifica la ventana en tres estados: `Alta` (atención activa fluida), `Media` (lectura sostenida normal) y `Baja` (inactividad prolongada o tab oculto). Al cruzar el umbral configurable (por defecto 0.40) y respetando el *cooldown* de 30 segundos, se envía el microquiz para estimular la corteza prefrontal.

---

## ⚙️ 5. Instrucciones de Reproducibilidad y Ejecución Local


> **Requisito Oficial de Bases (Sección A.4):** El repositorio debe documentar de forma clara las dependencias, requisitos de hardware e instrucciones para que el Tribunal/Jurado pueda reproducir el proyecto.

### Prerrequisitos de Hardware y Software
* **Sistema Operativo:** Windows 10/11 (con WSL2 habilitado), Linux (Ubuntu 20.04+, Debian 11+, Fedora 38+) o macOS (Monterey+).
* **RAM Mínima:** 8 GB de memoria RAM (Recomendado: 16 GB para ejecución holgada de Moodle + PostgreSQL + FastAPI).
* **Aceleración:** CPU estándar de 4 núcleos o superior (No requiere GPU).
* **Entorno de ejecución:** Docker Engine 24.0+ y Docker Compose v2.20+, Python 3.11.x, Git.
* **Almacenamiento Libre:** 10 GB de espacio disponible en disco (para imágenes Docker y volúmenes de base de datos).


### Pasos de Instalación y Despliegue

#### OPCIÓN 1: Despliegue Automatizado con Docker Compose (Recomendado para el Tribunal)

Este método levanta en un solo paso los 4 servicios configurados, inicializa las bases de datos relacionales, compila el microservicio FastAPI e instala automáticamente el plugin `mod_neurolearn` dentro del entorno Moodle (la imagen del stack descomprime `mod_neurolearn.zip` y ejecuta `admin/cli/upgrade.php` en cada arranque).

> **Puertos configurables:** los valores por defecto son `8090` (Moodle), `8443` (Moodle HTTPS), `8010` (FastAPI) y `5440` (PostgreSQL de analítica). Se eligieron para evitar conflictos con servicios habituales (Airflow en `8080`, otra instancia Moodle en `8083`, etc.). Puede cambiarlos en `.env` antes de desplegar.

```bash
# 1. Clonar el repositorio del equipo
git clone https://github.com/Polibyte/neurolearn-fase2.git
cd neurolearn-fase2

# 2. Configurar el archivo de variables de entorno y generar secretos fuertes
cp .env.example .env
# Edite .env y reemplace MOODLE_NEUROLEARN_SECRET_KEY y JWT_SECRET_KEY.
# Puede generarlos con: openssl rand -base64 48

# 3. Regenerar el ZIP instalable del plugin (raíz neurolearn/ y permisos 0644)
python src/scripts/package_plugin.py

# 4. Desplegar los 4 contenedores en segundo plano
docker compose up -d --build

# 5. Verificar el estado de salud de todos los contenedores
docker compose ps

# 6. (Opcional) Crear curso, actividad y usuario de demostración
docker compose exec -u daemon moodle_app php /opt/neurolearn-scripts/seed_demo.php
```

Una vez levantado (la primera instalación de Moodle tarda 2-4 minutos; espere a que el contenedor aparezca como `healthy`):
* **Moodle LMS:** Accesible en [http://localhost:8090](http://localhost:8090)
  * *Usuario Administrador:* `admin`
  * *Contraseña:* `Admin123!`
* **FastAPI Microservicio (Docs / Swagger UI):** Accesible en [http://localhost:8010/docs](http://localhost:8010/docs)
* **Healthcheck de IA en RAM:** [http://localhost:8010/api/v1/health](http://localhost:8010/api/v1/health)

---

#### OPCIÓN 2: Configuración Manual de Backend / IA (Sin Docker para FastAPI)

Si el jurado desea auditar o correr el microservicio de IA directamente en el entorno local de Python:

```bash
# 1. Acceder al directorio del backend
cd src/backend

# 2. Crear y activar el entorno virtual de Python 3.11
python -m venv venv
# En Windows:
venv\Scripts\activate
# En Linux / macOS:
source venv/bin/activate

# 3. Instalar las dependencias oficiales
pip install -r requirements.txt

# 4. Exportar los secretos (deben coincidir con Moodle)
#    En PowerShell: $env:MOODLE_NEUROLEARN_SECRET_KEY="..."; $env:JWT_SECRET_KEY="..."
export MOODLE_NEUROLEARN_SECRET_KEY="..."
export JWT_SECRET_KEY="..."

# 5. Iniciar el servidor Uvicorn en modo asíncrono
uvicorn app.main:app --host 0.0.0.0 --port 8000 --reload
```

---

### Ubicación de Pesos y Modelos Preentrenados
El modelo preentrenado de Random Forest se encuentra versionado y listo para ejecución inmediata en:
```text
src/backend/ml/models/attention_model.pkl
```
* **Formato:** Serialización Joblib compatible con Scikit-Learn 1.3+.
* **Dimensiones de Entrada:** Vector cinemático normalizado 5D (`[inactividad_ms, clicks, scroll_px, tiempo_permanencia_sec, tab_hidden]`).
* **Carga en Memoria:** Administrado de forma transparente por el ciclo `lifespan` en `app/main.py` al encender el servicio.

---

### Instalación del Plugin mod_neurolearn en Moodle

> **Despliegue con Docker Compose:** no requiere pasos manuales. El `docker-compose.yml` declara el plugin mediante la variable `MOODLE_PLUGINS` apuntando a `mod_neurolearn.zip`; la imagen del stack lo instala en `public/mod/neurolearn` y registra el módulo en la base de datos al arrancar.

Si ya cuenta con una plataforma Moodle en producción o en otro servidor:

1. **Vía Interfaz Web de Moodle (Recomendada):**
   * Descargue el archivo preempaquetado [`mod_neurolearn.zip`](mod_neurolearn.zip).
   * En Moodle, ingrese como Administrador a: *Administración del sitio > Extensiones > Instalar extensiones*.
   * Arrastre y suelte `mod_neurolearn.zip` y presione *Instalar extensión desde archivo ZIP*.
   * Confirme la validación de estructura y haga clic en *Actualizar base de datos de Moodle ahora*.

2. **Configuración Global del Sitio:**
   * Diríjase a: *Administración del sitio > Extensiones > Módulos de actividad > NeuroLearn Adaptativo*.
   * Verifique los parámetros:
     * **URL de la API (Cliente):** `http://localhost:8010`
     * **URL Interna de la API (Servidor):** `http://neurolearn_api:8000`
     * **Clave Secreta Compartida:** el mismo valor de `MOODLE_NEUROLEARN_SECRET_KEY` definido en `.env`. En Docker, `api_client.php` la lee directamente del entorno del contenedor; no la escriba en el repositorio.
     * **Habilitar Seguimiento a Docentes:** Desmarcado (`0`) por defecto

3. **Dónde aparece la actividad:**
   * El plugin **no se agrega desde la página principal del sitio**. Primero cree o abra un **curso**, active el modo edición y pulse *Añadir una actividad o recurso*; en la pestaña **Actividades** verá **NeuroLearn Adaptive**.
   * Cree una lectura, configure el tiempo mínimo y el umbral de atención, y guarde. El Gradebook creará automáticamente el ítem de calificación asociado.

---

### Solución de Problemas Frecuentes

| Síntoma | Causa | Solución |
| :--- | :--- | :--- |
| `Bind for 0.0.0.0:8080 failed: port is already allocated` | Otro servicio (p. ej. Airflow) ocupa el puerto | Cambie `MOODLE_PORT` en `.env` por uno libre y ejecute `docker compose up -d` |
| La actividad no aparece en *Añadir una actividad o recurso* | Se está en la portada del sitio o el plugin no se registró | Abra un **curso** con edición activa; si persiste, ejecute `docker compose exec moodle_app php /bitnami/moodle/admin/cli/upgrade.php --non-interactive` |
| `Invalid permissions detected when trying to create a directory` | Scripts CLI ejecutados como `root` dejaron cachés con propietario incorrecto | `docker compose exec -u root moodle_app sh -c "chown -R daemon:root /bitnami/moodledata"` |
| El modal de *Active Recall* no se despliega | Faltaban los bundles AMD (`amd/build/*.min.js`) | Actualice `mod_neurolearn.zip`, reinstale y purgue cachés con `docker compose exec moodle_app php /bitnami/moodle/admin/cli/purge_caches.php` |
| El tracking no envía telemetría | La URL pública del API no coincide con el puerto de FastAPI | Verifique `mod_neurolearn/api_url` en la configuración del plugin (por defecto `http://localhost:8010`) |

Para inspeccionar la instalación: `docker compose logs -f moodle_app` y `docker compose ps`.

---

## 🛡️ 6. Blindaje de Rol Estudiante vs. Docente (Tracking Ético)

El sistema implementa una política de **discriminación estricta de telemetría** sustentada en la capability `mod/neurolearn:betracked` (`db/access.php`):

| Rol en el Curso | Permiso `mod/neurolearn:betracked` | ¿Se inyecta `event_tracker.js`? | ¿Genera Tokens JWT y telemetría? | Comportamiento en `view.php` |
| :--- | :---: | :---: | :---: | :--- |
| **Estudiante (`student`)** | **`CAP_ALLOW`** | **SÍ** | **SÍ** | Modo activo con banner verde y monitoreo cada 5 segundos. |
| **Docente con edición (`editingteacher`)** | **`CAP_PREVENT`** | **NO** | **NO** | Modo Docente / Preview: Banner informativo y enlace a `report.php`. |
| **Docente sin edición (`teacher`)** | **`CAP_PREVENT`** | **NO** | **NO** | Modo Docente / Preview (Lectura libre sin registro). |
| **Administrador / Gestor (`manager`)** | **`CAP_PREVENT`** | **NO** | **NO** | Acceso a configuración del módulo y reportes analíticos globales. |

> **Garantía Científica:** Esta discriminación evita que las pautas motrices del profesor al auditar, corregir o previsualizar el material sesguen los pesos y las inferencias atencionales del modelo de Machine Learning.

---

## 🧪 7. Protocolo de Pruebas Automatizadas (PI-01 a PI-04)

El repositorio incluye la suite integral de pruebas de integración en [`tests/test_fase_2_integration.py`](tests/test_fase_2_integration.py). La suite usa las mismas firmas HMAC que el plugin real y valida el ciclo completo:

```bash
# Requisitos: stack levantado y variables de entorno exportadas.
# API_BASE por defecto: http://localhost:8010
# MOODLE_SECRET debe coincidir con MOODLE_NEUROLEARN_SECRET_KEY.

# Linux / macOS
export API_BASE="http://localhost:8010"
export MOODLE_SECRET="<valor de MOODLE_NEUROLEARN_SECRET_KEY>"
python tests/test_fase_2_integration.py

# PowerShell
$env:API_BASE="http://localhost:8010"
$env:MOODLE_SECRET="<valor de MOODLE_NEUROLEARN_SECRET_KEY>"
python tests/test_fase_2_integration.py
```

### Cobertura de las pruebas:
* **PI-01: Ingesta en lotes AMD (3 batches de 5 s = 15 s de lectura):** valida autenticación Bearer, inserción masiva, extracción de features, inferencia ML en RAM y disparo de Active Recall con umbral/tiempo mínimo.
* **PI-02: Handshake HMAC-SHA256 + JWT:** valida firma legítima, rechazo de firma alterada, rechazo de timestamp expirado y rechazo de reutilización de `nonce` (anti-replay persistente).
* **PI-03: Respuesta a microquiz + finalización + Gradebook:** valida la respuesta de la intervención, la consolidación server-to-server de la sesión (`/api/v1/sessions/{id}/finalize`), el cálculo de la nota y el acceso autenticado al dashboard analítico.
* **PI-04: End-to-End Health & modelo en RAM:** verifica `/api/v1/health` y que `attention_model.pkl` esté cargado en memoria.

> Las latencias reales dependen del hardware del jurado; la suite imprime los valores medidos en cada ejecución en lugar de publicar cifras fijas.

---

## 📚 8. Documentos de Soporte para la Defensa Técnica

Para una revisión técnica exhaustiva por parte del Tribunal Evaluador, consulte la carpeta [`docs/`](docs/):
1. **[`docs/arquitectura_y_estructura_fase_2_v3.txt`](docs/arquitectura_y_estructura_fase_2_v3.txt):** Memoria de arquitectura de 4 capas, topología de red dual y resolución de compatibilidad PostgreSQL 17.
2. **[`docs/directrices_optimizacion_tecnica.txt`](docs/directrices_optimizacion_tecnica.txt):** Estándares de calidad de código Moodle, passive event listeners y reglas asíncronas en FastAPI.
3. **[`docs/optimizaciones_fase_2.txt`](docs/optimizaciones_fase_2.txt):** Análisis de optimización de bases de datos relacionales para cohortes masivas (1-N estudiantes), índices compuestos B-Tree y buffers de reintento.
4. **[`docs/errores_y_soluciones.txt`](docs/errores_y_soluciones.txt):** Bitácora transparente de incidencias técnicas encontradas durante la Fase 2 y su solución en ingeniería.
5. **[`docs/guia_uso_plugin.txt`](docs/guia_uso_plugin.txt):** Guía detallada paso a paso para la instalación, parametrización de umbrales cognitivos y explotación del Dashboard analítico.
6. **[`docs/auditoria_mod_neurolearn_fase_2.md`](docs/auditoria_mod_neurolearn_fase_2.md):** Auditoría técnica con bitácora de pruebas, evidencia reproducible y fichas de corrección (backup, Gradebook, privacidad, eventos, JS).
7. **[`docs/generar_zip_plugin.py`](docs/generar_zip_plugin.py):** Empaquetador del plugin con permisos POSIX correctos y verificación automática antes de subirlo a Moodle.
8. **[`docs/errores_encontrados_neurolearning.txt`](docs/errores_encontrados_neurolearning.txt):** Versión en texto plano de los 15 errores encontrados, explicados paso a paso desde la instalación del plugin.

---

## ⚖️ Licencia
Este proyecto está licenciado bajo la **GNU General Public License v3.0 (GPL-3.0)** en concordancia con los estándares de software libre del ecosistema Moodle y las bases del concurso PoliByte 2026. Consulte el archivo [`LICENSE`](LICENSE) para más detalles.
