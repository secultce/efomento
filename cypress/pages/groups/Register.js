import { elements as el } from './elements.js';

const mismatch = 'As senhas não coincidem.';

class Register {
    visit(options = {}) {
        cy.visit('/grupos', options);
    }

    open() {
        cy.contains('button', 'cadastrar novo usuário').click();
    }

    fillIdentity(name, email) {
        cy.get(el.name).type(name);
        cy.get(el.email).type(email);
    }

    replaceEmail(email) {
        cy.get(el.email).clear();
        cy.get(el.email).type(email);
    }

    fillPassword(password) {
        cy.get(el.password).type(password, { log: false });
    }

    confirmPassword(value) {
        cy.get(el.confirmation).clear();
        cy.get(el.confirmation).type(value, { log: false });
    }

    selectRole(role) {
        cy.get(el.role).click();
        cy.contains(el.option, new RegExp(`^${Cypress._.escapeRegExp(role)}$`)).click();
    }

    fillCpf(cpf) {
        cy.get(el.cpf).type(cpf);
    }

    fillRegistration(number) {
        cy.get(el.registration).type(number);
    }

    selectPhoto(file) {
        cy.get(el.photo).selectFile(file, { force: true });
    }

    submit() {
        cy.get(el.submit).click();
    }

    cancel() {
        cy.contains('button', 'Cancelar').click();
        cy.get(el.name).should('not.exist');
    }

    verifyRequiredFields() {
        cy.get(el.messages)
            .should('have.length', 5)
            .each(($error) => {
                expect($error.text()).to.eq('Campo obrigatório');
            });
    }

    verifyCpf(value) {
        cy.get(el.cpf).should('have.value', value);
    }

    verifyMismatch() {
        cy.contains(mismatch).should('be.visible');
    }

    verifyConfirmationAccepted() {
        cy.contains(mismatch).should('not.exist');
    }

    verifyEmptyForm() {
        cy.get(el.inputs).each(($input) => expect($input.val()).to.eq(''));
        this.verifyConfirmationAccepted();
        cy.get(el.role).should('not.have.class', 'v-input--dirty');
    }

    verifyDuplicateEmail(name) {
        cy.contains('Este email já está em uso.').should('be.visible');
        cy.get(el.name).should('have.value', name);
    }

    verifyAccessDenied() {
        cy.contains('Acesso negado').should('be.visible');
        cy.contains('button', 'cadastrar novo usuário').should('not.exist');
    }

    verifyDuplicateCpf() {
        cy.contains('Este CPF já está cadastrado.').should('be.visible');
    }

    verifyDuplicateRegistration() {
        cy.contains('Esta matrícula já está cadastrada.').should('be.visible');
    }

    verifyShortPassword() {
        cy.contains('no mínimo 8 caracteres').should('be.visible');
    }

    watchSubmissions() {
        cy.intercept('POST', '/usuarios').as('registration');
    }

    verifyBlockedSubmission() {
        this.verifyMismatch();
        cy.get(el.submit).should('be.enabled');
        cy.get('@registration.all').should('be.empty');
    }

    verifyInvalidEmail() {
        cy.contains('Informe um email válido.').should('be.visible');
    }

    verifyOversizedPhotoRejected() {
        cy.contains('Arquivo muito grande').should('be.visible');
        cy.get(el.photo).should('have.value', '');
    }

    verifySuccess() {
        cy.contains('Usuário cadastrado com sucesso.').should('be.visible');
    }

    dismissSuccess() {
        cy.contains('button', 'Entendi').click();
    }

    reloadUserList() {
        this.dismissSuccess();
        cy.reload();
        cy.contains('button', 'Todos os usuários').click();
    }

    userRow(email) {
        return cy.contains('span', email).closest(el.row);
    }

    verifyAvatar(email) {
        this.userRow(email).scrollIntoView();
        this.userRow(email).find(el.avatar).should('be.visible').and('have.prop', 'naturalWidth').and('be.gt', 0);
    }

    verifyUser({ name, email, role }) {
        this.userRow(email).should('contain', name).and('contain', role);
    }
}

export default new Register();
