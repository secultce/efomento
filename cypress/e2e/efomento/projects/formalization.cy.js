import FormalizationWorkflow from '../../../support/workflows/FormalizationWorkflow.js';
import { DOCUMENTS } from '../../../support/constants/documents.js';
import { PHASES } from '../../../support/constants/phases.js';
import DocumentWorkflow from '../../../support/workflows/DocumentWorkflow.js';
import ProjectWorkflow from '../../../support/workflows/ProjectWorkflow.js';

describe('Formalization', () => {
    beforeEach(() => {
        cy.resetCypressData();

        cy.fixture('notices').as('notice');
        cy.fixture('projects').as('project');
    });

    describe('Navigation', () => {
        it('should access formalization tab', function () {
            FormalizationWorkflow.accessFormalizationTab({
                role: 'formalization',
                notice: this.notice.notice,
                project: this.project.formalization,
            });
        });
    });

    describe('Validations', () => {
        it('should display an error when forwarding a project with required fields empty', function () {
            FormalizationWorkflow.tramitWithRequiredFieldsEmpty({
                role: 'formalization',
                notice: this.notice.notice,
                project: this.project.formalization,
            });
        });
    });

    describe('Document Generation', () => {
        it('should create cultural execution term', function () {
            FormalizationWorkflow.createCulturalExecutionTerm({
                role: 'formalization',
                notice: this.notice.notice,
                project: this.project.formalization,
                documentType: DOCUMENTS.executionTerm,
            });
        });

        it('should create summary term', function () {
            FormalizationWorkflow.createSummaryTerm({
                role: 'formalization',
                notice: this.notice.notice,
                project: this.project.formalization,
                documentType: DOCUMENTS.summaryTerm,
            });
        });

        it('should create legal opinion', function () {
            // Arrange
            cy.loginByRole('formalization');

            // Act
            DocumentWorkflow.create({
                notice: this.notice.notice,
                project: this.project.formalization,
                phase: PHASES.FORMALIZATION,
                documentType: DOCUMENTS.legalOpinion,
            });

            // Assert
            ProjectWorkflow.validateDocumentCreated({
                project: this.project.formalization,
                documentType: DOCUMENTS.legalOpinion,
            });
        });
    });

    describe('Tramit and Return Process', () => {
        it('should return process to legal analysis phase', function () {
            const notice = this.notice.notice;
            const project = this.project.formalization;
            FormalizationWorkflow.returnProcessToLegalAnalysisPhase({
                role: 'formalization',
                notice,
                project,
                documentType: DOCUMENTS.devolutionMotive,
            });

            ProjectWorkflow.validateProjectPhase({ notice, project, phase: PHASES.LEGAL_ANALYSIS });
        });
    });
});
