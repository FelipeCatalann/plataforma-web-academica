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
        
        # -> Abrir el formulario de inicio de sesión usando el botón «Iniciar sesión».
        # Iniciar sesión link
        elem = page.get_by_role("link", name="Iniciar sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario «Iniciar sesión» desde la página de bienvenida.
        # Iniciar sesión link
        elem = page.locator("xpath=/html/body/div[1]/div/main/div/a").nth(0)
        await elem.click(timeout=10000)
        
        # -> Completar el inicio de sesión con las credenciales de Profesor Jefe proporcionadas.
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Completar el inicio de sesión con las credenciales de Profesor Jefe proporcionadas.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Completar el inicio de sesión con las credenciales de Profesor Jefe proporcionadas.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Enviar el formulario «Iniciar Sesión en el Portal» y comprobar si se abre el panel del Profesor Jefe.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Volver a introducir la contraseña en el campo «Contraseña» y enviar «Iniciar Sesión en el Portal».
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Volver a introducir la contraseña en el campo «Contraseña» y enviar «Iniciar Sesión en el Portal».
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir el curso de jefatura con el botón «Entrar a mi curso» y comprobar que aparece el panel del Profesor Jefe.
        # Módulo Principal Mi Jefatura Radiografía de tu... link
        elem = page.get_by_role("link", name="Módulo Principal Mi Jefatura")
        await elem.click(timeout=10000)
        
        # -> Abrir «Correo Gmail» desde el panel de jefatura y revisar el compositor de mensajes.
        # Correo Gmail button
        elem = page.get_by_role("button", name="Correo Gmail")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> Se abrió el compositor de Gmail con el directorio de destinatarios y el cuerpo del mensaje editable.
        await page.get_by_role("button", name="a1 Profesor Jefe · a1@gm.com").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: El directorio de destinatarios está cargado.
        await expect(page.get_by_role("button", name="a1 Profesor Jefe · a1@gm.com").nth(0)).to_be_visible(timeout=15000), "El directorio de destinatarios est\u00e1 cargado."
        await page.get_by_role("textbox", name="Cuerpo editable del correo").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: El cuerpo del mensaje editable está visible.
        await expect(page.get_by_role("textbox", name="Cuerpo editable del correo").nth(0)).to_be_visible(timeout=15000), "El cuerpo del mensaje editable est\u00e1 visible."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    