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
        
        # -> Abrir la pantalla de inicio de sesión desde el enlace «Iniciar Sesión».
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir la pantalla de inicio de sesión mediante el enlace «Iniciar Sesión».
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario de acceso mediante el enlace «Iniciar sesión» de la portada.
        # Iniciar sesión link
        elem = page.get_by_role("link", name="Iniciar sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Enter the provided institutional email and password, then select “Iniciar Sesión en el Portal.”
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Enter the provided institutional email and password, then select “Iniciar Sesión en el Portal.”
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Enter the provided institutional email and password, then select “Iniciar Sesión en el Portal.”
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Enviar las credenciales docentes en el formulario «Iniciar Sesión en el Portal» y comprobar si se abre el panel.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Enviar las credenciales docentes en el formulario «Iniciar Sesión en el Portal» y comprobar si se abre el panel.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir «Ver asignaturas» para acceder al panel de asignatura.
        # Gestión Académica Mis Asignaturas Libro de notas... link
        elem = page.get_by_role("link", name="Gestión Académica Mis")
        await elem.click(timeout=10000)
        
        # -> Abrir «Correo Gmail» y comprobar si el compositor y el directorio docente interno aparecen.
        # Correo Gmail button
        elem = page.get_by_role("button", name="Correo Gmail")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> El compositor «Redactar correo con Gmail» se muestra con el directorio docente interno cargado.
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: El compositor de Gmail está visible.
        await expect(page.get_by_label("Redactar correo con Gmail").nth(0)).to_contain_text("Redactar correo con Gmail", timeout=15000), "El compositor de Gmail est\u00e1 visible."
        await page.get_by_role("button", name="Ana López Profesor de").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: Hay una profesora en el directorio docente interno.
        await expect(page.get_by_role("button", name="Ana López Profesor de").nth(0)).to_be_visible(timeout=15000), "Hay una profesora en el directorio docente interno."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    