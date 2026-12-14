import Project from '../../../pages/project/ProjectPage.js';
import LegalAnalysisTab from '../../../pages/project/legalAnalysisTab/LegalAnalysisTab.js';
import ProcessTramit from '../../../pages/project/processTramit/ProcessTramit.js';
import ReturnProcess from '../../../pages/project/returnProcess/ReturnProcess.js';
import { DOCUMENTS } from '../../../support/constants/documents.js';
import { PHASES } from '../../../support/constants/phases.js';
import LegalAnalysisWorkflow from '../../../support/workflows/LegalAnalysisWorkflow.js';
import ProjectWorkflow from '../../../support/workflows/ProjectWorkflow.js';

const VALID = 'De acordo';
const NEEDS_ADJUSTMENT = 'Necessita de ajuste';
const FIRST_DOCUMENT = 'Documento Cypress 001';
const SECOND_DOCUMENT = 'Documento Cypress 002';
const ADJUSTMENT_DOCUMENT = 'Documento Cypress 003';

const loginAsAnalyst = () => cy.loginByRole('formalization');
const resetDocumentEvaluations = () =>
    cy.exec('docker compose exec -T app php cypress/support/resetLegalAnalysisEvaluations.php');

describe('Legal Analysis', () => {
    beforeEach(() => {
        cy.resetCypressData();

        cy.fixture('notices').as('notice');
        cy.fixture('projects').as('project');
    });

    describe('Navigation', () => {
        beforeEach(loginAsAnalyst);

        it('should access legal analysis tab', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;

            // Act
            LegalAnalysisWorkflow.accessLegalAnalysisTab({ notice, project });

            // Assert
            LegalAnalysisTab.validatePage();
        });
    });

    describe('Document Evaluation', () => {
        beforeEach(() => {
            resetDocumentEvaluations();
            loginAsAnalyst();
            LegalAnalysisTab.observeDocumentEvaluationSaves();
        });

        it('should evaluate a document as valid', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;

            LegalAnalysisWorkflow.accessLegalAnalysisTab({ notice, project });
            LegalAnalysisTab.verifyDocumentNotEvaluated(FIRST_DOCUMENT);

            // Act
            LegalAnalysisTab.evaluateDocument(FIRST_DOCUMENT, VALID);

            // Assert
            LegalAnalysisTab.verifyDocumentEvaluationSaved();
            LegalAnalysisTab.verifyDocumentStatus(FIRST_DOCUMENT, VALID);
        });

        it('should evaluate a document as invalid', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;

            LegalAnalysisWorkflow.accessLegalAnalysisTab({ notice, project });
            LegalAnalysisTab.verifyDocumentNotEvaluated(FIRST_DOCUMENT);

            // Act
            LegalAnalysisTab.evaluateDocument(FIRST_DOCUMENT, NEEDS_ADJUSTMENT);

            // Assert
            LegalAnalysisTab.verifyDocumentEvaluationSaved();
            LegalAnalysisTab.verifyDocumentStatus(FIRST_DOCUMENT, NEEDS_ADJUSTMENT);
        });

        it('should update a previously evaluated document status', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;

            LegalAnalysisWorkflow.accessLegalAnalysisTab({ notice, project });
            LegalAnalysisTab.evaluateDocument(FIRST_DOCUMENT, VALID);
            LegalAnalysisTab.verifyDocumentEvaluationSaved();
            LegalAnalysisTab.verifyDocumentStatus(FIRST_DOCUMENT, VALID);

            // Act
            LegalAnalysisTab.evaluateDocument(FIRST_DOCUMENT, NEEDS_ADJUSTMENT);

            // Assert
            LegalAnalysisTab.verifyDocumentEvaluationSaved();
            LegalAnalysisTab.verifyDocumentStatus(FIRST_DOCUMENT, NEEDS_ADJUSTMENT);
        });

        it('should persist document evaluations after reloading the page', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;

            LegalAnalysisWorkflow.accessLegalAnalysisTab({ notice, project });
            LegalAnalysisTab.evaluateDocument(FIRST_DOCUMENT, VALID);
            LegalAnalysisTab.verifyDocumentEvaluationSaved();
            LegalAnalysisTab.evaluateDocument(SECOND_DOCUMENT, NEEDS_ADJUSTMENT);
            LegalAnalysisTab.verifyDocumentEvaluationSaved();

            // Act
            cy.reload();
            LegalAnalysisTab.goToLegalAnalysisTab();

            // Assert
            LegalAnalysisTab.verifyDocumentStatus(FIRST_DOCUMENT, VALID);
            LegalAnalysisTab.verifyDocumentStatus(SECOND_DOCUMENT, NEEDS_ADJUSTMENT);
        });
    });

    describe('Permissions', () => {
        beforeEach(() => {
            cy.loginByRole('fomentation');
        });

        it('should prevent unauthorized users from evaluating documents', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;

            LegalAnalysisWorkflow.accessLegalAnalysisTab({ notice, project });
            LegalAnalysisTab.validatePage();

            // Act
            LegalAnalysisTab.showDocumentEvaluationControl(FIRST_DOCUMENT);

            // Assert
            LegalAnalysisTab.verifyDocumentEvaluationDisabled(FIRST_DOCUMENT);
        });
    });

    describe('Tramit and Return Process', () => {
        beforeEach(loginAsAnalyst);

        it('should process project to formalization successfully', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;
            const documentStatus = 'De acordo';

            LegalAnalysisWorkflow.accessLegalAnalysisTab({ notice, project });
            LegalAnalysisTab.validatePage();
            LegalAnalysisTab.evaluateAllDocuments(documentStatus);

            // Act
            ProcessTramit.tramit();

            // Assert
            ProjectWorkflow.validateProjectPhase({
                notice,
                project,
                phase: PHASES.FORMALIZATION,
            });
        });

        it('should prevent forwarding when at least one document requires adjustment', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;

            resetDocumentEvaluations();
            ProjectWorkflow.accessProjectListByNotice(notice);
            Project.findProjectByProjectNup(project.nup);
            Project.validateCurrentPhase(project.nup, PHASES.LEGAL_ANALYSIS);
            Project.goToProjectDetailsPage(project.nup);
            LegalAnalysisTab.goToLegalAnalysisTab();
            LegalAnalysisTab.observeDocumentEvaluationSaves();

            LegalAnalysisTab.getDocumentTitles().then((titles) => {
                titles.forEach((title) => {
                    LegalAnalysisTab.evaluateDocument(title, VALID);
                    LegalAnalysisTab.verifyDocumentEvaluationSaved();
                });
                LegalAnalysisTab.verifyTramitEnabled();

                LegalAnalysisTab.evaluateDocument(ADJUSTMENT_DOCUMENT, NEEDS_ADJUSTMENT);
                LegalAnalysisTab.verifyDocumentEvaluationSaved();
                titles.forEach((title) => {
                    LegalAnalysisTab.verifyDocumentStatus(
                        title,
                        title === ADJUSTMENT_DOCUMENT ? NEEDS_ADJUSTMENT : VALID
                    );
                });
            });

            // Act
            LegalAnalysisTab.showTramitControl();

            // Assert
            LegalAnalysisTab.verifyTramitBlocked();
            ProjectWorkflow.validateProjectPhase({ notice, project, phase: PHASES.LEGAL_ANALYSIS });
        });

        it('should return project to opening tab successfully', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;
            const reason = DOCUMENTS.devolutionMotive;

            LegalAnalysisWorkflow.accessLegalAnalysisTab({ notice, project });
            LegalAnalysisTab.validatePage();

            // Act
            LegalAnalysisWorkflow.returnProcessToOpeningPhase(reason);

            // Assert
            ReturnProcess.displayProcessReturnedSuccessMessage();
            ProjectWorkflow.validateProjectPhase({
                notice,
                project,
                phase: PHASES.OPENING,
            });
        });
    });
});
