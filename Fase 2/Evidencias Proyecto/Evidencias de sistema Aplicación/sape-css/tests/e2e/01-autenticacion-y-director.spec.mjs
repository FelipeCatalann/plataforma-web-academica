import { test, expect } from '@playwright/test';
import { DIRECTOR_EMAIL, iniciarSesion } from './helpers.mjs';

test.describe('Portada, Autenticación y Panel del Director', () => {
    test('01 — Portada pública carga identidad S.A.P.E CSS y navega a /login', async ({ page }) => {
        await page.goto('/');
        await expect(page.locator('#app')).toContainText('S.A.P.E CSS');
        await page.getByRole('link', { name: /Iniciar Sesión/i }).first().click();
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByRole('button', { name: /Iniciar Sesión en el Portal/i })).toBeVisible();
    });

    test('02 — Formulario /login alterna visibilidad de contraseña y valida campos vacíos', async ({ page }) => {
        await page.goto('/login');

        const campoPassword = page.getByLabel(/^Contraseña$/i);
        await campoPassword.fill('ClaveDemo123!');
        await expect(campoPassword).toHaveAttribute('type', 'password');

        const botonToggle = page.getByRole('button', { name: /Mostrar contraseña/i });
        await botonToggle.click();
        await expect(campoPassword).toHaveAttribute('type', 'text');

        await page.getByRole('button', { name: /Ocultar contraseña/i }).click();
        await expect(campoPassword).toHaveAttribute('type', 'password');

        await campoPassword.fill('');
        await page.getByRole('button', { name: /Iniciar Sesión en el Portal/i }).click();
        await expect(page).toHaveURL(/\/login$/);
        const alerta = page.getByRole('alert');
        await expect(alerta.first()).toBeVisible();
    });

    test('03 — Director inicia sesión, ve KPIs institucionales y navega por todas las pestañas', async ({ page }) => {
        await iniciarSesion(page, DIRECTOR_EMAIL);

        await expect(page.locator('#app')).toContainText(/Cursos|Estudiantes/i);

        await page.getByRole('button', { name: /Asignar Profesores/i }).click();
        await expect(page.locator('#app')).toContainText(/Asignación|Docente/i);

        await page.getByRole('button', { name: /Datos de Curso/i }).click();
        await expect(page.locator('#app')).toContainText(/1° Medio A/i);

        await page.getByRole('button', { name: /Importar Datos/i }).click();
        await expect(page.getByRole('button', { name: /Seleccionar o arrastrar/i })).toBeVisible();

        await page.getByRole('button', { name: /Estadísticas Globales/i }).click();
        await expect(page.locator('#app')).toContainText(/Riesgo|Promedio/i);
    });

    test('04 — Director recibe HTTP 403 en paneles exclusivos de docentes', async ({ page }) => {
        await iniciarSesion(page, DIRECTOR_EMAIL);

        const respJefe = await page.goto('/panel-jefe');
        expect(respJefe?.status()).toBe(403);

        const respAsig = await page.goto('/panel-asignatura');
        expect(respAsig?.status()).toBe(403);
    });

    test('05 — Director abre Correo Gmail, selecciona contacto y prepara enlace real a mail.google.com', async ({ page }) => {
        await iniciarSesion(page, DIRECTOR_EMAIL);

        // Bloquear apertura externa de mail.google.com para validar el enlace generado sin salir de la app
        await page.route('https://mail.google.com/**', (route) => route.abort());

        await page.getByRole('button', { name: /Correo Gmail/i }).click();
        const modal = page.getByRole('dialog');
        await expect(modal).toBeVisible();
        await expect(modal).toContainText('Redactar correo con Gmail');

        // Elegir primer contacto del directorio docente
        const primerContacto = modal.locator('button').filter({ hasText: /@/ }).first();
        await expect(primerContacto).toBeVisible();
        await primerContacto.click();

        // Verificar que se prellenó el cuerpo y preparar enlace Gmail real (POST /correos-gmail)
        await expect(modal.getByLabel('Cuerpo editable del correo')).not.toHaveValue('');
        await modal.getByRole('button', { name: /Abrir en Gmail/i }).click();

        await expect(modal).toContainText('Correo listo en Gmail y registrado en bitácora');
        const enlaceGmail = modal.getByRole('link', { name: /Abrir Gmail ahora/i });
        await expect(enlaceGmail).toBeVisible();
        await expect(enlaceGmail).toHaveAttribute('href', /^https:\/\/mail\.google\.com\/mail\/\?view=cm/);
    });

    test('06 — Director abre el Asistente IA de Asignación Docente', async ({ page }) => {
        await iniciarSesion(page, DIRECTOR_EMAIL);

        await page.getByRole('button', { name: /Asignar Profesores/i }).click();
        await page.getByRole('button', { name: /Instrucciones IA/i }).click();
        await expect(page.getByRole('button', { name: /Un docente en varios cursos/i })).toBeVisible();
    });

    test('07 — Configuración alterna Modo Oscuro/Claro y Perfil rechaza contraseña actual inválida', async ({ page }) => {
        await iniciarSesion(page, DIRECTOR_EMAIL);

        await page.goto('/configuracion');
        await page.getByRole('button', { name: /Modo Oscuro/i }).first().click();
        await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');

        // Volver a tema claro CSS para dejar el estado limpio
        await page.getByRole('button', { name: /Paleta CSS|Institucional CSS/i }).first().click();
        await expect(page.locator('html')).not.toHaveAttribute('data-theme', 'dark');

        // Probar rechazo de contraseña actual inválida en /profile
        await page.goto('/profile');
        await page.locator('#current_password').fill('ClaveIncorrecta999!');
        await page.locator('#password').fill('NuevaClaveSegura2026!');
        await page.locator('#password_confirmation').fill('NuevaClaveSegura2026!');
        await page.locator('#current_password').locator('xpath=ancestor::form').getByRole('button', { name: /Guardar/i }).click();

        await expect(page.locator('#current_password').locator('xpath=ancestor::form')).toContainText(/contraseña|password|incorrect/i);
    });

    test('08 — Director cierra sesión desde el menú superior y vuelve a la portada pública', async ({ page }) => {
        await iniciarSesion(page, DIRECTOR_EMAIL);

        await page.getByRole('button', { name: /QA Director TestSprite/i }).click();
        await page.getByRole('button', { name: /Cerrar Sesión/i }).click();
        await expect(page).toHaveURL(/\/$/);
        await expect(page.getByRole('link', { name: /Iniciar Sesión/i }).first()).toBeVisible();
    });
});
