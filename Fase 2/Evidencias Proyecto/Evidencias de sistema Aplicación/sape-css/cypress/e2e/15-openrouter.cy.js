import { button, inertia, login, reset } from '../support/ensayo';

const chat = 'deepseek/deepseek-v4.1-flash-1017';
const informe = 'autor/modelo-informes';
const clave = 'sk-or-clave-ficticia-cypress';

function abrirConfiguracionIA() {
    cy.visit('/configuracion');
    cy.get('nav[aria-label="Secciones de configuración"]').contains('button', /IA, Agentes y Correo/i).click();
    button(/Conexión y Plan/i).click();

    cy.intercept('POST', '/configuracion/probar-ia', (req) => {
        expect(req.body).to.include({ proveedor: 'openrouter', api_key: clave });
        req.reply({
            ok: true,
            models: [
                ...Array.from({ length: 42 }, (_, indice) => `autor/modelo-${indice}`),
                chat,
                informe,
            ],
            message: 'Clave y modelo verificados.',
        });
    }).as('cargarOpenRouter');
    cy.intercept('POST', '/configuracion/ia').as('guardarOpenRouter');
}

function buscarModelo(posicion, consulta, modelo) {
    cy.get('input[placeholder="Ej. DeepSeek"]').eq(posicion).type(consulta);
    button(modelo).click();
}

describe('OpenRouter en Configuración de IA', () => {
    beforeEach(() => reset());

    it('permite buscar y activar un modelo de OpenRouter con clave personal', () => {
        login('asignatura');
        abrirConfiguracionIA();
        button(/Conectar clave personal/i).click();
        button(/^OpenRouter$/i).click();
        cy.get('#hubKeyPersonal').type(clave, { log: false });
        button(/Probar y cargar modelos/i).click();
        cy.wait('@cargarOpenRouter');
        buscarModelo(0, 'deepseek flash', chat);
        cy.get('#hubModelPersonal').should('have.value', chat);
        button(/Guardar y activar en mi cuenta/i).click();
        cy.wait('@guardarOpenRouter').its('response.statusCode').should('eq', 200);

        inertia('/configuracion', ({ props }) => {
            const configuracion = props.configuracionIA;
            const modelo = configuracion.modelos_personalizados.find((entrada) => entrada.model_id === chat);
            expect(modelo.proveedor).to.eq('openrouter');
            expect(configuracion.modelo_activo_id).to.eq(modelo.id);
        });
    });

    it('permite elegir modelos distintos para chat e informes del colegio', () => {
        login('director');
        abrirConfiguracionIA();
        button(/Ver otros proveedores/i).click();
        button(/OpenRouter · Prepago/i).click();
        cy.get('#hubApiKeyInst').type(clave, { log: false });
        button(/Probar y cargar modelos/i).click();
        cy.wait('@cargarOpenRouter');
        buscarModelo(0, 'deepseek flash', chat);
        button(/Opciones avanzadas \(modelo informes/i).click();
        buscarModelo(1, 'modelo-informes', informe);
        cy.get('#hubModeloChatInst').should('have.value', chat);
        cy.get('#hubModeloInformes').should('have.value', informe);
        button(/Guardar y activar para el colegio/i).click();
        cy.wait('@guardarOpenRouter').its('response.statusCode').should('eq', 200);

        inertia('/configuracion', ({ props }) => {
            expect(props.configuracionInstitucional).to.include({
                proveedor: 'openrouter',
                modelo_chat: chat,
                modelo_informes: informe,
            });
        });
    });
});
