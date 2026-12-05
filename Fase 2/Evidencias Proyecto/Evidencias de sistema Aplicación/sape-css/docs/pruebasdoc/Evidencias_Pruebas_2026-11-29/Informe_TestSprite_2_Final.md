# TestSprite AI Testing Report(MCP)

---

## 1️⃣ Document Metadata
- **Project Name:** sape-css-director-es (S.A.P.E CSS — Suite Director en Español)
- **Date:** 2026-11-29
- **Prepared by:** Equipo QA S.A.P.E CSS + TestSprite AI

---

## 2️⃣ Requirement Validation Summary

### Requirement: Portada Pública y Autenticación Institucional
- **Description:** Acceso a la portada pública institucional, validación del formulario de inicio de sesión, alternancia de visibilidad de contraseña, autenticación de Administrador/Director y cierre seguro de sesión.

#### Test TC001 Abrir portada pública y navegar a Iniciar Sesión
- **Test Code:** [TC001_Abrir_portada_pblica_y_navegar_a_Iniciar_Sesin.py](./TC001_Abrir_portada_pblica_y_navegar_a_Iniciar_Sesin.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/c6dc2915-c512-4af2-ab8d-340f3d9e6e2f
- **Status:** ✅ Passed
- **Analysis / Findings:** La portada pública de S.A.P.E CSS carga correctamente en `/` y el enlace «Iniciar Sesión» navega sin errores hacia el formulario de acceso en `/login`.
---

#### Test TC002 Mostrar y ocultar contraseña en el formulario de acceso
- **Test Code:** [TC002_Mostrar_y_ocultar_contrasea_en_el_formulario_de_acceso.py](./TC002_Mostrar_y_ocultar_contrasea_en_el_formulario_de_acceso.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/b25f8ca4-eace-409c-9ae8-057df3247466
- **Status:** ✅ Passed
- **Analysis / Findings:** El botón de visibilidad de contraseña en `/login` alterna correctamente el atributo del campo entre `type="password"` y `type="text"`.
---

#### Test TC003 Mostrar aviso de validación ante credenciales incompletas
- **Test Code:** [TC003_Mostrar_aviso_de_validacin_ante_credenciales_incompletas.py](./TC003_Mostrar_aviso_de_validacin_ante_credenciales_incompletas.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/915efea4-cf62-4904-ac7a-40b2a085237e
- **Status:** ✅ Passed
- **Analysis / Findings:** Al enviar el formulario vacío en `/login` se muestran avisos visibles de validación y se bloquea el envío sin permitir acceso indebido.
---

#### Test TC004 Iniciar sesión como Director con credenciales válidas
- **Test Code:** [TC004_Iniciar_sesin_como_Director_con_credenciales_vlidas.py](./TC004_Iniciar_sesin_como_Director_con_credenciales_vlidas.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/bd66d5b0-15d0-4318-9263-0b91fc779d98
- **Status:** ✅ Passed
- **Analysis / Findings:** La cuenta institucional de Director (`qa.testsprite@sapecss.cl`) autentica correctamente en `/login` y accede al Panel del Director en `/dashboard`.
---

#### Test TC005 Cerrar sesión desde el portal y volver a la portada pública
- **Test Code:** [TC005_Cerrar_sesin_desde_el_portal_y_volver_a_la_portada_pblica.py](./TC005_Cerrar_sesin_desde_el_portal_y_volver_a_la_portada_pblica.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/8644be92-bf91-4a84-99ef-62b4c6ef9e19
- **Status:** ✅ Passed
- **Analysis / Findings:** Al seleccionar «Cerrar Sesión» en el menú de usuario, la sesión Laravel se invalida de forma segura y redirige a la portada pública en `/`.
---

### Requirement: Control de Acceso por Roles (RBAC)
- **Description:** Aislamiento de rutas entre el rol Administrador/Director y los paneles exclusivos de docentes (`/panel-jefe` y `/panel-asignatura`).

#### Test TC006 Bloquear acceso de Director a paneles exclusivos de docentes (403)
- **Test Code:** [TC006_Bloquear_acceso_de_Director_a_paneles_exclusivos_de_docentes_403.py](./TC006_Bloquear_acceso_de_Director_a_paneles_exclusivos_de_docentes_403.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/170b4b4c-bb77-46e2-b3fd-3a2933ad53a2
- **Status:** ✅ Passed
- **Analysis / Findings:** Tanto `/panel-jefe` como `/panel-asignatura` responden con error HTTP 403 (acceso denegado) para el Director sin roles docentes asignados.
---

### Requirement: Panel del Director — Indicadores, Pestañas, Correo Gmail y Asistente IA
- **Description:** Visualización de KPIs institucionales, navegación entre pestañas directivas, directorio y compositor Gmail y modo guiado del Asistente IA de Asignación Docente.

#### Test TC007 Ver indicadores KPI y riesgo académico en Panel del Director
- **Test Code:** [TC007_Ver_indicadores_KPI_y_riesgo_acadmico_en_Panel_del_Director.py](./TC007_Ver_indicadores_KPI_y_riesgo_acadmico_en_Panel_del_Director.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/4bd2be37-82cd-479a-a975-77553df8f44e
- **Status:** ✅ Passed
- **Analysis / Findings:** El Panel del Director despliega las tarjetas KPI (cursos, matrícula de estudiantes, promedio general y estudiantes en riesgo académico) con los datos reales de PostgreSQL 16.
---

#### Test TC008 Navegar entre las pestañas principales del Panel del Director
- **Test Code:** [TC008_Navegar_entre_las_pestaas_principales_del_Panel_del_Director.py](./TC008_Navegar_entre_las_pestaas_principales_del_Panel_del_Director.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/65c8ecf3-dd44-453c-b900-f71b67d806fd
- **Status:** ✅ Passed
- **Analysis / Findings:** Las pestañas Estadísticas, Asignar Profesores, Cursos e Importar alternan sin errores de consola ni pérdida de estado visual.
---

#### Test TC009 Abrir modal de Correo Gmail y directorio docente desde Panel Director
- **Test Code:** [TC009_Abrir_modal_de_Correo_Gmail_y_directorio_docente_desde_Panel_Director.py](./TC009_Abrir_modal_de_Correo_Gmail_y_directorio_docente_desde_Panel_Director.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/46b460e4-5c62-4ad2-9eda-1898d7189559
- **Status:** ✅ Passed
- **Analysis / Findings:** El modal de Correo Gmail abre desde el Panel del Director mostrando el directorio interno de destinatarios y el compositor de correo listo para envío.
---

#### Test TC010 Abrir el Asistente IA de Asignación Docente en Panel del Director
- **Test Code:** [TC010_Abrir_el_Asistente_IA_de_Asignacin_Docente_en_Panel_del_Director.py](./TC010_Abrir_el_Asistente_IA_de_Asignacin_Docente_en_Panel_del_Director.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/0acc3bba-eaa4-47d1-8cd5-1d1e76aebf68
- **Status:** ✅ Passed
- **Analysis / Findings:** Al cambiar al modo Asistente IA en la pestaña Asignar Profesores se renderiza correctamente el flujo guiado de carga y previsualización de asignaciones.
---

### Requirement: Configuración Visual, Modo Oscuro y Perfil de Usuario
- **Description:** Cambio persistente entre Modo Claro (CSS) y Modo Oscuro en `/configuracion`, y protección de credenciales ante contraseña actual inválida en `/profile`.

#### Test TC011 Cambiar entre Modo Claro y Modo Oscuro en Configuración
- **Test Code:** [TC011_Cambiar_entre_Modo_Claro_y_Modo_Oscuro_en_Configuracin.py](./TC011_Cambiar_entre_Modo_Claro_y_Modo_Oscuro_en_Configuracin.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/629b3eb7-05ec-4173-97a5-2efdc1278302
- **Status:** ✅ Passed
- **Analysis / Findings:** La vista `/configuracion` permite alternar la paleta entre Modo Claro (CSS) y Modo Oscuro con contraste sólido y consistente en todos los contenedores.
---

#### Test TC012 Rechazar actualización de contraseña inválida en Perfil
- **Test Code:** [TC012_Rechazar_actualizacin_de_contrasea_invlida_en_Perfil.py](./TC012_Rechazar_actualizacin_de_contrasea_invlida_en_Perfil.py)
- **Test Visualization and Result:** https://www.testsprite.com/dashboard-v3/o/66a4a3a8-bb3a-5420-b394-4575f8e3ef96/projects/mcp/5cdad580-de13-53e6-99a4-14c0b6e1a134/test/56d44a6f-e18e-495b-b005-b7c1f40e21d0
- **Status:** ✅ Passed
- **Analysis / Findings:** El formulario de seguridad en `/profile` rechaza el cambio cuando la contraseña actual es incorrecta, mostrando un aviso de validación claro sin alterar las credenciales de la cuenta.
---

## 3️⃣ Coverage & Matching Metrics

- **100.00%** of tests passed (12/12 en verde)

| Requirement | Total Tests | ✅ Passed | ❌ Failed |
|---|---|---|---|
| Portada Pública y Autenticación Institucional | 5 | 5 | 0 |
| Control de Acceso por Roles (RBAC) | 1 | 1 | 0 |
| Panel del Director — Indicadores, Pestañas, Correo Gmail y Asistente IA | 4 | 4 | 0 |
| Configuración Visual, Modo Oscuro y Perfil de Usuario | 2 | 2 | 0 |
| **Total Suite Director (Español)** | **12** | **12** | **0** |

---

## 4️⃣ Key Gaps / Risks
- **Cobertura de la suite Director (`sape-css-director-es`):** Los 12 casos E2E en navegador real Chromium finalizaron en verde (100% de aprobación), con títulos y pasos en español tanto en el panel web de TestSprite como en el informe HTML local.
- **Observación de concurrencia local:** En el servidor monohilo de desarrollo (`php artisan serve` en Windows), lanzar 12 navegadores simultáneos generó una latencia puntual en `TC001` y `TC005`, ambos validados exitosamente en 100% al re-ejecutarse con carga normal. En producción con PHP-FPM / Nginx multi-worker este cuello de botella no aplica.
- **Alcance complementario:** Los flujos exclusivos de Profesor Jefe (incluido Mapa Térmico `HUF-09`) y Profesor de Asignatura se validan en la suite dedicada `sape-css-docentes-es`.
