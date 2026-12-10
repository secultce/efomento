import { elements as el } from './elements';

class LegalAnalisysTab {
    goToLegalAnalisysTab() {
        cy.get(el.legalAnalysisTab).click();
    }

    validatePage() {
        cy.get(el.legalAnalysisTab).should('have.attr', 'aria-selected', 'true');
        cy.get(el.legalAnalysysRightPanel).should('exist').and('be.visible');
        cy.get(el.documentEvaluationList).should('exist');
    }

    selectDropdownOption(selector, value) {
        const valueStr = value.toString();
        cy.get(selector).should('be.visible').click();

        cy.contains('.v-list-item', valueStr).should('be.visible').click();
    }

    selectFileStatus(documentStatus) {
        cy.intercept('PUT', '**/analise-juridica/arquivos/*').as('updateLegalFileStatus');

        cy.get(el.documentEvaluationItem)
            .should('have.length.greaterThan', 0)
            .each((_, index) => {
                cy.get(el.documentEvaluationStatus).eq(index).should('be.visible').click();

                cy.contains('.v-overlay--active .v-list-item', documentStatus).should('be.visible').click();

                cy.wait('@updateLegalFileStatus').its('response.statusCode').should('eq', 200);
                cy.get(el.documentEvaluationStatus)
                    .eq(index)
                    .should('contain.text', documentStatus)
                    .and('not.have.class', 'v-input--disabled');
            });
    }
}

export default new LegalAnalisysTab();
