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

    describe('Notice Details', () => {
        function openProjectList(notice, fields) {
            cy.intercept('GET', '**/editais/*/projetos', (request) => {
                request.continue((response) => {
                    Object.assign(response.body.props.notice, fields);
                });
            }).as('noticeProjects');

            ProjectWorkflow.accessProjectListByNotice(notice);
            cy.wait('@noticeProjects');
        }

        it('should expand and collapse notice details while keeping the summary visible', function () {
            // Arrange
            ProjectWorkflow.accessProjectListByNotice(this.notice.notice);
            Project.verifyDetailViewElements(false);

            // Act
            Project.clickShowAllInformationButton();

            // Assert
            Project.verifyDetailViewElements();

            // Act
            Project.clickShowAllInformationButton();

            // Assert
            Project.verifyDetailViewElements(false);
        });

        it('should display all information in detail view', function () {
            // Arrange
            const notice = this.notice.notice;
            openProjectList(notice, { monitoring_report_request_deadline: 'CICLOS_CALENDARIZADOS' });

            // Act
            Project.clickShowAllInformationButton();

            // Assert
            Project.verifyDetailViewElements();
            Project.verifyIdentificationData(notice);
        });

        it('should display budget allocation and creditor registration dates and process numbers', function () {
            // Arrange
            openProjectList(this.notice.notice, {
                budget_allocation_request_date: '2025-04-15',
                budget_allocation_nup: '27001123456202501',
                creditor_registration_request_date: '2025-05-16',
                creditor_registration_nup: '27001654321202502',
            });

            // Act
            Project.clickShowAllInformationButton();

            // Assert
            Project.verifyBudgetAndCreditorData({
                budgetDate: '15/04/2025',
                budgetNup: '27001.123456/2025-01',
                creditorDate: '16/05/2025',
                creditorNup: '27001654321202502',
            });
        });

        it('should display dashes for missing budget allocation and creditor registration data', function () {
            // Arrange
            openProjectList(this.notice.notice, {
                budget_allocation_request_date: null,
                budget_allocation_nup: null,
                creditor_registration_request_date: null,
                creditor_registration_nup: null,
            });

            // Act
            Project.clickShowAllInformationButton();

            // Assert
            Project.verifyBudgetAndCreditorData({
                budgetDate: '-',
                budgetNup: '-',
                creditorDate: '-',
                creditorNup: '-',
            });
        });
    });

    describe('Update Notice Data', () => {
        beforeEach(() => {
            cy.fixture('noticeUpdate').as('noticeUpdate');
        });

        it('should update data about notice and save', function () {
            // Arrange
            ProjectWorkflow.accessProjectListByNotice(this.notice.notice);
            Project.clickShowAllInformationButton();

            // Act
            Project.updateNoticeData(this.noticeUpdate);

            // Assert
            Project.verifySuccessMessageUpdateNoticeData();
            ProjectWorkflow.reopenNoticeDetails();
            Project.verifyNoticeManager(this.noticeUpdate);
        });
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
