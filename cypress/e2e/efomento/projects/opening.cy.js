import OpeningWorkflow from '../../../support/workflows/OpeningWorkflow.js';
import { DOCUMENTS, OPENING_EXECUTION_TERM } from '../../../support/constants/documents.js';
import { PHASES } from '../../../support/constants/phases.js';
import ProjectWorkflow from '../../../support/workflows/ProjectWorkflow.js';
import Project from '../../../pages/project/ProjectPage.js';

describe('Opening', () => {
    beforeEach(() => {
        cy.resetCypressData();

        cy.fixture('notices').as('notice');
        cy.fixture('projects').as('project');
        cy.fixture('openingTramit').as('openingTramit');
    });

    describe('Upload Budget Allocation', () => {
        it('should upload budget allocation', function () {
            // Arrange
            cy.loginByRole('budgetary');
            ProjectWorkflow.accessProjectListByNotice(this.notice.notice);

            // Act
            Project.uploadBudgetAllocation('cypress/fixtures/documents/dotacao-cnpj.csv');
            Project.validateBudgetAllocationPreview({
                code: '123456',
                region: '01 – CARIRI',
            });
            Project.confirmBudgetAllocationImport();

            // Assert
            Project.validateBudgetAllocationImported();
        });
    });

    describe('Document Generate', () => {
        beforeEach(() => {
            cy.loginByRole('fomentation');
        });

        it('should create CI for one project', function () {
            const notice = this.notice.notice;
            const project = this.project.opening;

            // Act
            OpeningWorkflow.createCI({
                notice,
                project,
                phase: PHASES.OPENING,
            });

            // Assert
            ProjectWorkflow.validateDocumentCreated({
                project: this.project.opening,
                documentType: DOCUMENTS.ci,
            });
        });

        it('should create Cultural Execution Term', function () {
            const notice = this.notice.notice;
            const project = this.project.opening;

            // Act
            OpeningWorkflow.createCulturalExecutionTerm({
                notice,
                project,
                phase: PHASES.OPENING,
            });

            // Assert
            ProjectWorkflow.validateDocumentCreated({
                project: this.project.opening,
                documentType: OPENING_EXECUTION_TERM,
            });
        });
    });

    describe('Process Project', () => {
        it('should process project to legal analysis phase', function () {
            // Arrange
            cy.loginByRole('fomentation');
            const notice = this.notice.notice;
            const project = this.openingTramit.withDocuments;

            // Act
            OpeningWorkflow.tramitWithRequiredDocuments({ notice, project });

            // Assert
            ProjectWorkflow.validateProjectPhase({
                notice,
                project,
                phase: PHASES.LEGAL_ANALYSIS,
            });
        });
    });
});
