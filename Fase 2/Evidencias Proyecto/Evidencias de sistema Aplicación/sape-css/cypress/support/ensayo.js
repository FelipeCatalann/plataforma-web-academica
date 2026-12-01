export const button = (label) => cy.contains('button', label);
export const link = (label) => cy.contains('a', label);
export const row = (label) => cy.contains('tr', label);
export const dialog = () => cy.get('[role=dialog]').filter(':visible').last();

export function state(action, account = '', variant = '') {
    return cy.task('sape:fixture', { action, account, variant }, { log: false });
}

export function credentials(profile) {
    return cy.task('sape:credentials', profile, { log: false });
}

export function reset() {
    cy.clearAllCookies({ log: false });
    cy.clearAllLocalStorage({ log: false });
    return state('reset');
}

export function submitLogin(email, password, remember = false) {
    cy.visit('/login');
    cy.get('#email').type(email, { log: false });
    cy.get('#password').type(password, { log: false });
    if (remember) cy.get('[name=remember]').check();
    button(/Iniciar Sesión en el Portal/i).click();
}

export function login(profile, { remember = false, password } = {}) {
    return credentials(profile).then((account) => {
        submitLogin(account.email, password ?? account.password, remember);
        cy.location('pathname', { timeout: 20_000 }).should('eq', '/dashboard');
        cy.get('nav').first().should('be.visible');
    });
}

export function request(method, url, body = undefined) {
    if (method === 'GET') {
        return cy.request({ method, url, headers: { Accept: 'application/json' }, failOnStatusCode: false, followRedirect: false, log: false });
    }
    return cy.getCookie('XSRF-TOKEN', { log: false }).then((cookie) => cy.request({
        method, url, body, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(cookie.value) },
        failOnStatusCode: false, followRedirect: false, log: false,
    }));
}

export function inertia(url, assertions) {
    return cy.request({ url, failOnStatusCode: false, log: false }).then(({ status, body: html }) => {
        expect(status, `Estado de ${url}`).to.eq(200);
        const element = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-page]');
        expect(element, `Página Inertia ${url}`).not.to.be.null;
        return JSON.parse(element.dataset.page);
    }).then(assertions);
}

export const provider = (mode = 'ok') => cy.task('sape:provider', mode, { log: false });
export const auditProvider = () => cy.task('sape:provider-audit', null, { log: false });

export function upload(url, name) {
    return cy.task('sape:file', name, { log: false }).then((base64) => {
        const bytes = Cypress.Buffer.from(base64, 'base64');
        const mime = name.endsWith('.csv') ? 'text/csv' : 'application/octet-stream';
        return cy.getCookie('XSRF-TOKEN', { log: false }).then((cookie) => cy.window({ log: false }).then({ timeout: 45_000 }, async (win) => {
            const form = new win.FormData();
            form.append('archivo_excel', new win.File([bytes], name, { type: mime }));
            const response = await win.fetch(url, { method: 'POST', body: form, headers: {
                Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(cookie.value),
            } });
            const body = response.headers.get('content-type')?.includes('json') ? await response.json() : null;
            return { status: response.status, body, redirected: response.redirected };
        }));
    });
}

export function importFile(name) {
    upload('/admin/importar/revisar', name).its('status').should('eq', 200);
    return upload('/admin/importar', name).then(({ status, redirected }) => {
        expect(status).to.eq(200);
        expect(redirected).to.eq(true);
    });
}

export function signOut() {
    return request('POST', '/logout').then(({ status }) => expect(status).to.eq(302));
}

export function jefeLibro() {
    cy.visit('/panel-jefe');
    button(/Libro de Clases/i).click();
    row(/Lucía/i).should('be.visible');
}

export function asignaturaLibro(curso = /1° Medio A/i) {
    cy.visit('/panel-asignatura');
    button(curso).click();
    cy.get('table').should('be.visible');
}

export function openChat() {
    cy.visit('/panel-asignatura');
    button(/Asistente Inteligente/i).click();
    cy.get('[aria-label*="Escribir consulta pedagógica"]').should('be.visible');
}

export function openInforme(estudiante = /Lucía/i) {
    jefeLibro();
    row(estudiante).contains('button', /Informe IA/i).click();
    dialog().should('be.visible');
}
