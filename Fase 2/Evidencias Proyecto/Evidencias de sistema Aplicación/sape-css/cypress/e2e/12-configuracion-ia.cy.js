import { auditProvider, button, inertia, login, provider, request, reset, signOut } from '../support/ensayo';

const model = 'openai/gpt-oss-120b';
const configIA = (accion, fields = {}) => request('POST', '/configuracion/ia', { accion, ...fields });
const connection = () => request('POST', '/configuracion/probar-ia', { verificar_respuesta: true });
const openIA = () => {
    cy.visit('/configuracion');
    cy.get('nav[aria-label="Secciones de configuración"]').contains('button', /IA, Agentes y Correo/i).click();
    button(/Conexión y Plan/i).click();
};

function chat(course) {
    return request('POST', '/chat-pedagogico', { curso_id: course, mensaje: 'Sugiere una actividad de seguimiento.' });
}

describe('E2E · Configuración de IA con proveedor controlado', () => {
    let academic;
    beforeEach(() => {
        reset().then((fixture) => { academic = fixture.academic; });
        provider();
    });

    it('E2E-015 el docente puede abrir configuración y no puede administrar el plan institucional', () => {
        login('asignatura');
        openIA();
        cy.contains(/Modelo del colegio/i).should('be.visible');
        button(/Guardar clave|Guardar modelo/i).should('not.exist');
        configIA('guardar_institucional').its('status').should('eq', 403);
    });

    it('CYP-CFG-001 guarda preferencias y las aplica al modelo del colegio', () => {
        login('asignatura');
        inertia('/configuracion', ({ props }) => {
            const selected = props.configuracionIA.modelos_sistema.find((entry) => entry.model_id === model);
            expect(selected).to.exist;
            configIA('actualizar_preferencias', {
                tono_ia: 'cercano_familia', extension_ia: 'breve',
            }).its('status').should('eq', 200);
            cy.visit('/configuracion');
            cy.reload();
            inertia('/configuracion', ({ props: current }) => {
                expect(current.configuracionIA).to.include({ modelo_chat_id: selected.id, tono_ia: 'cercano_familia', extension_ia: 'breve' });
            });
            chat(academic.courses['1MA']).then(({ status, body }) => {
                expect(status).to.eq(200);
                expect(body.modelo).to.eq(selected.model_id);
            });
        });
    });

    it('CYP-CFG-002 guarda el plan institucional como director y rechaza la misma acción como docente', () => {
        const plan = { api_key: 'sk-or-institucional-cypress' };
        login('director');
        configIA('guardar_institucional', plan).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.configuracionInstitucional).to.include({ plan_activo: 'pago_openrouter' });
        });
        signOut();
        login('asignatura');
        configIA('guardar_institucional', plan).its('status').should('eq', 403);
    });

    it('CYP-CFG-003 impide activar un modelo con clave personal', () => {
        login('asignatura');
        configIA('agregar_modelo', {
            api_key: 'FICTICIA-ENSAYO-SIN-ACCESO',
        }).its('status').should('eq', 403);
        inertia('/configuracion', ({ props }) => {
            expect(props.configuracionIA.modelos_personalizados).to.be.empty;
            expect(props.configuracionIA.modelo_activo_id).to.eq('institucional');
        });
    });

    it('CYP-CFG-004 informa una conexión exitosa y una fallida', () => {
        login('director');
        connection().its('body.ok').should('eq', true);
        provider('500');
        connection().then(({ status, body }) => {
            expect(status).to.eq(502);
            expect(body.ok).to.eq(false);
        });
    });

    it('CYP-CFG-006 registra consumo y trata la indisponibilidad al consultar cuota', () => {
        login('asignatura');
        configIA('consultar_cuota').then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.ok).to.eq(true);
        });
        inertia('/configuracion', ({ props }) => {
            expect(props.configuracionIA.metricas_consumo).to.include({ total_consultas: 1, total_tokens: 110 });
        });
        chat(academic.courses['1MA']).its('status').should('eq', 200);
        inertia('/configuracion', ({ props }) => {
            expect(props.configuracionIA.metricas_consumo).to.include({ total_consultas: 2, total_tokens: 220 });
        });
        provider('429');
        configIA('consultar_cuota').its('status').should('eq', 502);
        auditProvider().should('have.length', 1);
        connection().its('status').should('eq', 403);
    });

    it('CYP-CFG-006 explica cuando la instalación de ensayo no tiene una clave', () => {
        login('asignatura');
        provider('no-key');
        configIA('consultar_cuota').then(({ status, body }) => {
            expect(status).to.eq(422);
            expect(body.message).to.match(/No hay API Key/i);
        });
        auditProvider().should('deep.equal', []);
    });
});
