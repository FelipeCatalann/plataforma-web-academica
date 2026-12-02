import { draftText, liveInfo } from '../../support/ia-real';
import { button, login, openChat, openInforme, reset } from '../../support/ensayo';

describe('E2E · Comprobación manual con proveedor real y datos sintéticos', () => {
    beforeEach(() => {
        cy.task('sape:live-enabled', null, { log: false }).should('eq', true);
        reset();
    });

    it('E2E-025 recibe una respuesta real del copiloto', () => {
        login('asignatura');
        cy.intercept('POST', '/chat-pedagogico').as('consultaReal');
        openChat();
        cy.get('[aria-label*="Escribir consulta pedagógica"]').type('Propón una actividad breve para practicar fracciones.');
        cy.get('[aria-label="Enviar consulta al Copiloto Pedagógico"]').click();
        cy.wait('@consultaReal', { responseTimeout: 90_000 }).then(({ response }) => {
            expect(response.statusCode).to.eq(200);
            expect(response.body.respuesta?.trim().length).to.be.greaterThan(20);
            expect(response.body.sesion_id).to.be.a('string');
            liveInfo(response.body);
        });
    });

    it('E2E-026 genera un borrador real para revisión humana', () => {
        login('jefe');
        cy.intercept('POST', '/generar-informe-ia').as('informeReal');
        openInforme();
        button(/Generar Informe Pedagógico/i).click();
        cy.wait('@informeReal', { responseTimeout: 90_000 }).then(({ response }) => {
            expect(response.statusCode).to.eq(200);
            expect(response.body.success).to.eq(true);
            expect(response.body.informe?.trim().length).to.be.greaterThan(40);
            expect(response.body.informe).not.to.match(/\[(ALUMNO_1|ESTUDIANTE|RUN|CURSO)\]/);
            draftText().should('be.visible').and('have.value', response.body.informe);
            liveInfo(response.body);
        });
    });
});
