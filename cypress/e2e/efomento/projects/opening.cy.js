import OpeningWorkflow from '../../../support/workflows/OpeningWorkflow.js';
import { DOCUMENTS } from '../../../support/constants/documents.js';
import { PHASES } from '../../../support/constants/phases.js';
import ProjectWorkflow from '../../../support/workflows/ProjectWorkflow.js';

describe('Opening', () => {
    beforeEach(() => {
        cy.resetCypressData();
        cy.loginByRole('fomentation');

        cy.fixture('notices').as('notice');
        cy.fixture('projects').as('project');
        cy.fixture('openingTramit').as('openingTramit');
    });

    describe('Document Generate', () => {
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
                documentType: DOCUMENTS.executionTerm,
            });
        });
    });

    describe('Process Project', () => {
        it('should process project to legal analysis phase', function () {
            // Arrange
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
