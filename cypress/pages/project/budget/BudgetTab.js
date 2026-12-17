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

    attemptInstallmentChange(quotaNumber) {
        cy.get(el.noticeInstallmentNumberInput).then(($input) => {
            if (!$input.is(':disabled, [readonly]') && !$input.closest('[inert]').length) {
                cy.wrap($input).focus();
                cy.focused().type(`{selectall}${quotaNumber}`, { force: true });
            }
        });

        cy.get(el.budgeRightPanel).contains('button', 'Salvar alterações').should('be.disabled');

        // Wait for any Inertia save started by Ctrl+S before reloading.
        cy.window().then((win) => {
            const doc = win.document;
            let saveFinished;
            const onStart = () => {
                saveFinished = new Cypress.Promise((resolve) => {
                    doc.addEventListener('inertia:finish', () => resolve(), { once: true });
                });
            };
            doc.addEventListener('inertia:start', onStart);
            win.dispatchEvent(new win.KeyboardEvent('keydown', { key: 's', ctrlKey: true }));
            doc.removeEventListener('inertia:start', onStart);
            return saveFinished;
        });
    }

    prepareMissingFields({ missingOpinion, missingNumber, missingAmount }) {
        if (missingOpinion) cy.get(el.budgeRightPanel).contains('O despacho ainda não foi gerado').should('be.visible');
        if (missingNumber) {
            cy.get(el.noticeInstallmentNumberInput).clear();
            cy.get(el.noticeInstallmentNumberInput).should('have.value', '');
        }
        if (missingAmount) {
            cy.get(el.installmentAmountInput).should('have.value', '');
        }
    }

    validateNoFieldErrors() {
        cy.get(el.budgeRightPanel).contains('Preencha este campo').should('not.exist');
    }

    validateRequiredErrors({ missingOpinion, missingNumber, missingAmount }) {
        this.validateSnackbarMessage('Preencha e salve todos os campos obrigatórios em destaque antes de tramitar.');
        cy.get(el.budgeRightPanel).within(() => {
            cy.contains('O despacho orçamentário precisa ser gerado antes de tramitar').should(
                missingOpinion ? 'be.visible' : 'not.exist'
            );
            cy.contains('label', 'Nº da parcela no edital')
                .parent()
                .contains('Preencha este campo')
                .should(missingNumber ? 'be.visible' : 'not.exist');
            cy.contains('label', /Valor da \d+ª parcela/)
                .parent()
                .contains('Preencha este campo')
                .should(missingAmount ? 'be.visible' : 'not.exist');
        });
    }

    validateOpinion() {
        cy.get(el.budgetOpinionDocument).should('be.visible').contains('Despacho Orçamentário');
    }
}

export default new BudgetTab();
