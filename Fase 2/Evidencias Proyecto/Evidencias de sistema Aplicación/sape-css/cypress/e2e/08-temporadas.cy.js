import { button, importFile, inertia, login, request, reset, state } from '../support/ensayo';

const avanzar = (anio, confirmacion = anio) => request('POST', '/admin/temporadas', { anio, confirmacion_anio: confirmacion });
const deshacer = () => request('POST', '/admin/temporadas/deshacer', { confirmacion_texto: 'confirmar' });
const change = (year, estado) => request('PATCH', `/admin/temporadas/${year}/estado`, { estado });

function actual(year) {
    state('seasons').then((rows) => expect(rows.find(({ es_actual }) => es_actual).anio).to.eq(year));
}
describe('Temporadas escolares', () => {
    beforeEach(() => {
        reset();
        login('director');
    });
    it('CYP-ANU-001 confirmación incorrecta preserva el año y la correcta avanza', () => {
        avanzar(2027, 2028).its('status').should('eq', 422);
        actual(2026);
        avanzar(2027).its('status').should('eq', 302);
        actual(2027);
        state('seasons').then((rows) => expect(rows.find(({ anio }) => anio === 2026).estado).to.eq('cerrado'));
    });
    it('CYP-ANU-002 la interfaz ofrece el siguiente año y controla la transición', () => {
        cy.visit('/configuracion?seccion=temporadas');
        cy.contains(/Avanzar de Año|Siguiente Año|Pasar al año/i).should('be.visible');
        cy.get('main').should('contain.text', '2027');
        avanzar(2028).its('status').should('eq', 422);
        actual(2026);
    });
    it('CYP-ANU-003 deshacer avance vacío recupera el año anterior', () => {
        avanzar(2027).its('status').should('eq', 302);
        deshacer().its('status').should('eq', 302);
        actual(2026);
        state('seasons').then((rows) => expect(rows.map(({ anio }) => anio)).not.to.include(2027));
    });
    it('CYP-ANU-004 deshacer queda bloqueado cuando el nuevo año tiene datos', () => {
        avanzar(2027).its('status').should('eq', 302);
        importFile('siguiente.xlsx');
        cy.visit('/configuracion?seccion=temporadas');
        cy.contains('button', /Deshacer (avance|cambio)/i).should('not.exist');
        deshacer().its('status').should('eq', 422);
        actual(2027);
    });
    it('CYP-ANU-005 un año cerrado se consulta pero restringe escritura', () => {
        inertia('/dashboard?anio=2025', ({ props }) => {
            expect(props.temporadaActual.es_cerrado).to.eq(true);
            expect(props.cursos).to.have.length(1);
        });
        request('POST', '/admin/temporadas/2025/clonar-asignaciones', { anio_origen: 2026, sobrescribir: true })
            .its('status').should('eq', 422);
    });
    it('CYP-ANU-006 reabrir y cerrar un año histórico conserva el actual', () => {
        change(2025, 'activo').its('status').should('eq', 302);
        inertia('/dashboard?anio=2025', ({ props }) => expect(props.temporadaActual.es_cerrado).to.eq(false));
        change(2025, 'cerrado').its('status').should('eq', 302);
        inertia('/dashboard?anio=2025', ({ props }) => expect(props.temporadaActual.es_cerrado).to.eq(true));
        actual(2026);
    });
    for (const [id, overwrite] of [['CYP-ANU-007', false], ['CYP-ANU-008', true]]) {
        it(`${id} traspaso anual con sobrescritura=${overwrite}`, () => {
            change(2025, 'activo').its('status').should('eq', 302);
            inertia('/dashboard?anio=2026', ({ props }) => {
                const [first, second] = props.cursos;
                request('POST', '/admin/asignar-curso', {
                    profesor_id: second.profesor_jefe_id, curso_id: first.id, tipo_rol: 'jefe',
                }).its('status').should('eq', 302);
                request('POST', '/admin/temporadas/2026/clonar-asignaciones', { anio_origen: 2025, sobrescribir: overwrite })
                    .its('status').should('eq', 302);
                inertia('/dashboard?anio=2025', ({ props: historic }) => {
                    const original = historic.cursos[0].profesor_jefe_id;
                    expect(original).to.eq(first.profesor_jefe_id);
                    inertia('/dashboard?anio=2026', ({ props: current }) =>
                        expect(current.cursos[0].profesor_jefe_id).to.eq(overwrite ? original : second.profesor_jefe_id));
                });
            });
        });
    }
});
