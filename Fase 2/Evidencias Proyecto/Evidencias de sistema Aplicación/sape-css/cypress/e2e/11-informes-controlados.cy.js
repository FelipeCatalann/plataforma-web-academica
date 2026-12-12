import { auditProvider, button, dialog, jefeLibro, login, openInforme, provider, request, reset, row } from '../support/ensayo';

const draft = () => cy.get('[aria-label="Texto editable del informe pedagógico"]');
const generate = () => button(/Generar Informe Pedagógico/i);
const reviewed = 'Borrador revisado. Mantener el seguimiento de Matemática.';

function generateInModal() {
    cy.intercept('POST', '/generar-informe-ia').as('informe');
    openInforme();
    generate().click();
    cy.wait('@informe').its('response.statusCode').should('eq', 200);
    draft().should('be.visible');
}

describe('E2E · Informes pedagógicos con proveedor controlado', () => {
    let academic;
    beforeEach(() => {
        reset().then((fixture) => { academic = fixture.academic; });
        provider();
    });

    function informe(changes = {}) {
        return request('POST', '/generar-informe-ia', {
            estudiante_id: academic.students.lucia, curso_id: academic.courses['1MA'],
            destinatario: 'Apoderado', ...changes,
        });
    }

    it('E2E-020 abre el informe de la ficha del estudiante correcto', () => {
        login('jefe');
        jefeLibro();
        row(/Lucía/i).contains('button', /Ver Notas/i).click();
        button(/^Informe IA$/i).click();
        dialog().should('contain.text', 'Lucía');
        generate().should('be.enabled');
        auditProvider().should('deep.equal', []);
    });

    it('CYP-INF-001 genera un borrador y restaura la identidad en el curso autorizado', () => {
        login('jefe');
        generateInModal();
        draft().invoke('val').should('match', /Lucía.*Matemática/i);
        auditProvider().then((rows) => {
            expect(rows).not.to.be.empty;
            expect(rows.every((entry) => !entry.private_identity)).to.eq(true);
        });
    });

    it('CYP-INF-002 acepta variantes de destinatario y limita las observaciones a 500 caracteres', () => {
        login('jefe');
        cy.then(() => {
            informe({ palabras_clave: '' }).its('status').should('eq', 200);
            informe({ destinatario: 'Unidad Técnico Pedagógica (UTP)', palabras_clave: 'a'.repeat(500) }).its('status').should('eq', 200);
            informe({ palabras_clave: 'a'.repeat(501) }).then(({ status, body }) => {
                expect(status).to.eq(422);
                expect(body.errors).to.have.property('palabras_clave');
            });
        });
        openInforme();
        dialog().find('textarea[maxlength="500"]').should('be.visible');
    });

    it('CYP-INF-003 copia el borrador editado y recupera el original sin regenerarlo', () => {
        login('jefe');
        generateInModal();
        cy.window().then((win) => cy.stub(win.navigator.clipboard, 'writeText').resolves().as('copy'));
        draft().invoke('val').then((original) => {
            draft().type('{selectall}' + reviewed);
            button(/Copiar informe/i).click();
            cy.get('@copy').should('have.been.calledWithExactly', reviewed);
            button(/Restaurar original IA/i).click();
            draft().should('have.value', original);
        });
        auditProvider().should('have.length', 1);
    });

    it('CYP-INF-004 prepara Gmail con el texto revisado y el destinatario elegido', () => {
        login('jefe');
        generateInModal();
        cy.window().then((win) => cy.stub(win, 'open').as('external'));
        draft().type('{selectall}' + reviewed);
        cy.get('#informe-gmail-para').clear();
        cy.get('#informe-gmail-para').type('contacto-lucia@sape-e2e.test');
        cy.get('#informe-gmail-asunto').clear();
        cy.get('#informe-gmail-asunto').type('Seguimiento de Matemática');
        dialog().contains('button', /Gmail/i).last().click();
        dialog().contains('a', /Abrir Gmail ahora/i).should('be.visible').invoke('attr', 'href').then((href) => {
            const url = new URL(href);
            expect(url.hostname).to.eq('accounts.google.com');
            expect(url.pathname).to.eq('/AccountChooser');
            expect(url.searchParams.get('service')).to.eq('mail');
            const destino = new URL(url.searchParams.get('continue'));
            expect(destino.hostname).to.eq('mail.google.com');
            expect(destino.searchParams.get('to')).to.eq('contacto-lucia@sape-e2e.test');
            expect(destino.searchParams.get('su')).to.eq('Seguimiento de Matemática');
            expect(destino.searchParams.get('body')).to.include(reviewed);
        });
    });

    for (const [mode, code] of Object.entries({ '429': 429, empty: 502, '500': 502, disconnect: 503 })) {
        it('CYP-INF-005 muestra un error recuperable del proveedor ' + mode, () => {
            login('jefe');
            provider(mode);
            cy.intercept('POST', '/generar-informe-ia').as('informe');
            openInforme();
            generate().click();
            cy.wait('@informe').then(({ response }) => {
                expect(response.statusCode).to.eq(code);
                expect(response.body.error).to.be.a('string').and.not.be.empty;
            });
            generate().should('be.enabled');
            dialog().find('[aria-label="Cerrar modal de informe IA"]').click();
            draft().should('not.exist');
        });
    }

    it('CYP-INF-005 protege la generación en curso y permite cerrar al terminar', () => {
        login('jefe');
        provider('slow');
        cy.intercept('POST', '/generar-informe-ia').as('informeLento');
        openInforme();
        generate().click();
        dialog().find('[aria-label="Cerrar modal de informe IA"]').should('be.disabled');
        cy.wait('@informeLento').its('response.statusCode').should('eq', 200);
        dialog().find('[aria-label="Cerrar modal de informe IA"]').should('be.enabled').click();
        cy.get('[aria-label="Cerrar modal de informe IA"]').should('not.exist');
    });

    it('CYP-INF-006 bloquea un informe de un estudiante y curso fuera del alcance', () => {
        login('jefe');
        cy.then(() => informe({ estudiante_id: academic.students.emilia, curso_id: academic.courses['1MB'] })).its('status').should('eq', 403);
        auditProvider().should('deep.equal', []);
    });
});
