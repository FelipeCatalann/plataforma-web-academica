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
        
        # -> Abrir el formulario de inicio de sesión desde «Iniciar Sesión».
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario mediante el enlace «Iniciar Sesión» de la página de bienvenida.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario con el enlace «Iniciar sesión» situado en el contenido central de la página.
        # Iniciar sesión link
        elem = page.locator("xpath=/html/body/div[1]/div/main/div/a").nth(0)
        await elem.click(timeout=10000)
        
        # -> Iniciar sesión en el portal con el correo y la contraseña docentes proporcionados.
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Iniciar sesión en el portal con el correo y la contraseña docentes proporcionados.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Iniciar sesión en el portal con el correo y la contraseña docentes proporcionados.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir «Ver asignaturas» para acceder a la vista del panel de asignatura.
        # Gestión Académica Mis Asignaturas Libro de notas... link
        elem = page.get_by_role("link", name="Gestión Académica Mis")
        await elem.click(timeout=10000)
        
        # -> Abrir «Asistente Inteligente» y comprobar qué controles del Chatbot Pedagógico aparecen.
        # Asistente Inteligente button
        elem = page.get_by_role("button", name="Asistente Inteligente")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> El Asistente IA se muestra con selector de curso y caja de consulta disponibles.
        await page.get_by_label("Curso activo:").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: El selector de curso está visible.
        await expect(page.get_by_label("Curso activo:").nth(0)).to_be_visible(timeout=15000), "El selector de curso est\u00e1 visible."
        await page.get_by_role("textbox", name="Escribir consulta pedagógica").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: La caja de consulta está visible.
        await expect(page.get_by_role("textbox", name="Escribir consulta pedagógica").nth(0)).to_be_visible(timeout=15000), "La caja de consulta est\u00e1 visible."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    