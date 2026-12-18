import { elements as el } from './elements.js';

class LegalAnalysisTab {
    goToLegalAnalysisTab() {
        cy.get(el.legalAnalysisTab).click();
    }

    validatePage() {
        cy.get(el.legalAnalysisTab).should('have.attr', 'aria-selected', 'true');
        cy.get(el.legalAnalysisRightPanel).should('exist').and('be.visible');
        cy.get(el.documentEvaluationList).should('exist');
    }

    evaluateAllDocuments(documentStatus) {
        cy.get(el.documentEvaluationItem)
            .should('have.length.greaterThan', 0)
            .each((_, index) => {
                cy.get(el.documentEvaluationStatus).eq(index).should('be.visible').click();

                cy.get(el.documentStatusOverlay)
                    .should('be.visible')
                    .contains(el.documentStatusOption, documentStatus)
                    .should('be.visible')
                    .click();
            });
    }

    getDocumentTitles() {
        return cy
            .get(el.documentEvaluationItem)
            .find(el.documentTitle)
            .should('have.length.greaterThan', 0)
            .then(($titles) => Array.from($titles, (title) => title.getAttribute('title')));
    }

    getDocumentStatusControl(title) {
        return cy
            .get(el.documentEvaluationItem)
            .filter((_, item) =>
                Array.from(item.querySelectorAll(el.documentTitle)).some((element) => element.title === title)
            )
            .should('have.length', 1)
            .find(el.documentEvaluationStatus);
    }

    evaluateDocument(title, status) {
        this.getDocumentStatusControl(title).should('be.visible').click();
        cy.get(el.activeDocumentStatusOverlay).contains(el.documentStatusOption, status).should('be.visible').click();
    }

    observeDocumentEvaluationSaves() {
        cy.intercept('PUT', '**/projetos/*/analise-juridica/arquivos/*').as('saveLegalEvaluation');
    }

    verifyDocumentEvaluationSaved() {
        cy.wait('@saveLegalEvaluation').its('response.statusCode').should('eq', 200);
    }

    verifyDocumentStatus(title, status) {
        this.getDocumentStatusControl(title)
            .find(el.documentSelectedStatus)
            .should('be.visible')
            .and('have.text', status);
    }

    verifyDocumentNotEvaluated(title) {
        this.getDocumentStatusControl(title).find(el.documentStatusInput).should('be.enabled');
        this.getDocumentStatusControl(title).find(el.documentSelectedStatus).should('not.exist');
    }

    showDocumentEvaluationControl(title) {
        this.getDocumentStatusControl(title).scrollIntoView();
    }

    verifyDocumentEvaluationDisabled(title) {
        this.getDocumentStatusControl(title).should('be.visible').find(el.documentStatusInput).should('be.disabled');
    }

    showTramitControl() {
        cy.get(el.tramitButton).filter(':visible').scrollIntoView();
    }

    verifyTramitEnabled() {
        cy.get(el.tramitButton).filter(':visible').should('be.enabled');
    }

    verifyTramitBlocked() {
        cy.get(el.tramitButton).filter(':visible').should('be.disabled');
        cy.contains('Deseja realizar a tramitação?').should('not.exist');
    }
}

export default new LegalAnalysisTab();
