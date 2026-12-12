# TestSprite AI Testing Report(MCP)

---

## 1️⃣ Document Metadata
- **Project Name:** sape-css-docentes-es (S.A.P.E CSS — Suite Docentes e IA en Vivo en Español: Profesor Jefe y Profesor de Asignatura)
- **Date:** 2026-11-30
- **Prepared by:** Equipo QA S.A.P.E CSS + TestSprite AI

---

## 2️⃣ Requirement Validation Summary

### Requirement: Portal Docente y Control de Acceso (RBAC)
- **Description:** Acceso docente al Portal (`/dashboard`) con tarjetas «Mi Jefatura» y «Mis Asignaturas», bloqueo HTTP 403 a rutas de Administrador y ocultamiento de ajustes exclusivos directivos en `/configuracion`.

#### Test TC001 Ingresar al Portal Docente y ver tarjetas Mi Jefatura y Mis Asignaturas
- **Test Code:** [TC001_Ingresar_al_Portal_Docente_y_ver_tarjetas_Mi_Jefatura_y_Mis_Asignaturas.py](./TC001_Ingresar_al_Portal_Docente_y_ver_tarjetas_Mi_Jefatura_y_Mis_Asignaturas.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/178fa168-a3aa-4d81-af53-4245cc5726fb
- **Status:** ✅ Passed
- **Analysis / Findings:** La cuenta docente (`qa.docente@sapecss.cl`) autentica en `/login` y despliega el Portal Docente en `/dashboard` con las tarjetas «Mi Jefatura» y «Mis Asignaturas».
---

#### Test TC002 Bloquear acceso docente a Panel Director e Importación Excel (403)
- **Test Code:** [TC002_Bloquear_acceso_docente_a_Panel_Director_e_Importacin_Excel_403.py](./TC002_Bloquear_acceso_docente_a_Panel_Director_e_Importacin_Excel_403.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/ec69b95f-ca9d-447a-989e-6f76130e126c
- **Status:** ✅ Passed
- **Analysis / Findings:** El middleware RBAC (Spatie) deniega con error HTTP 403 el acceso del docente tanto a `/panel-director` como a `/admin/importar`.
---

#### Test TC003 Ocultar ajustes exclusivos de Administrador en Configuración
- **Test Code:** [TC003_Ocultar_ajustes_exclusivos_de_Administrador_en_Configuracin.py](./TC003_Ocultar_ajustes_exclusivos_de_Administrador_en_Configuracin.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/fce215cb-6910-4c15-8fca-cb1691980cb3
- **Status:** ✅ Passed
- **Analysis / Findings:** La vista `/configuracion` muestra únicamente preferencias docentes y oculta el plan institucional, la gestión de temporadas y el historial de importaciones.
---

### Requirement: Panel Profesor Jefe — Resumen, Libro de Clases, Mapa Térmico (HUF-09) y Modales
- **Description:** Resumen del curso `1° Medio A (2026)`, búsqueda y ficha individual en Libro de Clases, Mapa Térmico de Rendimiento (`HUF-09 / INDG-23`) con filtro de período, modal de Correo Gmail y modal de Informe Pedagógico IA.

#### Test TC004 Ver resumen e indicadores del curso en Panel Profesor Jefe
- **Test Code:** [TC004_Ver_resumen_e_indicadores_del_curso_en_Panel_Profesor_Jefe.py](./TC004_Ver_resumen_e_indicadores_del_curso_en_Panel_Profesor_Jefe.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/23aa0c00-7894-489c-9a94-d24e82035062
- **Status:** ✅ Passed
- **Analysis / Findings:** `/panel-jefe` carga correctamente el resumen de `1° Medio A (2026)` con indicadores de rendimiento, gráficos y alertas según Decreto 67.
---

#### Test TC005 Buscar estudiante en Libro de Clases y abrir su ficha individual
- **Test Code:** [TC005_Buscar_estudiante_en_Libro_de_Clases_y_abrir_su_ficha_individual.py](./TC005_Buscar_estudiante_en_Libro_de_Clases_y_abrir_su_ficha_individual.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/ba73df4c-720f-4fdb-ba62-5c7c641c94d6
- **Status:** ✅ Passed
- **Analysis / Findings:** El buscador del Libro de Clases filtra la nómina del curso y al seleccionar una fila abre la ficha individual del estudiante con calificaciones e historial anual.
---

#### Test TC006 Abrir Mapa Térmico de Rendimiento (HUF-09) y cambiar período de notas
- **Test Code:** [TC006_Abrir_Mapa_Trmico_de_Rendimiento_HUF_09_y_cambiar_perodo_de_notas.py](./TC006_Abrir_Mapa_Trmico_de_Rendimiento_HUF_09_y_cambiar_perodo_de_notas.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/8949d11a-dbcf-4661-bc15-39cc7ea3dd29
- **Status:** ✅ Passed
- **Analysis / Findings:** El componente `MapaTermicoRendimiento` (`HUF-09 / INDG-23`) despliega las bandas de notas y asistencia y actualiza los datos al alternar el Período de notas (`Año completo`, `1.er semestre`, `2.º semestre`).
---

#### Test TC007 Abrir modal de Correo Gmail desde Panel Profesor Jefe
- **Test Code:** [TC007_Abrir_modal_de_Correo_Gmail_desde_Panel_Profesor_Jefe.py](./TC007_Abrir_modal_de_Correo_Gmail_desde_Panel_Profesor_Jefe.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/e8ad7e6c-54a6-4b42-86c9-7e1a7a459d7e
- **Status:** ✅ Passed
- **Analysis / Findings:** El modal de Correo Gmail abre desde `/panel-jefe` mostrando el directorio de destinatarios y el compositor editable de correo.
---

#### Test TC008 Abrir modal de Informe Pedagógico IA desde la ficha del estudiante
- **Test Code:** [TC008_Abrir_modal_de_Informe_Pedaggico_IA_desde_la_ficha_del_estudiante.py](./TC008_Abrir_modal_de_Informe_Pedaggico_IA_desde_la_ficha_del_estudiante.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/bc44531a-b8c5-49b4-a6f3-5fb3e33d2afd
- **Status:** ✅ Passed
- **Analysis / Findings:** El modal de Informe Pedagógico IA se despliega desde la ficha del estudiante en `/panel-jefe` con selector de destinatario y campo de observaciones.
---

### Requirement: Panel Profesor de Asignatura — Comparativa, Cursos, Correo Gmail y Chatbot IA
- **Description:** Ingreso a `/panel-asignatura`, gráfico comparativo entre cursos asignados (`1° Medio A` y `2° Medio A`), detalle individual de estudiante, modal de Correo Gmail y espacio de Chatbot Pedagógico.

#### Test TC009 Entrar a Panel Profesor de Asignatura desde el Portal Docente
- **Test Code:** [TC009_Entrar_a_Panel_Profesor_de_Asignatura_desde_el_Portal_Docente.py](./TC009_Entrar_a_Panel_Profesor_de_Asignatura_desde_el_Portal_Docente.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/75c36d88-ae5d-4c30-bb9a-59ce2fe1b5c9
- **Status:** ✅ Passed
- **Analysis / Findings:** Al seleccionar «Mis Asignaturas» desde `/dashboard` carga `/panel-asignatura` mostrando los cursos asignados al docente (`1° Medio A` y `2° Medio A`).
---

#### Test TC010 Ver gráfico comparativo de cursos y ficha de estudiante en Asignatura
- **Test Code:** [TC010_Ver_grfico_comparativo_de_cursos_y_ficha_de_estudiante_en_Asignatura.py](./TC010_Ver_grfico_comparativo_de_cursos_y_ficha_de_estudiante_en_Asignatura.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/879b4539-148f-4fa4-9da2-0acdf5341e12
- **Status:** ✅ Passed
- **Analysis / Findings:** La vista comparativa de cursos carga correctamente en `/panel-asignatura`, la pestaña del curso despliega la nómina y al seleccionar un estudiante se muestran sus notas e historial.
---

#### Test TC011 Abrir modal de Correo Gmail desde Panel Profesor de Asignatura
- **Test Code:** [TC011_Abrir_modal_de_Correo_Gmail_desde_Panel_Profesor_de_Asignatura.py](./TC011_Abrir_modal_de_Correo_Gmail_desde_Panel_Profesor_de_Asignatura.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/c192cb7d-f525-45ea-a64f-fff2f163fd45
- **Status:** ✅ Passed
- **Analysis / Findings:** El modal de Correo Gmail abre desde `/panel-asignatura` con el directorio docente cargado y listo para redactar.
---

#### Test TC012 Abrir el Asistente IA (Chatbot Pedagógico) en Panel Profesor de Asignatura
- **Test Code:** [TC012_Abrir_el_Asistente_IA_Chatbot_Pedaggico_en_Panel_Profesor_de_Asignatura.py](./TC012_Abrir_el_Asistente_IA_Chatbot_Pedaggico_en_Panel_Profesor_de_Asignatura.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/60bd1476-22fb-4b01-b574-1ee58bf08bf1
- **Status:** ✅ Passed
- **Analysis / Findings:** El espacio de Chatbot Pedagógico abre correctamente en `/panel-asignatura` con selector de curso, historial de sesiones y campo de consulta operativo.
---

### Requirement: Inteligencia Artificial en Vivo (Proveedor Groq Institucional)
- **Description:** Pruebas E2E reales de punta a punta contra el proveedor Groq institucional (`openai/gpt-oss-120b` en PostgreSQL): envío real de consulta pedagógica al Chatbot y generación real de Informe Pedagógico editable con anonimización/restauración de identidad.

#### Test TC013 Enviar consulta real al Chatbot Pedagógico IA y recibir respuesta en vivo
- **Test Code:** [TC013_Enviar_consulta_real_al_Chatbot_Pedaggico_IA_y_recibir_respuesta_en_vivo.py](./TC013_Enviar_consulta_real_al_Chatbot_Pedaggico_IA_y_recibir_respuesta_en_vivo.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/0ae9d94f-ecc9-4d79-beae-fa3a5a382d29
- **Status:** ✅ Passed
- **Analysis / Findings:** El docente escribió la consulta «¿Cuál es el promedio general del curso y cuántos estudiantes requieren apoyo?» en el Chatbot Pedagógico (`/panel-asignatura`), la envió al modelo real Groq (`openai/gpt-oss-120b`) y recibió en vivo la respuesta pedagógica con los datos reales del curso sin errores.
---

#### Test TC014 Generar un Informe Pedagógico IA real desde Panel Profesor Jefe
- **Test Code:** [TC014_Generar_un_Informe_Pedaggico_IA_real_desde_Panel_Profesor_Jefe.py](./TC014_Generar_un_Informe_Pedaggico_IA_real_desde_Panel_Profesor_Jefe.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/db33b2c7-22d9-439f-9232-83bae8d53e8b
- **Status:** ✅ Passed
- **Analysis / Findings:** Desde el Libro de Clases en `/panel-jefe` se abrió el modal de Informe IA para la estudiante `Javiera Trinidad Henríquez`, se ingresó una observación docente real, se ejecutó «Generar Informe Pedagógico» contra Groq en vivo y se desplegó «Borrador de Informe Pedagógico (Editable)» con texto completo y nombres restaurados sin etiquetas internas expuestas (`[ALUMNO_1]` / `[ESTUDIANTE]`).
---

## 3️⃣ Coverage & Matching Metrics

- **100.00%** of tests passed (14/14 en verde)

| Requirement | Total Tests | ✅ Passed | ❌ Failed |
|---|---|---|---|
| Portal Docente y Control de Acceso (RBAC) | 3 | 3 | 0 |
| Panel Profesor Jefe — Resumen, Libro de Clases, Mapa Térmico (HUF-09) y Modales | 5 | 5 | 0 |
| Panel Profesor de Asignatura — Comparativa, Cursos, Correo Gmail y Chatbot IA | 4 | 4 | 0 |
| Inteligencia Artificial en Vivo (Proveedor Groq Institucional) | 2 | 2 | 0 |
| **Total Suite Docentes + IA en Vivo (Español)** | **14** | **14** | **0** |

---

## 4️⃣ Key Gaps / Risks
- **Cobertura completa de los 3 roles + IA real en vivo (26/26 en verde):** En el proyecto unificado de TestSprite (`5cdad580-de13-53e6-99a4-14c0b6e1a134`) quedaron aprobados los **12/12 casos de Director**, **12/12 casos de Profesor Jefe y Profesor de Asignatura** y **2/2 pruebas de Inteligencia Artificial en vivo contra Groq** (Chatbot Pedagógico e Informe Pedagógico IA).
- **Verificación de privacidad en vivo:** El informe generado en `TC014` restauró correctamente los datos del estudiante sin exponer tokens internos (`[ALUMNO_1]`, `[ESTUDIANTE]`), confirmando en producción local la corrección `REV-009` / `REV-010`.
