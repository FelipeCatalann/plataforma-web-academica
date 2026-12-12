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
        
        # -> Abrir la página de inicio de sesión mediante el enlace «Iniciar Sesión».
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario mediante el botón principal «Iniciar sesión» de la página de bienvenida.
        # Iniciar sesión link
        elem = page.get_by_role("link", name="Iniciar sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Iniciar sesión con el correo y la contraseña de prueba mediante el formulario «Iniciar Sesión en el Portal».
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Iniciar sesión con el correo y la contraseña de prueba mediante el formulario «Iniciar Sesión en el Portal».
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Iniciar sesión con el correo y la contraseña de prueba mediante el formulario «Iniciar Sesión en el Portal».
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir «Entrar a mi curso» en la tarjeta «Mi Jefatura».
        # Módulo Principal Mi Jefatura Radiografía de tu... link
        elem = page.get_by_role("link", name="Módulo Principal Mi Jefatura")
        await elem.click(timeout=10000)
        
        # -> Open «Abrir Libro de Clases (34)» to locate a student record.
        # Abrir Libro de Clases ( 34 ) button
        elem = page.get_by_role("button", name="Abrir Libro de Clases (34)")
        await elem.click(timeout=10000)
        
        # -> Abrir «Informe IA» desde la ficha visible de un estudiante y comprobar el modal y sus controles.
        # Informe IA button
        elem = page.get_by_role("row", name="JH Javiera Trinidad Henríquez").get_by_role("button").nth(1)
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> Se abre el modal de Informe Pedagógico IA con el selector de destinatario y el campo de observaciones visibles.
        await page.get_by_label("Dirigido a (Destinatario)").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: El selector de destinatario está visible en el modal.
        await expect(page.get_by_label("Dirigido a (Destinatario)").nth(0)).to_be_visible(timeout=15000), "El selector de destinatario est\u00e1 visible en el modal."
        await page.get_by_role("textbox", name="2. Observaciones del Docente").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: El campo de observaciones está visible en el modal.
        await expect(page.get_by_role("textbox", name="2. Observaciones del Docente").nth(0)).to_be_visible(timeout=15000), "El campo de observaciones est\u00e1 visible en el modal."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    