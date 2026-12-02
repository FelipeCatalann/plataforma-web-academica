import { login, reset } from '../support/ensayo.js';

describe('Paneles docentes con un curso de ensayo', () => {
    beforeEach(reset);

    it('E2E-016 Jefatura muestra la matrícula vigente y omite la retirada', () => {
        cy.task('sape:academico').then(({ nombre, retirado }) => {
            login('jefe');
            cy.visit('/panel-jefe');
            cy.get('nav[aria-label="Vistas de Jefatura"]').contains('button', 'Libro de Clases').click();

            cy.contains('tr', nombre).should('be.visible');
            cy.contains('tr', retirado).should('not.exist');
        });
    });

    it('CYP-PAN-002 limpiar la búsqueda recupera la nómina', () => {
        cy.task('sape:academico').then(({ nombre }) => {
            login('jefe');
            cy.visit('/panel-jefe');
            cy.get('nav[aria-label="Vistas de Jefatura"]').contains('button', 'Libro de Clases').click();

            cy.get('[aria-label="Buscar estudiante por nombre o RUT"]').type('Sin coincidencias de ensayo');
            cy.contains('No se encontraron estudiantes con el filtro o búsqueda aplicada.').should('be.visible');
            cy.get('button[aria-label="Limpiar búsqueda"]').click();
            cy.contains('tr', nombre).should('be.visible');
        });
    });

    it('E2E-022 Asignatura permite abrir la nómina de su curso', () => {
        cy.task('sape:academico').then(({ curso, nombre }) => {
            login('asignatura');
            cy.visit('/panel-asignatura');
            cy.get('nav[aria-label="Tus Cursos Asignados"]').contains('button', curso).click();

            cy.contains('tr', nombre).should('be.visible');
        });
    });
});
