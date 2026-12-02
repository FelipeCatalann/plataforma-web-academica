import { login, reset } from '../support/ensayo.js';

function selectWorkbook(format) {
    cy.task('sape:planilla', format, { log: false }).then((base64) => {
        cy.get('input[type="file"]').selectFile({
            contents: Cypress.Buffer.from(base64, 'base64'),
            fileName: `nomina-ensayo.${format}`,
        });
    });
}

function reviewWorkbook() {
    cy.contains('button', 'Revisar planilla').click();
    return cy.get('[aria-label="Resumen de la planilla"]', { timeout: 20_000 });
}

describe('Importación de nómina y calificaciones', () => {
    beforeEach(() => {
        reset();
        login('director');
        cy.visit('/admin/importar');
    });

    for (const format of ['xlsx', 'xls']) {
        it(`revisa sin guardar y confirma una planilla .${format}`, () => {
            selectWorkbook(format);
            reviewWorkbook().should('contain.text', 'Crear curso').and('contain.text', '4 de nómina');
            cy.task('sape:conteos').should('include', { cursos: 0, matriculas: 0, calificaciones: 0 });

            cy.contains('button', 'Confirmar importación').click();
            cy.contains('El archivo ha sido procesado e importado exitosamente.', { timeout: 20_000 }).should('be.visible');
            cy.task('sape:conteos').then(({ cursos, matriculas, calificaciones }) => {
                expect(cursos).to.eq(1);
                expect(matriculas).to.eq(4);
                expect(calificaciones).to.be.greaterThan(0);
            });
        });
    }

    it('CYP-IMP-007 vuelve a revisar una planilla idéntica sin duplicar los datos', () => {
        selectWorkbook('xlsx');
        reviewWorkbook().should('contain.text', 'Crear curso');
        cy.contains('button', 'Confirmar importación').click();
        cy.contains('El archivo ha sido procesado e importado exitosamente.', { timeout: 20_000 }).should('be.visible');

        cy.task('sape:conteos').then((original) => {
            cy.reload();
            selectWorkbook('xlsx');
            reviewWorkbook().should('contain.text', 'Ya importado');
            cy.contains('button', 'Confirmar importación').click();
            cy.contains('No se duplicaron registros.', { timeout: 20_000 }).should('be.visible');
            cy.task('sape:conteos').should('deep.equal', original);
        });
    });

    it('CYP-IMP-004 rechaza el CSV y conserva la base sin datos importados', () => {
        cy.intercept('POST', '/admin/importar/revisar').as('revision');
        cy.get('input[type="file"]').selectFile({
            contents: Cypress.Buffer.from('curso,nombre\n1A,Ensayo'),
            fileName: 'invalida.csv',
            mimeType: 'text/csv',
        });
        cy.contains('button', 'Revisar planilla').click();

        cy.wait('@revision').its('response.statusCode').should('eq', 422);
        cy.contains('button', 'Confirmar importación').should('not.exist');
        cy.task('sape:conteos').should('include', { cursos: 0, matriculas: 0, calificaciones: 0 });
    });
});
