import LegalAnalysisWorkflow from '../../../support/workflows/LegalAnalysisWorkflow.js';
import { DOCUMENTS } from '../../../support/constants/documents.js';
import ProjectWorkflow from '../../../support/workflows/ProjectWorkflow.js';
import { PHASES } from '../../../support/constants/phases.js';

describe('Legal Analysis', () => {
    beforeEach(() => {
        cy.resetCypressData();
        cy.loginByRole('legal_analisys');
        cy.fixture('notices').as('notice');
        cy.fixture('projects').as('project');
    });

    describe('Navigation', () => {
        it('should access legal analysis tab', function () {
            LegalAnalysisWorkflow.accessLegalAnalysisTab({
                notice: this.notice.notice,
                project: this.project.legal_analisys,
            });
        });
    });

    describe('Process and return Project', () => {
        it('should process project to formalization successfully', function () {
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;
            LegalAnalysisWorkflow.tramitProcessToFormalizationPhase({
                notice,
                project,
                fileStatus: 'De acordo',
            });

            ProjectWorkflow.validateProjectPhase({
                notice,
                project,
                phase: PHASES.FORMALIZATION,
            });
        });

        it('should return project to opening tab successfully', function () {
            const notice = this.notice.notice;
            const project = this.project.legal_analisys;
            LegalAnalysisWorkflow.returnProcessToOpeningPhase({
                notice,
                project,
                documentType: DOCUMENTS.devolutionMotive,
            });

            ProjectWorkflow.validateProjectPhase({ notice, project, phase: PHASES.OPENING });
        });
    });
});
