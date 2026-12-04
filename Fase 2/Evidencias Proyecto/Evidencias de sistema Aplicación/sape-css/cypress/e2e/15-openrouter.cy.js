import { button, inertia, login, openChat, provider, request, reset, signOut } from '../support/ensayo';

const modelo = 'deepseek/deepseek-v4.1-flash-1017';
const clave = 'sk-or-clave-ficticia-cypress';
const rutaCatalogo = '/configuracion/ia/catalogo';

function abrirConfiguracionIA() {
    cy.visit('/configuracion');
    cy.get('nav[aria-label="Secciones de configuración"]').contains('button', /IA, Agentes y Correo/i).click();
    button(/Conexión y Plan/i).click();
}

function prepararClaveInstitucional() {
    return request('POST', '/configuracion/ia', {
        accion: 'guardar_institucional',
        api_key: clave,
    }).its('status').should('eq', 200);
}

describe('Modelo de IA del colegio', () => {
    beforeEach(() => {
        reset();
        provider('no-key');
    });

    it('Dirección conecta una clave y elige un modelo con el gasto a la vista', () => {
        login('director');
        abrirConfiguracionIA();
        cy.contains('label', /^Clave API$/i).invoke('attr', 'for').then((id) => {
            cy.get(`#${id}`).type(clave, { log: false });
        });
        cy.intercept('POST', '/configuracion/ia').as('guardarIA');
        button(/^Guardar clave$/i).click();
        cy.wait('@guardarIA').then(({ request, response }) => {
            expect(request.body).to.have.keys('accion', 'api_key');
            expect(response.statusCode).to.eq(200);
        });

        cy.contains(/Costo estimado por 100 consultas/i).should('be.visible');
        cy.contains('label', /Uso diario/i).should('be.visible');
        cy.contains('label', /GPT-OSS 120B/i).find('img:visible').should(($icono) => {
            expect($icono[0].naturalWidth).to.be.greaterThan(0);
        });
        cy.contains('label', /Equilibrado/i).should('contain.text', 'GLM 5.3 Flash');
        cy.contains('label', /Análisis detallado/i)
            .should('contain.text', 'DeepSeek V4.1 Flash 1017')
            .should('contain.text', 'Bajo')
            .and('contain.text', 'US$0,056')
            .click();
        cy.contains(/^Clave guardada\.$/).should('not.exist');
        cy.get('section[aria-labelledby="modelo-ia-institucional"]')
            .scrollIntoView({ offset: { top: -85, left: 0 } })
            .screenshot('catalogo-ia-escritorio');
        button(/^Guardar modelo$/i).click();
        cy.wait('@guardarIA').then(({ request, response }) => {
            expect(request.body).to.deep.eq({ accion: 'guardar_modelo_institucional', modelo_id: modelo });
            expect(response.statusCode).to.eq(200);
        });

        inertia('/configuracion', ({ props }) => {
            expect(props.configuracionInstitucional).to.include({
                modelo_chat: modelo,
                modelo_informes: modelo,
            });
        });
    });

    it('un docente ve el modelo del colegio sin controles de conexión ni de selección', () => {
        login('director');
        prepararClaveInstitucional();
        signOut();
        login('asignatura');
        abrirConfiguracionIA();

        cy.contains(/Modelo del colegio/i).should('be.visible');
        cy.contains(/Uso diario/i).should('be.visible');
        cy.contains('label', /^Clave API$/i).should('not.exist');
        button(/^Guardar modelo$/i).should('not.exist');
        button(/Conectar clave personal|Ver otros proveedores/i).should('not.exist');

        openChat();
        cy.contains(/Modelo del colegio/i).should('be.visible');
        cy.get('button[aria-label="Cambiar modelo de inteligencia artificial"]').should('not.exist');
    });

    it('Dirección puede reintentar el catálogo tras un error y mantiene el modelo activo', () => {
        login('director');
        prepararClaveInstitucional();
        cy.viewport(390, 844);
        cy.visit('/configuracion');
        cy.contains('button[aria-pressed]', /Modo Oscuro/).click();
        cy.get('html').should('have.attr', 'data-theme', 'dark');
        provider('500');
        cy.intercept('GET', rutaCatalogo).as('catalogo');
        abrirConfiguracionIA();

        cy.contains(/No pudimos cargar los modelos de IA/i).should('be.visible');
        cy.wait('@catalogo').its('response.statusCode').should('eq', 502);
        inertia('/configuracion', ({ props }) => {
            expect(props.configuracionInstitucional).to.include({
                modelo_chat: 'openai/gpt-oss-120b',
                modelo_informes: 'openai/gpt-oss-120b',
            });
        });

        provider();
        button(/Volver a intentar/i).click();
        cy.wait('@catalogo').its('response.statusCode').should('eq', 200);
        cy.contains('label', /Uso diario/i).should('be.visible');
        cy.get('section[aria-labelledby="modelo-ia-institucional"]').should(($seccion) => {
            const seccion = $seccion[0];
            expect(seccion.scrollWidth).to.be.at.most(seccion.clientWidth + 1);
        }).scrollIntoView({ offset: { top: -85, left: 0 } })
            .screenshot('catalogo-ia-movil-oscuro');
    });
});
