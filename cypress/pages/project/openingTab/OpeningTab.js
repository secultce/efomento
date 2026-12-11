import { elements as el } from './OpeningTabElements.js';

class OpeningTab {
    goToOpeningTab() {
        cy.get(el.openingTab).click();
    }

    validatePage() {
        cy.get(el.openingTab).should('have.attr', 'aria-selected', 'true');
        cy.get(el.projecNupOpeningTab).should('be.visible');
    }

    fillRequiredFields() {
        const bank = '001 - Banco do Brasil S.A';
        const typeAccount = 'Conta Corrente';
        const branch = '0123456';
        const accountNumber = '987654321';

        this.selectDropdownOption(el.bankSelect, bank);

        this.selectDropdownOption(el.accountTypeSelect, typeAccount);

        cy.get(el.openingBranch).type(branch);
        cy.get(el.accountNumber).type(accountNumber);
    }

    selectDropdownOption(selector, value) {
        const valueStr = value.toString();
        cy.get(selector).should('be.visible').click();

        cy.contains('.v-list-item', valueStr).should('be.visible').click();
    }
}

export default new OpeningTab();
