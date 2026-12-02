import { test, expect } from '@playwright/test';
import { DOCENTE_EMAIL, iniciarSesion } from './helpers.mjs';

test.describe('Inteligencia Artificial en Vivo (Groq Institucional)', () => {
    test('14 — Chatbot Pedagógico IA responde consulta real en vivo desde Panel Profesor de Asignatura', async ({ page }) => {
        test.setTimeout(60_000);
        await iniciarSesion(page, DOCENTE_EMAIL);

        await page.getByRole('link', { name: /Mis Asignaturas/i }).click();
        await expect(page).toHaveURL(/\/panel-asignatura/);

        await page.getByRole('button', { name: /Asistente Inteligente/i }).click();
        const cajaConsulta = page.getByRole('textbox', { name: /Escribir consulta pedagógica/i });
        await expect(cajaConsulta).toBeVisible();

        await cajaConsulta.fill('¿Cuál es el promedio general del curso y cuántos estudiantes requieren apoyo?');
        await page.getByRole('button', { name: /Enviar consulta al Copiloto Pedagógico/i }).click();

        // Esperar respuesta real de Groq sin alertas de error
        await expect(page.getByRole('button', { name: 'Copiar', exact: true }).first()).toBeVisible({ timeout: 35_000 });
        await expect(page.getByRole('button', { name: 'Regenerar', exact: true })).toBeVisible();
        await expect(page.locator('#app')).toContainText(/promedio|estudiantes|apoyo|curso/i);
        await expect(page.getByText(/No se pudo establecer conexión|no está disponible temporalmente/i)).toHaveCount(0);
    });

    test('15 — Informe Pedagógico IA genera borrador editable real desde Panel Profesor Jefe sin exponer tokens internos', async ({ page }) => {
        test.setTimeout(60_000);
        await iniciarSesion(page, DOCENTE_EMAIL);

        await page.getByRole('link', { name: /Mi Jefatura/i }).click();
        await expect(page).toHaveURL(/\/panel-jefe/);

        await page.getByRole('button', { name: /Libro de Clases/i }).first().click();
        const fila = page.getByRole('row', { name: /Javiera/i }).first();
        await expect(fila).toBeVisible();

        // Botón "Informe IA" en la fila del estudiante
        await fila.getByRole('button', { name: /Informe IA/i }).click();

        const modal = page.getByRole('dialog');
        await expect(modal).toBeVisible();
        await modal
            .getByLabel(/Observaciones del Docente/i)
            .fill('Participa activamente en clases y requiere reforzar evaluaciones escritas.');

        await modal.getByRole('button', { name: /Generar Informe Pedagógico/i }).click();

        await expect(modal).toContainText('Borrador de Informe Pedagógico (Editable)', { timeout: 35_000 });
        const areaBorrador = modal.getByLabel('Texto editable del informe pedagógico');
        await expect(areaBorrador).toBeVisible();

        const textoGenerado = await areaBorrador.inputValue();
        expect(textoGenerado.length).toBeGreaterThan(80);
        expect(textoGenerado).not.toContain('[ALUMNO_1]');
        expect(textoGenerado).not.toContain('[ESTUDIANTE]');
    });
});
