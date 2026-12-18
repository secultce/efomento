import Project from '../../../pages/project/ProjectPage.js';
import FormalizationTab from '../../../pages/project/formalizationTab/FormalizationTab.js';
import ProcessTramit from '../../../pages/project/processTramit/ProcessTramit.js';
import ReturnProcess from '../../../pages/project/returnProcess/ReturnProcess.js';
import { DOCUMENTS } from '../../../support/constants/documents.js';
import { PHASES } from '../../../support/constants/phases.js';
import DocumentWorkflow from '../../../support/workflows/DocumentWorkflow.js';
import FormalizationWorkflow from '../../../support/workflows/FormalizationWorkflow.js';
import ProjectWorkflow from '../../../support/workflows/ProjectWorkflow.js';

describe('Formalization', () => {
    beforeEach(() => {
        cy.resetCypressData();

        cy.fixture('notices').as('notice');
        cy.fixture('projects').as('project');
        cy.fixture('formalizationTramit').as('formalizationTramit');

        cy.loginByRole('formalization');
    });

    describe('Navigation', () => {
        it('should access formalization tab', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.formalization;

            // Act
            FormalizationWorkflow.accessFormalizationTab({ notice, project });

            // Assert
            FormalizationTab.validatePage();
        });
    });

    describe('Validations', () => {
        it('should display a message error when tramit process with required fields empty', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.formalizationTramit.withRequiredDocuments;

            FormalizationWorkflow.accessFormalizationTab({ notice, project });
            FormalizationTab.validatePage();
            FormalizationTab.verifyTermNumber(project.termNumber);
            FormalizationTab.verifySaccNumber('');

            // Act
            FormalizationTab.clickTramitButton();
            ProcessTramit.confirmTramit();

            // Assert
            FormalizationTab.verifyRequiredFieldsError();
            FormalizationTab.verifySaccNumberRequiredError();
            ProjectWorkflow.validateProjectPhase({ notice, project, phase: PHASES.FORMALIZATION });
        });

        it('should block tramit when the legal opinion is missing', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.formalizationTramit.withoutLegalOpinion;

            FormalizationWorkflow.accessFormalizationTab({ notice, project });
            FormalizationTab.validatePage();
            FormalizationTab.verifyTermNumber(project.termNumber);
            FormalizationTab.verifySaccNumber(project.fields.sacc_number);

            // Act
            FormalizationTab.clickTramitButton();
            ProcessTramit.confirmTramit();

            // Assert
            ProcessTramit.displayMissingDocumentsError(
                ['Parecer jurídico'],
                ['Termo de execução cultural', 'Extrato do termo']
            );
            ProjectWorkflow.validateProjectPhase({ notice, project, phase: PHASES.FORMALIZATION });
        });
    });

    describe('Document Generation', () => {
        it('should create cultural execution term', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.formalization;
            const phase = PHASES.FORMALIZATION;
            const documentType = DOCUMENTS.executionTerm;

            // Act
            DocumentWorkflow.create({ notice, project, phase, documentType });

            // Assert
            Project.validateFilterPhase(phase);
            ProjectWorkflow.validateDocumentCreated({ project, documentType });
        });

        it('should create summary term', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.formalization;
            const phase = PHASES.FORMALIZATION;
            const documentType = DOCUMENTS.summaryTerm;

            // Act
            DocumentWorkflow.create({ notice, project, phase, documentType });

            // Assert
            Project.validateFilterPhase(phase);
            ProjectWorkflow.validateDocumentCreated({ project, documentType });
        });

        it('should create legal opinion', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.formalization;
            const documentType = DOCUMENTS.legalOpinion;

            // Act
            DocumentWorkflow.create({ notice, project, phase: PHASES.FORMALIZATION, documentType });

            // Assert
            ProjectWorkflow.validateDocumentCreated({ project, documentType });
        });
    });

    describe('Tramit and Return Process', () => {
        it('should tramit process to budgetary phase with required fields successfully', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.formalizationTramit.withRequiredDocuments;

            FormalizationWorkflow.accessFormalizationTab({ notice, project });
            FormalizationTab.validatePage();
            FormalizationTab.verifyTermNumber(project.termNumber);

            // Act
            FormalizationWorkflow.processProjectToBudgetaryPhase();

            // Assert
            ProjectWorkflow.validateProjectPhase({ notice, project, phase: PHASES.BUDGET });
        });

        it('should return process to legal analysis phase', function () {
            // Arrange
            FormalizationWorkflow.accessFormalizationTab({
                notice: this.notice.notice,
                project: this.project.formalization,
            });
            FormalizationTab.validatePage();

            // Act
            FormalizationWorkflow.returnProcessToLegalAnalysis(DOCUMENTS.devolutionMotive);

            // Assert
            ReturnProcess.displayProcessReturnedSuccessMessage();
            ProjectWorkflow.validateProjectPhase({
                notice: this.notice.notice,
                project: this.project.formalization,
                phase: PHASES.LEGAL_ANALYSIS,
            });
        });
    });
});
