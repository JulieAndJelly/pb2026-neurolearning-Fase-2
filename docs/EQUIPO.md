Este documento consolida la información oficial requerida por la **Comisión Académica y Enlace con el Jurado** del **PoliByte Innovation Challenge 2026**.

---

## 📌 1. Identificación del Equipo y Categoría

* **Nombre del Equipo:** `Neurolearning`
* **Código de Registro Oficial:** `PB2026-EQ-NEUROLEARNING`
* **Categoría Declarada:** `Neurociencias` (Principal)
* **Institución de Origen:** `Escuela Superior Politécnica de Chimborazo (ESPOCH)`

---

## 👥 2. Matriz de Integrantes y Ficha de Roles

| Datos del Integrante | Rol Técnico | Responsabilidad en el MVP | Contacto / Redes |
| :--- | :--- | :--- | :--- |
| **Nombre:** Allison Juliette Jaramillo Romero<br>**Cédula:** `2300516792`<br>**Carrera:** `Software (7mo PAO)` | **Líder de Equipo** | Coordinación general, arquitectura de la solución, pipeline de inferencia ML local en RAM, integración con Moodle y base de datos analítica. | **Correo:** `allison.jaramillo@espoch.edu.ec`<br>**GitHub:** `@JulieAndJelly` |
| **Nombre:** Juan Carlos López Cepeda<br>**Cédula:** `1550061996`<br>**Carrera:** `Software (7mo PAO)` | **Desarrollador** | Módulos AMD de cliente en JavaScript (`event_tracker.js`), modales interactivos de Active Recall y visualización gráfica del Dashboard analítico. | **Correo:** `juanc.lopez@espoch.edu.ec`<br>**GitHub:** `@XxJuanka1901xX` |

---

## 📊 3. Especificaciones Técnicas del Entorno y Datos

### 3.1. Procedencia de Datos y Datasets
* **Tipo de Datos:** Sintéticos / Simulados empíricamente basados en literatura neurocientífica de atención y lectura digital (velocidad motriz, tasa de scroll, debouncing de 5 segundos).
* **Licencia de Datos:** CC-BY 4.0 / Open Data.
* **Privacidad & GDPR:** Cero captura de video, webcam o audio. Únicamente se procesan vectores cinemáticos normalizados del puntero y desplazamiento.

### 3.2. Modelos de Inteligencia Artificial Incorporados
* **Modelo Base / Algoritmo:** `RandomForestClassifier` (100 estimadores) entrenado con Scikit-Learn 1.3+.
* **Versión y Configuración:** Serialización `attention_model.pkl` vía Joblib optimizada para evaluación en RAM.
* **Entorno de Inferencia:** CPU Local (Inferencia en RAM mediante FastAPI Lifespan Manager, latencia < 15ms). Declaración de **100% de inferencia offline** sin dependencia de APIs externas en la nube.

---

## 📜 4. Declaración de Originalidad y Ética

Al firmar/enviar este repositorio en el cierre de código del concurso, el equipo declara que:

1. El código presentado fue desarrollado a partir del lanzamiento oficial de la convocatoria (**15 de octubre de 2026**).
2. No se han reutilizado proyectos de asignaturas cursadas previamente ni avances de trabajos de titulación.
3. Todos los miembros comprenden en su totalidad la arquitectura del software y responderán de forma individual por la autoría y funcionamiento de cada módulo durante la defensa ante el Jurado Calificador.

---
*Ficha de Registro y Control Académico — PoliByte Innovation Challenge 2026.*
