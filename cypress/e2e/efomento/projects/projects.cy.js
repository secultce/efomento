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
        beforeEach(function () {
            cy.fixture('openingTramit').as('openingTramit');
            cy.fixture('formalizationTramit').as('formalizationTramit');
            ProjectWorkflow.accessProjectListByNotice(this.notice.notice);
            Project.validateOpeningActionsAbsent();
            Project.getListedProjectNups().as('unfilteredNups', { type: 'static' });
        });

        it('should filter projects in Opening Phase', function () {
            // Arrange
            const expectedNups = [this.project.opening.nup, ...Object.values(this.openingTramit).map(({ nup }) => nup)];
            const phase = PHASES.OPENING;

            // Act
            ProjectWorkflow.filterByPhase(phase);

            // Assert
            ProjectWorkflow.validateProjectsFilteredByPhase({ expectedNups, phase, phaseQuery: 'abertura' });
            Project.validateOpeningActions();

            ProjectWorkflow.clearPhaseFilterAndValidateProjectList(this.unfilteredNups);
        });

        it('should filter projects in Legal Analysis Phase', function () {
            // Arrange
            const expectedNups = [this.project.legal_analisys.nup];
            const phase = PHASES.LEGAL_ANALYSIS;

            // Act
            ProjectWorkflow.filterByPhase(phase);

            // Assert
            ProjectWorkflow.validateProjectsFilteredByPhase({ expectedNups, phase, phaseQuery: 'analise_juridica' });
            Project.validateOpeningActionsAbsent();

            ProjectWorkflow.clearPhaseFilterAndValidateProjectList(this.unfilteredNups);
        });

        it('should filter projects in Formalization Phase', function () {
            // Arrange
            const expectedNups = [
                this.project.formalization.nup,
                ...Object.values(this.formalizationTramit).map(({ nup }) => nup),
            ];
            const phase = PHASES.FORMALIZATION;

            // Act
            ProjectWorkflow.filterByPhase(phase);

            // Assert
            ProjectWorkflow.validateProjectsFilteredByPhase({ expectedNups, phase, phaseQuery: 'formalizacao' });
            Project.validateFormalizationActions();

            ProjectWorkflow.clearPhaseFilterAndValidateProjectList(this.unfilteredNups);
        });

        it('should filter projects in Payment Phase', function () {
            // Arrange
            const expectedNups = [this.project.payment.nup];
            const phase = PHASES.PAYMENT;

            Project.validatePaymentActionsAbsent();

            // Act
            ProjectWorkflow.filterByPhase(phase);

            // Assert
            ProjectWorkflow.validateProjectsFilteredByPhase({ expectedNups, phase, phaseQuery: 'pagamento' });
            Project.validatePaymentActions();

            ProjectWorkflow.clearPhaseFilterAndValidateProjectList(this.unfilteredNups);
            Project.validatePaymentActionsAbsent();
        });

        it('should filter projects in Budgetary Phase', function () {
            // Arrange
            const expectedNups = [this.project.budgetary.nup];
            const phase = PHASES.BUDGET;

            Project.validateBudgetActionsAbsent();

            // Act
            ProjectWorkflow.filterByPhase(phase);

            // Assert
            ProjectWorkflow.validateProjectsFilteredByPhase({ expectedNups, phase, phaseQuery: 'orcamento' });
            Project.validateBudgetActions();

            ProjectWorkflow.clearPhaseFilterAndValidateProjectList(this.unfilteredNups);
            Project.validateBudgetActionsAbsent();
        });

        it('should hide Budgetary actions when switching phases and restore them when returning', function () {
            // Arrange
            const budgetFilter = {
                expectedNups: [this.project.budgetary.nup],
                phase: PHASES.BUDGET,
                phaseQuery: 'orcamento',
            };

            ProjectWorkflow.filterByPhase(budgetFilter.phase);
            ProjectWorkflow.validateProjectsFilteredByPhase(budgetFilter);
            Project.validateBudgetActions();

            // Act and assert: switch directly to another phase without clearing the filter.
            ProjectWorkflow.filterByPhase(PHASES.PAYMENT);
            ProjectWorkflow.validateProjectsFilteredByPhase({
                expectedNups: [this.project.payment.nup],
                phase: PHASES.PAYMENT,
                phaseQuery: 'pagamento',
            });
            Project.validateBudgetActionsAbsent();

            ProjectWorkflow.filterByPhase(budgetFilter.phase);
            ProjectWorkflow.validateProjectsFilteredByPhase(budgetFilter);
            Project.validateBudgetActions();
        });

        it('should filter projects in Monitoring Phase', function () {
            // Arrange
            const expectedNups = [this.project.monitoring.nup];
            const phase = PHASES.MONITORING;

            Project.validateMonitoringActionsAbsent();

            // Act
            ProjectWorkflow.filterByPhase(phase);

            // Assert
            ProjectWorkflow.validateProjectsFilteredByPhase({ expectedNups, phase, phaseQuery: 'monitoramento' });
            Project.validateMonitoringActions();

            ProjectWorkflow.clearPhaseFilterAndValidateProjectList(this.unfilteredNups);
            Project.validateMonitoringActionsAbsent();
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
