import { formatAmount } from '../installmentAmount.js';
import { elements as el } from './elements';

class PaymentTab {
    goToPaymentTab() {
        cy.get(el.paymentTab).click();
    }

    validateInstallment({ quotaNumber, installmentAmount, requestDate }) {
        cy.contains('label:visible', 'Valor da parcela')
            .parent()
            .parent()
            .within(() => {
                cy.contains('label', 'Nº da parcela no edital')
                    .parent()
                    .find('input')
                    .should('have.value', String(quotaNumber));
                cy.contains('label', 'Valor da parcela')
                    .parent()
                    .find('input')
                    .should('have.value', formatAmount(installmentAmount));
                cy.contains('label', 'Data de solicitação').parent().find('input').should('have.value', requestDate);
            });
    }

    validatePage() {
        cy.get(el.paymentTab).should('have.attr', 'aria-selected', 'true');
        cy.get(el.paymentPanel).should('be.visible');
    }
}

export default new PaymentTab();
