import { login, provider, request, reset } from '../support/ensayo.js';

describe('Flujos de IA con el proveedor simulado', () => {
    let academic;
    beforeEach(() => {
        reset().then((fixture) => { academic = fixture.academic; });
        provider();
        login('jefe');
    });

    it('el chat entrega la respuesta simulada y conserva su sesión', () => {
        cy.then(() => {
            const cursoId = academic.courses['1MA'];
            const mensaje = 'Sugiere una actividad de refuerzo.';
            request('POST', '/chat-pedagogico', { curso_id: cursoId, mensaje }).then(({ status, body }) => {
                expect(status).to.eq(200);
                expect(body.respuesta).to.contain('Revisa Matemática');

                request('GET', `/chat-pedagogico/sesiones?curso_id=${cursoId}`).then((history) => {
                    expect(history.status).to.eq(200);
                    expect(history.body.sesiones.map(({ id }) => id)).to.include(body.sesion_id);
                });
            });
        });
    });

    it('el informe de ensayo restaura el nombre del estudiante', () => {
        cy.then(() => {
            request('POST', '/generar-informe-ia', {
                curso_id: academic.courses['1MA'],
                estudiante_id: academic.students.lucia,
                destinatario: 'Apoderado',
            }).then(({ status, body }) => {
                expect(status).to.eq(200);
                expect(body.success).to.eq(true);
                expect(body.informe).to.contain('Lucía');
                expect(body.informe).not.to.contain('[ESTUDIANTE]');
            });
        });
    });

    it('el chat devuelve un error de validación para una consulta vacía', () => {
        cy.then(() => {
            request('POST', '/chat-pedagogico', { curso_id: academic.courses['1MA'], mensaje: '' }).then(({ status, body }) => {
                expect(status).to.eq(422);
                expect(body.errors.mensaje).to.be.an('array').and.not.be.empty;
            });
        });
    });
});
