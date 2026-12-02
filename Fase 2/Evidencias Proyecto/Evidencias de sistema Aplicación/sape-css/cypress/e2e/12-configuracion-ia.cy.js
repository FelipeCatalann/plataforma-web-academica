import { auditProvider, button, inertia, login, provider, request, reset, signOut } from '../support/ensayo';

const model = 'llama-3.3-70b-versatile';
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
        button(/Probar conexión/i).should('be.visible');
        button(/Guardar.*plan institucional/i).should('not.exist');
        configIA('guardar_institucional').its('status').should('eq', 403);
    });

    it('CYP-CFG-001 guarda preferencias y las aplica al modelo elegido', () => {
        login('asignatura');
        inertia('/configuracion', ({ props }) => {
            const selected = props.configuracionIA.modelos_sistema.find((entry) => entry.model_id === 'openai/gpt-oss-20b');
            expect(selected).to.exist;
            configIA('actualizar_preferencias', {
                modelo_activo_id: selected.id, modelo_chat_id: selected.id, tono_ia: 'cercano_familia', extension_ia: 'breve',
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
        const plan = {
            plan_activo: 'gratuito_groq', proveedor: 'groq', modelo_chat: model, modelo_informes: model,
            permitir_clave_personal_docentes: false,
        };
        login('director');
        configIA('guardar_institucional', plan).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.configuracionInstitucional).to.include({ plan_activo: 'gratuito_groq' });
        });
        signOut();
        login('asignatura');
        configIA('guardar_institucional', plan).its('status').should('eq', 403);
    });

    it('CYP-CFG-003 añade, activa y elimina un modelo personal de ensayo', () => {
        login('asignatura');
        configIA('agregar_modelo', {
            proveedor: 'groq', model_id: model, nombre: 'Modelo de ensayo', activar_inmediatamente: true,
            api_key: 'FICTICIA-ENSAYO-SIN-ACCESO',
        }).then(({ status, body }) => {
            expect(status).to.eq(200);
            const added = body.configuracionIA.modelos_personalizados[0];
            expect(added.nombre).to.eq('Modelo de ensayo');
            expect(body.configuracionIA.modelo_activo_id).to.eq(added.id);
            configIA('eliminar_modelo', { modelo_id: added.id }).then(({ status: removed, body: result }) => {
                expect(removed).to.eq(200);
                expect(result.configuracionIA.modelos_personalizados).to.be.empty;
                expect(result.configuracionIA.modelo_activo_id).not.to.eq(added.id);
            });
        });
    });

    it('CYP-CFG-004 muestra en pantalla una conexión exitosa y una fallida', () => {
        login('asignatura');
        openIA();
        cy.intercept('POST', '/configuracion/probar-ia').as('probar');
        button(/^Probar conexión$/i).click();
        cy.wait('@probar').its('response.body.ok').should('eq', true);
        provider('500');
        button(/^Probar conexión$/i).should('be.enabled').click();
        cy.wait('@probar').then(({ response }) => {
            expect(response.statusCode).to.eq(502);
            expect(response.body.ok).to.eq(false);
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
        connection().its('body.ok').should('eq', false);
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
