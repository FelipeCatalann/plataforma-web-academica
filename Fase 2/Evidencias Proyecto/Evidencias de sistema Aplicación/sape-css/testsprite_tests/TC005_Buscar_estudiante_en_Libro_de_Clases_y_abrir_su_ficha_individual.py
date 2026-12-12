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
        
        # -> Abrir la página de acceso mediante «Iniciar Sesión».
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir la página de acceso mediante el enlace «Iniciar Sesión».
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Volver a la portada del portal S.A.P.E CSS para intentar abrir de nuevo «Iniciar sesión» mediante la navegación visible.
        await page.go_back()
        
        # -> Abrir la página de acceso del portal y comprobar si aparece el formulario de inicio de sesión.
        await page.goto("http://localhost:8000/login")
        try:
            await page.wait_for_load_state("domcontentloaded", timeout=5000)
        except Exception:
            pass
        
        # -> Ingresar las credenciales docentes y enviar el formulario «Iniciar Sesión en el Portal».
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Ingresar las credenciales docentes y enviar el formulario «Iniciar Sesión en el Portal».
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Ingresar las credenciales docentes y enviar el formulario «Iniciar Sesión en el Portal».
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir «Mi Jefatura» mediante «Entrar a mi curso» para localizar el Libro de Clases.
        # Módulo Principal Mi Jefatura Radiografía de tu... link
        elem = page.get_by_role("link", name="Módulo Principal Mi Jefatura")
        await elem.click(timeout=10000)
        
        # -> Abrir la vista «Libro de Clases» desde el panel de Jefatura.
        # Libro de Clases 34 button
        elem = page.get_by_role("button", name="Libro de Clases 34")
        await elem.click(timeout=10000)
        
        # -> Filtrar el Libro de Clases por el nombre de una estudiante y revisar el resultado de la búsqueda.
        # Buscar estudiante por nombre o RUT text field
        elem = page.get_by_role("textbox", name="Buscar estudiante por nombre")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("Javiera Trinidad Henr\u00edquez Henr\u00edquez")
        
        # -> Abrir «Ver Notas» para Javiera Trinidad Henríquez Henríquez y verificar que su ficha muestre calificaciones e historial.
        # Ver Notas button
        elem = page.get_by_role("button", name="Ver Notas")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> La ficha individual abierta muestra calificaciones por asignatura.
        await page.get_by_role("row", name="Lengua y Literatura 4.0 5.2 5").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: La ficha muestra una fila de calificaciones por asignatura.
        await expect(page.get_by_role("row", name="Lengua y Literatura 4.0 5.2 5").nth(0)).to_be_visible(timeout=15000), "La ficha muestra una fila de calificaciones por asignatura."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    