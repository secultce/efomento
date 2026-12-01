import { PHASES } from '../../../support/constants/phases.js';
import Project from '../../../pages/project/ProjectPage';
import ProjectWorkflow from '../../../support/workflows/ProjectWorkflow';

describe('Project Page', () => {
    beforeEach(() => {
        cy.resetCypressData();
        cy.loginByRole('fomentation');

        cy.fixture('users').as('user');
        cy.fixture('notices').as('notice');
        cy.fixture('projects').as('project');
    });

    describe('Search Functionality', () => {
        beforeEach(function () {
            ProjectWorkflow.accessProjectListByNotice(this.notice.notice);
        });

        it('should search for a project by project NUP', function () {
            // Arrange
            const project = this.project.opening;

            // Act
            Project.findProjectByProjectNup(project.nup);

            // Assert
            Project.verifySearchResultByNup(project.nup);
        });

        it('should return no results for an invalid process number', function () {
            // Act
            Project.findProjectByNonExistentProjectNup();

            // Assert
            Project.verifySearchResultByInexistentNup();
        });

        it('should search for a project by agent name', function () {
            // Arrange
            Project.getProjectData().then(({ agentName, projectNup }) => {
                // Act
                Project.findProjectByAgentName(agentName);

                // Assert
                Project.verifySearchResultByAgent(agentName, projectNup);
            });
        });
    });

    describe('Filter Functionality', () => {
        it('should filter projects in Opening Phase', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.opening;
            const phase = PHASES.OPENING;

            ProjectWorkflow.accessProjectListByNotice(notice);
            Project.validateOpeningActionsAbsent();

            // Act
            ProjectWorkflow.filterByPhase(phase);

            // Assert
            ProjectWorkflow.validateProjectsFilteredByPhase({ project, phase, phaseQuery: 'abertura' });
            Project.validateOpeningActions();

            Project.clearPhaseFilter();
            Project.getProjectRowByNup(this.project.legal_analisys.nup).should('be.visible');
            Project.validateOpeningActionsAbsent();
        });

        it('should filter projects in Payment Phase', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.payment;
            const phase = PHASES.PAYMENT;

            ProjectWorkflow.accessProjectListByNotice(notice);
            Project.validatePaymentActionsAbsent();

            // Act
            ProjectWorkflow.filterByPhase(phase);

            // Assert
            ProjectWorkflow.validateProjectsFilteredByPhase({ project, phase, phaseQuery: 'pagamento' });
            Project.validatePaymentActions();

            Project.clearPhaseFilter();
            Project.getProjectRowByNup(this.project.legal_analisys.nup).should('be.visible');
            Project.validatePaymentActionsAbsent();
        });

        it.only('should filter projects in Budgetary Phase', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.budgetary;
            const phase = PHASES.BUDGET;

            ProjectWorkflow.accessProjectListByNotice(notice);
            Project.validateBudgetActionsAbsent();

            // Act
            ProjectWorkflow.filterByPhase(phase);

            // Assert
            ProjectWorkflow.validateProjectsFilteredByPhase({ project, phase, phaseQuery: 'orcamento' });
            Project.validateBudgetActions();

            Project.clearPhaseFilter();
            Project.getProjectRowByNup(this.project.legal_analisys.nup).should('be.visible');
            // Project.validateBudgetActionsAbsent();
        });
    });

    describe('Supervisor Assignment', () => {
        it('should display the assigned supervisor in the opening project details', function () {
            // Arrange
            const notice = this.notice.notice;
            const project = this.project.opening;

            ProjectWorkflow.accessProjectListByNotice(notice);

            // Act
            ProjectWorkflow.assignSupervisor({
                project,
                phase: PHASES.OPENING,
            }).then((supervisorName) => {
                // Assert
                ProjectWorkflow.validateSupervisorAssigned({ notice, project, supervisorName });
            });
        });
    });
});
