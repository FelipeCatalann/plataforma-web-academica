import asyncio
import re
from playwright import async_api
from playwright.async_api import expect

async def run_test():
    pw = None
    browser = None
    context = None

    try:
        # Start a Playwright session in asynchronous mode
        pw = await async_api.async_playwright().start()

        # Launch a Chromium browser in headless mode with custom arguments
        browser = await pw.chromium.launch(
            headless=True,
            args=[
                "--window-size=1280,720",
                "--disable-dev-shm-usage",
                "--ipc=host",
                "--single-process"
            ],
        )

        # Create a new browser context (like an incognito window)
        context = await browser.new_context()
        # Wider default timeout to match the agent's DOM-stability budget;
        # auto-waiting Playwright APIs (expect, locator.wait_for) inherit this.
        context.set_default_timeout(15000)

        # Open a new page in the browser context
        page = await context.new_page()

        # Interact with the page elements to simulate user flow
        # -> navigate
        await page.goto("http://localhost:8000")
        try:
            await page.wait_for_load_state("domcontentloaded", timeout=5000)
        except Exception:
            pass
        
        # -> Abrir el formulario de «Iniciar Sesión» desde la página de bienvenida.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Ingresar el correo y la contraseña docentes proporcionados y enviar el formulario «Iniciar Sesión en el Portal».
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Ingresar el correo y la contraseña docentes proporcionados y enviar el formulario «Iniciar Sesión en el Portal».
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Ingresar el correo y la contraseña docentes proporcionados y enviar el formulario «Iniciar Sesión en el Portal».
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir «Ver asignaturas» para comprobar la vista comparativa de cursos.
        # Gestión Académica Mis Asignaturas Libro de notas... link
        elem = page.get_by_role("link", name="Gestión Académica Mis")
        await elem.click(timeout=10000)
        
        # -> Seleccionar el curso «1° Medio A · 2026» y comprobar que se abre su nómina.
        # 1 ° Medio A · 2026 34 button
        elem = page.get_by_role("button", name="° Medio A · 2026 34")
        await elem.click(timeout=10000)
        
        # -> Abrir «Ver Notas» para Javiera Trinidad Henríquez Henríquez y verificar las notas y el historial del estudiante.
        # Ver Notas button
        elem = page.get_by_role("row", name="JH Javiera Trinidad Henríquez").get_by_role("button").nth(2)
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> Se muestran las calificaciones del estudiante seleccionado en Lengua y Literatura.
        await page.get_by_role("row", name="Lengua y Literatura 4.0 5.2 5").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: Se muestra el registro de calificaciones de Lengua y Literatura.
        await expect(page.get_by_role("row", name="Lengua y Literatura 4.0 5.2 5").nth(0)).to_be_visible(timeout=15000), "Se muestra el registro de calificaciones de Lengua y Literatura."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    