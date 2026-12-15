import { elements as el } from './elements.js';
import { formatAmount } from '../installmentAmount.js';

class BudgetTab {
    goToBudgetTab() {
        cy.get(el.budgetTab).click();
    }

    validatePage() {
        cy.get(el.budgetTab).should('have.attr', 'aria-selected', 'true');
        cy.get(el.budgeRightPanel).should('exist').and('be.visible');
    }

    fillInstallment({ quotaNumber, installmentAmount, requestDate }) {
        if (quotaNumber !== undefined) {
            cy.get(el.noticeInstallmentNumberInput).should('be.visible').clear();
            cy.get(el.noticeInstallmentNumberInput).type(String(quotaNumber));
        }
        if (installmentAmount !== undefined) {
            cy.get(el.installmentAmountInput).should('be.visible').clear();
            cy.get(el.installmentAmountInput).type(String(installmentAmount));
        }
        if (requestDate) {
            cy.get(el.installmentRequestDateInput).clear();
            cy.get(el.installmentRequestDateInput).type(requestDate);
        }
    }

    validateInstallment({ quotaNumber, installmentAmount, requestDate }) {
        cy.get(el.noticeInstallmentNumberInput).should('have.value', String(quotaNumber));
        cy.get(el.installmentAmountInput).should('have.value', formatAmount(installmentAmount));
        cy.get(el.installmentRequestDateInput).should('have.value', requestDate);
    }

    validateSnackbarMessage(message) {
        cy.get(el.snackbar).contains(el.snackbarContent, message).should('be.visible');
    }

    save() {
        cy.get(el.budgeRightPanel).contains('button', 'Salvar alterações').click();
        this.validateSnackbarMessage('Orçamento salvo com sucesso!');
    }

    validateReadOnlyControls() {
        cy.get(el.budgeRightPanel).within(() => {
            cy.contains('button', 'Salvar alterações').should('be.disabled');
            cy.get(el.tramitButton).should('be.disabled');
        });
    }

    attemptEditInstallmentNumber() {
        cy.get(el.budgeRightPanel).within(() => {
            cy.get(el.noticeInstallmentNumberInput).closest(el.readOnlyOverlay).children().last().click();
        });
    }

    validateEditRestriction() {
        this.validateSnackbarMessage('Usuário não tem permissão para fazer alterações no Orçamento.');
    }

    prepareMissingFields({ missingOpinion, missingNumber, missingAmount }) {
        if (missingOpinion) cy.get(el.budgeRightPanel).contains('O despacho ainda não foi gerado').should('be.visible');
        if (missingNumber) {
            cy.get(el.noticeInstallmentNumberInput).clear();
            cy.get(el.noticeInstallmentNumberInput).should('have.value', '');
        }
        if (missingAmount) {
            // Clearing an untouched input may leave the model null instead of emitting zero.
            cy.get(el.installmentAmountInput).type('1');
            cy.get(el.installmentAmountInput).clear();
            cy.get(el.installmentAmountInput).should('have.value', '');
        }
    }

    validateNoFieldErrors() {
        cy.get(el.budgeRightPanel).contains('Preencha este campo').should('not.exist');
    }

    validateRequiredErrors({ missingOpinion, missingNumber, missingAmount }) {
        // Clearing the currency mask yields zero when the form is saved.
        if (missingAmount && !missingNumber && !missingOpinion) {
            this.validateSnackbarMessage('O valor da parcela deve ser maior que zero.');
            return;
        }
        this.validateSnackbarMessage('Preencha e salve todos os campos obrigatórios em destaque antes de tramitar.');
        cy.get(el.budgeRightPanel).within(() => {
            cy.contains('O despacho orçamentário precisa ser gerado antes de tramitar').should(
                missingOpinion ? 'be.visible' : 'not.exist'
            );
            cy.contains('label', 'Nº da parcela no edital')
                .parent()
                .contains('Preencha este campo')
                .should(missingNumber ? 'be.visible' : 'not.exist');
        });
    }

    validateOpinion() {
        cy.get(el.budgetOpinionDocument).should('be.visible').contains('Despacho Orçamentário');
    }
}

export default new BudgetTab();
