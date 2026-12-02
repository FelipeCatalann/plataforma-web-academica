import { test, expect } from '@playwright/test';
import { DOCENTE_EMAIL, iniciarSesion } from './helpers.mjs';

test.describe('Portal Docente, Profesor Jefe (HUF-09) y Profesor de Asignatura', () => {
    test('09 — Docente ingresa al Portal Docente con tarjetas Mi Jefatura y Mis Asignaturas', async ({ page }) => {
        await iniciarSesion(page, DOCENTE_EMAIL);
        await expect(page).toHaveURL(/\/dashboard$/);
        await expect(page.getByRole('link', { name: /Mi Jefatura/i })).toBeVisible();
        await expect(page.getByRole('link', { name: /Mis Asignaturas/i })).toBeVisible();
    });

    test('10 — Docente bloqueado (403) en rutas de Administrador y sin ajustes directivos en Configuración', async ({ page }) => {
        await iniciarSesion(page, DOCENTE_EMAIL);

        const respDir = await page.goto('/panel-director');
        expect(respDir?.status()).toBe(403);

        const respImp = await page.goto('/admin/importar');
        expect(respImp?.status()).toBe(403);

        await page.goto('/configuracion');
        await expect(page.locator('#app')).toContainText(/Configuración|Apariencia|Paleta/i);
        await expect(page.locator('#app')).not.toContainText(/Avanzar de Año Escolar|Historial de Importaciones/i);
    });

    test('11 — Profesor Jefe revisa resumen, busca en Libro de Clases y abre ficha de estudiante', async ({ page }) => {
        await iniciarSesion(page, DOCENTE_EMAIL);

        await page.getByRole('link', { name: /Mi Jefatura/i }).click();
        await expect(page).toHaveURL(/\/panel-jefe/);
        await expect(page.locator('#app')).toContainText('1° Medio A');

        await page.getByRole('button', { name: /Libro de Clases/i }).first().click();
        const buscador = page.getByPlaceholder(/Buscar/i).first();
        await expect(buscador).toBeVisible();
        await buscador.fill('Javiera');

        const fila = page.getByRole('row', { name: /Javiera/i }).first();
        await expect(fila).toBeVisible();
        await fila.getByRole('button').first().click();

        await expect(page.locator('#app')).toContainText(/Javiera/i);
        await expect(page.locator('#app')).toContainText(/Promedio|Historial|Asistencia/i);
    });

    test('12 — Profesor Jefe abre Mapa Térmico de Rendimiento (HUF-09) y cambia período de notas', async ({ page }) => {
        await iniciarSesion(page, DOCENTE_EMAIL);

        await page.getByRole('link', { name: /Mi Jefatura/i }).click();
        await expect(page).toHaveURL(/\/panel-jefe/);

        await page.getByRole('button', { name: /Mapa térmico/i }).click();
        await expect(page.locator('#app')).toContainText(/Mapa Térmico|Período de notas/i);

        const selectorPeriodo = page.locator('select').filter({ hasText: /1\.er semestre/i }).first();
        await expect(selectorPeriodo).toBeVisible();

        await selectorPeriodo.selectOption({ label: '1.er semestre' });
        await expect(page.getByRole('row', { name: /Javiera/i }).first()).toBeVisible();

        await selectorPeriodo.selectOption({ label: '2.º semestre' });
        await expect(page.getByRole('row', { name: /Javiera/i }).first()).toBeVisible();
    });

    test('13 — Profesor de Asignatura ve comparativa, ficha de alumno y prepara enlace Gmail', async ({ page }) => {
        await iniciarSesion(page, DOCENTE_EMAIL);
        await page.route('https://mail.google.com/**', (route) => route.abort());

        await page.getByRole('link', { name: /Mis Asignaturas/i }).click();
        await expect(page).toHaveURL(/\/panel-asignatura/);
        await expect(page.locator('#app')).toContainText('1° Medio A');
        await expect(page.locator('#app')).toContainText('2° Medio A');

        // Abrir pestaña de un curso y verificar listado de estudiantes
        await page.getByRole('button', { name: /1° Medio A/i }).first().click();
        await expect(page.locator('table')).toBeVisible();

        // Abrir Correo Gmail y preparar enlace real
        await page.getByRole('button', { name: /Correo Gmail/i }).first().click();
        const modal = page.getByRole('dialog');
        await expect(modal).toBeVisible();

        const contacto = modal.locator('button').filter({ hasText: /@/ }).first();
        await expect(contacto).toBeVisible();
        await contacto.click();

        await modal.getByRole('button', { name: /Abrir en Gmail/i }).click();
        await expect(modal).toContainText('Correo listo en Gmail y registrado en bitácora');
        await expect(modal.getByRole('link', { name: /Abrir Gmail ahora/i })).toHaveAttribute(
            'href',
            /^https:\/\/mail\.google\.com\/mail\/\?view=cm/
        );
    });
});
