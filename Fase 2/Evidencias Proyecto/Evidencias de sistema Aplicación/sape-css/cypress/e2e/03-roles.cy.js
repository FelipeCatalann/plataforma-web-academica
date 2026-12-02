import { login, reset } from '../support/ensayo.js';

function routeStatus(path, expectedStatus) {
    return cy.request({
        url: path,
        headers: { Accept: 'application/json' },
        failOnStatusCode: false,
        followRedirect: false,
    }).its('status').should('eq', expectedStatus);
}

describe('Acceso según el rol', () => {
    beforeEach(reset);

    it('E2E-014 una cuenta de asignatura no accede a Dirección ni a importación', () => {
        login('asignatura');
        cy.contains('a', 'Mis Asignaturas').should('be.visible');
        routeStatus('/panel-asignatura', 200);
        routeStatus('/panel-director', 403);
        routeStatus('/admin/importar', 403);
    });

    it('E2E-013 un docente con ambos roles accede a los dos paneles', () => {
        login('dual');
        cy.contains('a', 'Mi Jefatura').should('be.visible');
        cy.contains('a', 'Mis Asignaturas').should('be.visible');
        routeStatus('/panel-jefe', 200);
        routeStatus('/panel-asignatura', 200);
    });

    it('CYP-ROL-002 un docente de asignatura no accede a Jefatura', () => {
        login('asignatura');
        routeStatus('/panel-jefe', 403);
        cy.visit('/panel-jefe', { failOnStatusCode: false });
        cy.contains('h1', 'Acceso restringido').should('be.visible');
    });

    it('una cuenta sin rol conserva su perfil y no accede a los paneles', () => {
        login('sin_rol');
        routeStatus('/profile', 200);
        routeStatus('/panel-director', 403);
        routeStatus('/panel-jefe', 403);
        routeStatus('/panel-asignatura', 403);
    });
});
