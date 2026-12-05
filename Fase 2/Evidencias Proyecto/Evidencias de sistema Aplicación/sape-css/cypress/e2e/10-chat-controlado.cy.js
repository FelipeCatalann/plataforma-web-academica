import { auditProvider, button, login, openChat, provider, request, reset, signOut, state } from '../support/ensayo';

const chat = (curso_id, mensaje = 'Sugiere un seguimiento pedagógico para el curso.', sesion_id) =>
    request('POST', '/chat-pedagogico', { curso_id, mensaje, sesion_id });

const history = (course) => request('GET', '/chat-pedagogico/sesiones?curso_id=' + course);
const input = () => cy.get('[aria-label*="Escribir consulta pedagógica"]');
const send = () => cy.get('[aria-label="Enviar consulta al Copiloto Pedagógico"]');

describe('E2E · Copiloto pedagógico con proveedor controlado', () => {
    let academic;
    beforeEach(() => {
        reset().then((fixture) => { academic = fixture.academic; });
        provider();
    });

    it('E2E-024 abre el asistente desde el panel de asignatura', () => {
        login('asignatura');
        openChat();
        input().should('be.enabled');
    });

    it('CYP-CHA-001 anonimiza identidades y restaura el nombre en la respuesta', () => {
        login('asignatura');
        chat(academic.courses['1MA'], 'Revisa a Lucía Ensayo SAPE y contacto-lucia@sape-e2e.test.').then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.respuesta).to.match(/Lucía/i);
            expect(body.respuesta).not.to.include('[ALUMNO_1]');
            expect(body.sesion_id).to.be.a('string');
        });
        auditProvider().then((rows) => {
            expect(rows).not.to.be.empty;
            expect(rows.every((entry) => entry.private_identity === false)).to.eq(true);
        });
    });

    it('CYP-CHA-002 ejecuta una herramienta autorizada y guarda el historial', () => {
        login('asignatura');
        provider('tools');
        chat(academic.courses['1MA']).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.herramientas_usadas).to.include('Estudiantes en riesgo');
        });
        auditProvider().then((rows) => {
            expect(rows.some((entry) => entry.tool_response)).to.eq(true);
            expect(rows.every((entry) => !entry.private_identity)).to.eq(true);
        });
        state('counts').its('mensaje_chats').should('eq', 2);
    });

    it('CYP-CHA-003 limita curso y herramientas al alcance del docente', () => {
        login('jefe');
        provider('foreign-tool');
        chat(academic.courses['1MB']).its('status').should('eq', 403);
        auditProvider().should('deep.equal', []);
        chat(academic.courses['1MA']).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.respuesta).not.to.match(/Emilia/i);
        });
        auditProvider().then((rows) => {
            expect(rows.some((entry) => entry.tool_denied)).to.eq(true);
            expect(rows.every((entry) => !entry.private_identity)).to.eq(true);
        });
    });

    const responses = { empty: 502, truncated: 502, 'without-tools': 200, '429': 429, '500': 502, disconnect: 503 };
    for (const [mode, code] of Object.entries(responses)) {
        it('CYP-CHA-004 controla la respuesta del proveedor ' + mode, () => {
            login('asignatura');
            provider(mode);
            chat(academic.courses['1MA']).then(({ status, body }) => {
                expect(status).to.eq(code);
                expect(body.respuesta).to.be.a('string').and.not.be.empty;
            });
            state('counts').its('mensaje_chats').should('eq', code === 200 ? 2 : 0);
        });
    }

    it('CYP-CHA-005 aplica el limitador real de diez consultas por minuto', () => {
        login('asignatura');
        cy.then(() => {
            for (let index = 0; index < 10; index++) chat(academic.courses['1MA']).its('status').should('eq', 200);
            chat(academic.courses['1MA']).its('status').should('eq', 429);
        });
        auditProvider().should('have.length', 10);
    });

    it('CYP-CHA-006 conserva la sesión de su dueño y rechaza una sesión ajena', () => {
        login('asignatura');
        chat(academic.courses['1MA']).then(({ status, body }) => {
            expect(status).to.eq(200);
            const id = body.sesion_id;
            chat(academic.courses['1MA'], 'Amplía el plan anterior.', id).then(({ status: next, body: continuation }) => {
                expect(next).to.eq(200);
                expect(continuation.sesion_id).to.eq(id);
            });
            history(academic.courses['1MA']).its('body.sesiones.0.mensajes').should('have.length', 4);
            chat(academic.courses['1MB'], 'Continuación en otro curso.', id).its('status').should('eq', 404);
            signOut();
            login('dual');
            chat(academic.courses['1MA'], 'Continúa el chat previo.', id).its('status').should('eq', 404);
        });
    });

    it('CYP-CHA-007 permite copiar, regenerar, iniciar y eliminar conversaciones', () => {
        login('asignatura');
        cy.intercept('POST', '/chat-pedagogico').as('consulta');
        openChat();
        cy.window().then((win) => cy.stub(win.navigator.clipboard, 'writeText').resolves().as('clipboard'));
        input().type('Revisemos el progreso del curso.');
        send().click();
        cy.wait('@consulta').its('response.statusCode').should('eq', 200);
        cy.contains(/apoyo focalizado/i).should('be.visible');
        button(/^Copiar$/i).last().click();
        cy.get('@clipboard').should('have.been.calledOnce').its('firstCall.args.0').should('include', 'apoyo focalizado');
        button(/Regenerar/i).click();
        cy.wait('@consulta').its('response.statusCode').should('eq', 200);
        history(academic.courses['1MA']).its('body.sesiones.0').then(({ id, mensajes }) => {
            expect(mensajes).to.have.length(4);
            button(/Nuevo chat/i).click();
            input().should('have.value', '');
            request('DELETE', '/chat-pedagogico/sesiones/' + id).its('status').should('eq', 200);
            history(academic.courses['1MA']).its('body.sesiones').should('be.empty');
        });
    });

    it('CYP-CHA-008 Detener permite volver a escribir durante una respuesta lenta', () => {
        login('asignatura');
        provider('slow');
        openChat();
        input().type('Sugiere actividades de seguimiento.');
        send().click();
        button(/Detener/i).should('be.visible').click();
        button(/Detener/i).should('not.exist');
        input().should('be.enabled');
    });

    it('CYP-CHA-009 conserva diez mensajes y resume el inicio al continuar un chat largo', () => {
        login('asignatura');
        provider('chat-memory');
        cy.intercept('POST', '/chat-pedagogico').as('consulta');
        openChat();

        let sesionId;
        for (let turno = 1; turno <= 6; turno++) {
            const acuerdo = 'Acuerdo de memoria ' + turno;
            input().should('be.enabled').type(acuerdo);
            send().click();
            cy.wait('@consulta').then(({ response }) => {
                expect(response.statusCode, 'estado HTTP del turno ' + turno).to.eq(200);
                expect(response.body.sesion_id, 'sesión del turno ' + turno).to.be.a('string').and.not.be.empty;
                sesionId ??= response.body.sesion_id;
                expect(response.body.sesion_id, 'continuidad de la sesión').to.eq(sesionId);
            });
        }

        cy.intercept('GET', '/chat-pedagogico/sesiones*').as('historial');
        cy.reload();
        button(/Asistente Inteligente/i).click();
        cy.wait('@historial').then(({ response }) => {
            expect(response.statusCode, 'estado HTTP al recargar').to.eq(200);
            const [sesion] = response.body.sesiones;
            expect(sesion?.id, 'sesión restaurada').to.eq(sesionId);
            expect(sesion.mensajes, 'mensajes antes de continuar').to.have.length(12);
            expect(sesion.mensajes[0].content, 'primer mensaje del historial').to.eq('Acuerdo de memoria 1');
        });
        cy.contains('Acuerdo de memoria 1').should('exist');
        input().should('be.enabled').type('Recupera el primer acuerdo.');
        send().click();
        const respuestaEsperada = 'El primer acuerdo sigue disponible en el resumen.';
        cy.wait('@consulta').then(({ request, response }) => {
            expect(request.body.sesion_id, 'sesión enviada al continuar').to.eq(sesionId);
            expect(response.statusCode, 'estado HTTP al continuar').to.eq(200);
            expect(response.body.respuesta, 'respuesta del proveedor controlado').to.eq(respuestaEsperada);
        });
        cy.contains(respuestaEsperada).scrollIntoView().should('be.visible');
        auditProvider().then((rows) => {
            expect(rows[rows.length - 1].memory).to.deep.equal({
                recent_count: 10,
                recent_markers: [2, 3, 4, 5, 6],
                first_in_summary: true,
            });
        });
        history(academic.courses['1MA']).its('body.sesiones.0.mensajes').should('have.length', 14);
    });

    const outputFailures = [
        { mode: 'empty', reason: 'respuesta_vacia', message: /devolvió una respuesta sin texto/i },
        { mode: 'truncated', reason: 'respuesta_incompleta', message: /interrumpió la respuesta antes de terminarla/i },
    ];

    for (const { mode, reason, message } of outputFailures) {
        it('CYP-CHA-010 el chat recupera automáticamente una respuesta ' + mode, () => {
            login('asignatura');
            provider('recover-' + mode);
            cy.intercept('POST', '/chat-pedagogico').as('consulta');
            openChat();
            input().type('Sugiere una actividad para el curso.');
            send().click();
            cy.wait('@consulta').its('response.statusCode').should('eq', 200);
            cy.contains('Respuesta recuperada tras el reintento.').should('be.visible');
            cy.contains('[role="alert"]', /No fue posible procesar la consulta/).should('not.exist');
            auditProvider().then((rows) => {
                expect(rows.map((entry) => entry.finish)).to.deep.equal([mode === 'empty' ? 'empty' : 'length', 'stop']);
                expect(rows.every((entry) => !entry.output_cap)).to.eq(true);
            });
            state('counts').its('mensaje_chats').should('eq', 2);
        });

        it('CYP-CHA-011 informa el motivo y permite reintentar en la misma sesión tras una respuesta ' + mode, () => {
            login('asignatura');
            cy.intercept('POST', '/chat-pedagogico').as('consulta');
            openChat();
            input().type('Sugiere una actividad para el curso.');
            send().click();
            cy.wait('@consulta').its('response.body.sesion_id').as('sesion');

            provider(mode);
            input().type('Amplía la actividad.');
            send().click();
            cy.wait('@consulta').then(({ response }) => {
                expect(response.statusCode).to.eq(502);
                expect(response.body.motivo).to.eq(reason);
            });
            cy.contains('[role="alert"]', message).should('be.visible');
            auditProvider().should('have.length', 2);
            state('counts').its('mensaje_chats').should('eq', 2);

            provider();
            button(/Reintentar consulta/i).click();
            cy.wait('@consulta').then(({ response }) => {
                expect(response.statusCode).to.eq(200);
                cy.get('@sesion').should('eq', response.body.sesion_id);
            });
            cy.contains('[role="alert"]', message).should('not.exist');
            history(academic.courses['1MA']).its('body.sesiones.0.mensajes').should('have.length', 4);
        });
    }
});
