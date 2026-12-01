import { button, importFile, login, reset, state, upload } from '../support/ensayo';

const revisar = (name) => upload('/admin/importar/revisar', name);

describe('Importación de planillas', () => {
    beforeEach(() => {
        reset();
        login('director');
    });

    it('CYP-IMP-001 revisar planilla válida informa conteos y revierte la simulación', () => {
        state('counts').then((antes) => {
            revisar('nomina.xlsx').then(({ status, body }) => {
                expect(status).to.eq(200);
                expect(body.resumen).to.include({ anio_escolar: 2026, estudiantes: 4, ya_procesada: false });
                expect(body.resumen.cursos).to.deep.eq(['2° Medio C (2026)']);
                expect(body.resumen.calificaciones).to.be.greaterThan(0);
            });
            state('counts').should('deep.eq', antes);
        });
    });

    for (const [id, file] of [['CYP-IMP-002', 'nomina.xlsx'], ['CYP-IMP-003', 'nomina.xls']]) {
        it(`${id} confirma la importación en formato ${file}`, () => {
            state('counts').then((antes) => {
                importFile(file);
                state('counts').then((despues) => {
                    expect(despues.cursos).to.eq(antes.cursos + 1);
                    expect(despues.matriculas).to.eq(antes.matriculas + 4);
                    expect(despues.calificaciones).to.be.greaterThan(antes.calificaciones);
                    expect(despues.importacion_excels).to.eq(1);
                });
            });
        });
    }

    it('CYP-IMP-004 rechaza CSV y archivo Excel corrupto', () => {
        button(/Importar Datos/i).click();
        cy.get('input[type=file]').selectFile({
            contents: Cypress.Buffer.from('curso,nombre\n2C,Ensayo'), fileName: 'invalida.csv', mimeType: 'text/csv',
        }, { force: true });
        cy.contains('Formato no compatible').should('be.visible');
        for (const archivo of ['invalida.csv', 'corrupta.xlsx']) revisar(archivo).its('status').should('eq', 422);
        state('counts').its('importacion_excels').should('eq', 0);
    });

    for (const [id, file] of [['CYP-IMP-005', 'incompleta.xlsx'], ['CYP-IMP-006', 'error-fila.xlsx']]) {
        it(`${id} la revisión rechaza la planilla ${file} y revierte los cambios`, () => {
            state('counts').then((antes) => {
                revisar(file).then(({ status, body }) => {
                    expect(status).to.eq(422);
                    expect(body.errors).to.have.property('archivo_excel');
                });
                state('counts').should('deep.eq', antes);
            });
        });
    }

    it('CYP-IMP-007 repetir archivo idéntico conserva los conteos', () => {
        importFile('nomina.xlsx');
        state('counts').then((primero) => {
            revisar('nomina.xlsx').then(({ body }) => expect(body.resumen.ya_procesada).to.eq(true));
            importFile('nomina.xlsx');
            state('counts').should('deep.eq', primero);
        });
    });

    it('CYP-IMP-008 acepta exactamente 10 MiB y rechaza un byte adicional', () => {
        revisar('limite.xlsx').its('status').should('eq', 200);
        revisar('superior.xlsx').then(({ status, body }) => {
            expect(status).to.eq(422);
            expect(body.errors).to.have.property('archivo_excel');
        });
    });

    it('CYP-IMP-009 rechaza cambiar un año cerrado con una importación', () => {
        state('counts').then((antes) => {
            revisar('cerrado.xlsx').then(({ status, body }) => {
                expect(status).to.eq(422);
                expect(JSON.stringify(body)).to.match(/cerrad/i);
            });
            state('counts').should('deep.eq', antes);
        });
    });

    it('CYP-IMP-010 cancelar la vista previa conserva los datos', () => {
        button(/Importar Datos/i).click();
        state('counts').then((antes) => {
            cy.task('sape:file', 'nomina.xlsx', { log: false }).then((base64) => {
                cy.get('input[type=file]').selectFile({
                    contents: Cypress.Buffer.from(base64, 'base64'), fileName: 'nomina.xlsx',
                }, { force: true });
            });
            button(/Revisar/i).click();
            cy.contains(/Planilla válida y lista para subir/i, { timeout: 30_000 }).should('be.visible');
            button(/Elegir otro archivo/i).click();
            state('counts').should('deep.eq', antes);
            revisar('nomina.xlsx').its('status').should('eq', 200);
        });
    });
});
