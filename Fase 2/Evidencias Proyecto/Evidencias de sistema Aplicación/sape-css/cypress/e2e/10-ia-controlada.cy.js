import { login, reset } from '../support/ensayo.js';

function requestJson(method, url, body) {
    return cy.getCookie('XSRF-TOKEN', { log: false }).then((cookie) => cy.request({
        method,
        url,
        body,
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(cookie.value) },
        failOnStatusCode: false,
        log: false,
    }));
}

describe('Flujos de IA con el proveedor simulado', () => {
    beforeEach(() => {
        reset();
        cy.task('sape:ia', null, { log: false }).should('eq', true);
        login('jefe');
    });

    it('el chat entrega la respuesta simulada y conserva su sesión', () => {
        cy.task('sape:academico').then(({ cursoId }) => {
            const mensaje = 'Sugiere una actividad de refuerzo.';
            requestJson('POST', '/chat-pedagogico', { curso_id: cursoId, mensaje }).then(({ status, body }) => {
                expect(status).to.eq(200);
                expect(body.respuesta).to.contain('Respuesta pedagógica de ensayo.');

                requestJson('GET', `/chat-pedagogico/sesiones?curso_id=${cursoId}`).then((history) => {
                    expect(history.status).to.eq(200);
                    expect(history.body.sesiones.map(({ id }) => id)).to.include(body.sesion_id);
                });
            });
        });
    });

    it('el informe de ensayo restaura el nombre del estudiante', () => {
        cy.task('sape:academico').then(({ cursoId, estudianteId, nombre }) => {
            requestJson('POST', '/generar-informe-ia', {
                curso_id: cursoId,
                estudiante_id: estudianteId,
                destinatario: 'Apoderado',
            }).then(({ status, body }) => {
                expect(status).to.eq(200);
                expect(body.success).to.eq(true);
                expect(body.informe).to.contain(nombre);
                expect(body.informe).not.to.contain('[ESTUDIANTE]');
            });
        });
    });

    it('el chat devuelve un error de validación para una consulta vacía', () => {
        cy.task('sape:academico').then(({ cursoId }) => {
            requestJson('POST', '/chat-pedagogico', { curso_id: cursoId, mensaje: '' }).then(({ status, body }) => {
                expect(status).to.eq(422);
                expect(body.errors.mensaje).to.be.an('array').and.not.be.empty;
            });
        });
    });
});
