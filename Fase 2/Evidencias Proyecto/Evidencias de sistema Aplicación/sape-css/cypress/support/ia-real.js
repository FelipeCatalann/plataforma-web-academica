export const draftText = () => cy.get('[aria-label="Texto editable del informe pedagógico"]');

export function liveInfo({ proveedor, modelo }) {
    expect(proveedor).to.be.a('string').and.not.be.empty;
    expect(modelo).to.be.a('string').and.not.be.empty;
    cy.task('sape:live-result', { proveedor, modelo }, { log: false });
}
