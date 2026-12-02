import { test, expect } from '@playwright/test';
import { DIRECTOR_EMAIL, DOCENTE_EMAIL, iniciarSesion } from './helpers.mjs';

test.describe('Flujos Avanzados, Libro de Alumnos y Diseño Responsive', () => {
    test('16 — Importar Datos rechaza archivo inválido (.csv) desde el navegador con mensaje claro', async ({ page }) => {
        await iniciarSesion(page, DIRECTOR_EMAIL);

        await page.getByRole('button', { name: /Importar Datos/i }).click();
        const inputArchivo = page.locator('input[type="file"]').first();
        await expect(inputArchivo).toBeAttached();

        await inputArchivo.setInputFiles({
            name: 'planilla_invalida.csv',
            mimeType: 'text/csv',
            buffer: Buffer.from('RUT,NOMBRE,NOTA\n11111111-1,Prueba,5.5\n'),
        });

        await expect(page.locator('#app')).toContainText('Formato no compatible');
        await expect(page.locator('#app')).toContainText('extensión .xlsx o .xls');
    });

    test('17 — Profesor de Asignatura abre Gmail desde la fila de un alumno del libro y prepara enlace real', async ({ page }) => {
        await iniciarSesion(page, DOCENTE_EMAIL);
        await page.route('https://mail.google.com/**', (route) => route.abort());

        await page.getByRole('link', { name: /Mis Asignaturas/i }).click();
        await expect(page).toHaveURL(/\/panel-asignatura/);

        await page.getByRole('button', { name: /1° Medio A/i }).first().click();
        const filaAlumno = page.getByRole('row', { name: /Javiera/i }).first();
        await expect(filaAlumno).toBeVisible();

        await filaAlumno.getByRole('button', { name: /Gmail/i }).click();

        const modal = page.getByRole('dialog');
        await expect(modal).toBeVisible();
        await expect(modal).toContainText('Redactar correo con Gmail');
        await expect(modal).toContainText(/Javiera/i);

        // Si el correo destino no viene prellenado, elegir primer contacto del directorio
        const inputCorreo = modal.locator('input[type="email"]').first();
        if (!(await inputCorreo.inputValue()).trim()) {
            await modal.locator('button').filter({ hasText: /@/ }).first().click();
        }

        await modal.getByRole('button', { name: /Abrir en Gmail/i }).click();
        await expect(modal).toContainText('Correo listo en Gmail y registrado en bitácora');
        await expect(modal.getByRole('link', { name: /Abrir Gmail ahora/i })).toHaveAttribute(
            'href',
            /^https:\/\/mail\.google\.com\/mail\/\?view=cm/
        );
    });

    test('18 — Profesor de Asignatura abre ficha individual de estudiante y envía correo desde la ficha', async ({ page }) => {
        await iniciarSesion(page, DOCENTE_EMAIL);
        await page.route('https://mail.google.com/**', (route) => route.abort());

        await page.getByRole('link', { name: /Mis Asignaturas/i }).click();
        await page.getByRole('button', { name: /1° Medio A/i }).first().click();

        const filaAlumno = page.getByRole('row', { name: /Javiera/i }).first();
        await expect(filaAlumno).toBeVisible();
        await filaAlumno.getByRole('button', { name: /Ver ficha|Ficha|Detalle/i }).first().click();

        await expect(page.locator('#app')).toContainText(/Javiera/i);
        await page.getByRole('button', { name: /Enviar correo \(Gmail\)/i }).click();

        const modal = page.getByRole('dialog');
        await expect(modal).toBeVisible();
        await expect(modal).toContainText(/Javiera/i);
        await modal.getByRole('button', { name: /Presione aquí para salir/i }).click();
        await expect(modal).toBeHidden();
    });

    test('19 — Chatbot Pedagógico IA guarda conversación en historial, permite crear nuevo chat y eliminarla', async ({ page }) => {
        test.setTimeout(60_000);
        await iniciarSesion(page, DOCENTE_EMAIL);

        await page.getByRole('link', { name: /Mis Asignaturas/i }).click();
        await page.getByRole('button', { name: /Asistente Inteligente/i }).click();

        // Iniciar un chat limpio y enviar una consulta corta y reconocible
        await page.getByRole('button', { name: /\+ Nuevo chat/i }).click();
        const preguntaUnica = 'Resume brevemente el rendimiento general del curso 1° Medio A.';
        await page.getByRole('textbox', { name: /Escribir consulta pedagógica/i }).fill(preguntaUnica);
        await page.getByRole('button', { name: /Enviar consulta al Copiloto Pedagógico/i }).click();

        await expect(page.getByRole('button', { name: 'Copiar', exact: true }).first()).toBeVisible({ timeout: 35_000 });

        // Verificar que la conversación quedó registrada en el panel lateral de Chats Guardados
        const historial = page.getByRole('complementary', { name: /Historial de conversaciones guardadas/i });
        const itemGuardado = historial.locator('button').filter({ hasText: /Resume brevemente/i }).first();
        await expect(itemGuardado).toBeVisible();

        // Crear nuevo chat limpio y luego eliminar la sesión recién creada
        await page.getByRole('button', { name: /\+ Nuevo chat/i }).click();
        const botonEliminar = historial.getByRole('button', { name: /Eliminar chat.*Resume brevemente/i }).first();
        await expect(botonEliminar).toBeVisible();
        await botonEliminar.click();

        await expect(historial.locator('button').filter({ hasText: /Resume brevemente/i })).toHaveCount(0);
    });

    test('20 — Formularios públicos de Registro (/register) y Recuperar Contraseña (/forgot-password) validan entrada', async ({ page }) => {
        // /register con contraseñas distintas debe permanecer en /register y mostrar error
        await page.goto('/register');
        await page.locator('#name').fill('Usuario Prueba E2E');
        await page.locator('#email').fill('prueba.invalida.e2e@sapecss.cl');
        await page.locator('#password').fill('ClaveTemporal123!');
        await page.locator('#password_confirmation').fill('OtraClaveDistinta999!');
        await page.getByRole('button', { name: /Register|Registrar/i }).click();

        await expect(page).toHaveURL(/\/register$/);
        await expect(page.locator('#app')).toContainText(/confirmation|coincide|match|password|contraseña/i);

        // /forgot-password carga correctamente y valida correo inexistente sin error 500
        await page.goto('/forgot-password');
        await page.locator('#email').fill('no.existe.e2e@sapecss.cl');
        await page.getByRole('button', { name: /Reset Link|Restablecer|Enviar/i }).click();
        await expect(page).toHaveURL(/\/forgot-password$/);
        await expect(page.locator('#app')).not.toContainText(/500|Server Error/i);
    });

    test('21 — Vista móvil responsive (390×844) despliega menú hamburguesa en Director sin desborde horizontal', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await iniciarSesion(page, DIRECTOR_EMAIL);

        const sinDesborde = await page.evaluate(
            () => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 4
        );
        expect(sinDesborde).toBeTruthy();

        await page.getByRole('button', { name: /Abrir menú de navegación/i }).click();
        await expect(page.getByRole('link', { name: 'Configuración' }).last()).toBeVisible();
        await expect(page.getByRole('link', { name: 'Mi Perfil' }).last()).toBeVisible();
        await expect(page.getByRole('button', { name: 'Cerrar Sesión' }).last()).toBeVisible();
    });

    test('22 — Vista móvil responsive (390×844) permite al Docente navegar entre Mi Jefatura y Mis Asignaturas', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await iniciarSesion(page, DOCENTE_EMAIL);

        await expect(page.getByRole('link', { name: /Mi Jefatura/i })).toBeVisible();
        await page.getByRole('link', { name: /Mi Jefatura/i }).click();
        await expect(page).toHaveURL(/\/panel-jefe/);

        await page.getByRole('button', { name: /Abrir menú de navegación/i }).click();
        await expect(page.getByRole('link', { name: 'Mi Jefatura' }).last()).toBeVisible();
        await expect(page.getByRole('link', { name: 'Mis Asignaturas' }).last()).toBeVisible();

        await page.getByRole('link', { name: 'Mis Asignaturas' }).last().click();
        await expect(page).toHaveURL(/\/panel-asignatura/);
    });
});
