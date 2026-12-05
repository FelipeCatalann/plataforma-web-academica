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
        
        # -> Abrir la página de inicio de sesión mediante el botón visible «Iniciar Sesión».
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Ingresar las credenciales docentes proporcionadas y enviar el formulario «Iniciar Sesión en el Portal».
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Ingresar las credenciales docentes proporcionadas y enviar el formulario «Iniciar Sesión en el Portal».
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Ingresar las credenciales docentes proporcionadas y enviar el formulario «Iniciar Sesión en el Portal».
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir «Mi Jefatura» con el botón «Entrar a mi curso» y comprobar el curso mostrado.
        # Módulo Principal Mi Jefatura Radiografía de tu... link
        elem = page.get_by_role("link", name="Módulo Principal Mi Jefatura")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> El resumen de Mi Jefatura del curso 1° Medio A presenta indicadores de rendimiento y una alerta académica.
        await page.locator("span").filter(has_text="5.5").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: El indicador de promedio del curso está visible.
        await expect(page.locator("span").filter(has_text="5.5").nth(0)).to_be_visible(timeout=15000), "El indicador de promedio del curso est\u00e1 visible."
        await page.get_by_role("button", name="Alerta Decreto 67 8 de 34").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: La alerta académica del curso está visible.
        await expect(page.get_by_role("button", name="Alerta Decreto 67 8 de 34").nth(0)).to_be_visible(timeout=15000), "La alerta acad\u00e9mica del curso est\u00e1 visible."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    