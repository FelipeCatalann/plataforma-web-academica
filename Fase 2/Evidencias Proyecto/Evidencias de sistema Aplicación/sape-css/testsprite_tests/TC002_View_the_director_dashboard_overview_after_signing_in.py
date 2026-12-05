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
        
        # -> Open the “Iniciar Sesión” sign-in page and inspect the login fields.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Enter the provided institutional email and password, then submit “Iniciar Sesión en el Portal.”
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.testsprite@sapecss.cl")
        
        # -> Enter the provided institutional email and password, then submit “Iniciar Sesión en el Portal.”
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Enter the provided institutional email and password, then submit “Iniciar Sesión en el Portal.”
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> The dashboard displays the uploaded-courses KPI card.
        await page.locator("div").filter(has_text=re.compile(r"^Cursos Subidos12 / 12$")).first.nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: Expected the uploaded-courses KPI card to be visible.
        await expect(page.locator("div").filter(has_text=re.compile(r"^Cursos Subidos12 / 12$")).first.nth(0)).to_be_visible(timeout=15000), "Expected the uploaded-courses KPI card to be visible."
        
        # --> The dashboard displays the total-students KPI card.
        await page.locator("div").filter(has_text=re.compile(r"^Total Estudiantes420$")).first.nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: Expected the total-students KPI card to be visible.
        await expect(page.locator("div").filter(has_text=re.compile(r"^Total Estudiantes420$")).first.nth(0)).to_be_visible(timeout=15000), "Expected the total-students KPI card to be visible."
        
        # --> The dashboard displays the institutional-average KPI card.
        await page.locator("div").filter(has_text=re.compile(r"^Promedio Institucional5\.4$")).first.nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: Expected the institutional-average KPI card to be visible.
        await expect(page.locator("div").filter(has_text=re.compile(r"^Promedio Institucional5\.4$")).first.nth(0)).to_be_visible(timeout=15000), "Expected the institutional-average KPI card to be visible."
        
        # --> The dashboard displays an academic-risk indicator.
        await page.get_by_title("Estudiantes del colegio con").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: Expected an academic-risk indicator to be visible.
        await expect(page.get_by_title("Estudiantes del colegio con").nth(0)).to_be_visible(timeout=15000), "Expected an academic-risk indicator to be visible."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    