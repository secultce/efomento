import BudgetTab from '../../../pages/project/budget/BudgetTab.js';
import PaymentWorkflow from '../../../support/workflows/PaymentWorkflow.js';
import { DOCUMENTS } from '../../../support/constants/documents.js';
import { PHASES } from '../../../support/constants/phases.js';
import BudgetWorkflow from '../../../support/workflows/BudgetWorkflow.js';
import ProjectWorkflow from '../../../support/workflows/ProjectWorkflow.js';

describe('Budget', () => {
    beforeEach(() => {
        cy.resetCypressData();

        cy.fixture('notices').as('notice');
        cy.fixture('projects').as('project');
    });

    beforeEach(function () {
        this.budget = { notice: this.notice.notice, project: this.project.budgetary };
    });

    describe('Installment', () => {
        beforeEach(function () {
            this.installment = { ...this.budget.notice, requestDate: '2026-01-15' };
        });

        it('should block an empty form', function () {
            // Arrange
            cy.loginByRole('budgetary');
            const missingFields = {
                missingOpinion: true,
                missingNumber: true,
                missingAmount: true,
            };
            BudgetWorkflow.prepareInstallmentWithMissingFields(this.budget, missingFields);

            // Act
            BudgetWorkflow.attemptInvalidTransfer();

            // Assert
            BudgetTab.validateRequiredErrors(missingFields);
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.BUDGET });
        });

        it('should require the budget opinion', function () {
            // Arrange
            cy.loginByRole('budgetary');
            const missingFields = { missingOpinion: true };
            BudgetWorkflow.prepareInstallmentWithMissingFields(this.budget, missingFields);

            // Act
            BudgetWorkflow.attemptInvalidTransfer();

            // Assert
            BudgetTab.validateRequiredErrors(missingFields);
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.BUDGET });
        });

        it('should require the installment number', function () {
            // Arrange
            cy.loginByRole('budgetary');
            const missingFields = { missingNumber: true };
            BudgetWorkflow.prepareInstallmentWithMissingFields(this.budget, missingFields);

            // Act
            BudgetWorkflow.attemptInvalidTransfer();

            // Assert
            BudgetTab.validateRequiredErrors(missingFields);
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.BUDGET });
        });

        it('should require the installment amount', function () {
            // Arrange
            cy.loginByRole('budgetary');
            const missingFields = { missingAmount: true };
            BudgetWorkflow.prepareInstallmentWithMissingFields(this.budget, missingFields);

            // Act
            BudgetWorkflow.attemptInvalidTransfer();

            // Assert
            BudgetTab.validateRequiredErrors(missingFields);
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.BUDGET });
        });

        it('should require the installment amount to be greater than zero', function () {
            // Arrange
            cy.loginByRole('budgetary');
            BudgetWorkflow.prepareInstallmentWithMissingFields(this.budget, { missingAmount: true });
            BudgetTab.fillInstallment({ installmentAmount: 0 });

            // Act
            BudgetWorkflow.attemptInvalidTransfer();

            // Assert
            BudgetTab.validateSnackbarMessage('O valor da parcela deve ser maior que zero.');
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.BUDGET });
        });

        it('should clear validation errors and advance after correction', function () {
            // Arrange
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            const missingFields = { missingNumber: true, missingAmount: true };
            BudgetTab.prepareMissingFields(missingFields);
            BudgetWorkflow.attemptInvalidTransfer();
            BudgetTab.validateRequiredErrors(missingFields);

            // Act
            BudgetWorkflow.correctAndTramitInstallment(this.installment);

            // Assert
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.PAYMENT });
        });

        it('should save without advancing the project', function () {
            // Arrange
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);

            // Act
            BudgetWorkflow.saveInstallment(this.installment);

            // Assert
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.BUDGET });
        });

        it('should retain installment data after reload', function () {
            // Arrange
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            cy.intercept('POST', '**/projetos/*/orcamento').as('createBudget');

            // Act
            BudgetWorkflow.saveInstallment(this.installment);

            // Assert
            cy.wait('@createBudget');
            BudgetWorkflow.verifyInstallmentAfterReload(this.installment);
        });

        it('should persist edits to a saved installment', function () {
            // Arrange
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            BudgetWorkflow.saveInstallment(this.installment);
            BudgetWorkflow.verifyInstallmentAfterReload(this.installment);
            const updatedInstallment = {
                quotaNumber: 2,
                installmentAmount: 125075,
                requestDate: '2026-01-16',
            };

            // Act
            BudgetWorkflow.saveInstallment(updatedInstallment);

            // Assert
            BudgetWorkflow.verifyInstallmentAfterReload(updatedInstallment);
        });

        it('should display the transferred installment in Payment', function () {
            // Arrange
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);

            // Act
            BudgetWorkflow.processProjectToPaymentPhase(this.installment);

            // Assert
            cy.loginByRole('financial');
            PaymentWorkflow.validateTransferredInstallment(this.budget, this.installment);
        });

        it('should prevent unauthorized roles from persisting budget changes', function () {
            // Arrange
            const unauthorizedRoles = [
                'fomentation',
                'legal_analisys',
                'formalization',
                'financial',
                'coord_monitoring',
            ];
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            BudgetWorkflow.saveInstallment(this.installment);

            cy.wrap(unauthorizedRoles).each((role) => {
                cy.log(role);
                cy.loginByRole(role);
                BudgetWorkflow.openBudget(this.budget);
                BudgetTab.validateInstallment(this.installment);

                // Act
                BudgetTab.attemptInstallmentChange(2);

                // Assert
                BudgetWorkflow.verifyInstallmentAfterReload(this.installment);
            });
        });
    });

    describe('Generate Documents', () => {
        it('should create budget order', function () {
            // Arrange
            cy.loginByRole('budgetary');

            // Act
            BudgetWorkflow.createBudgetOpinion(this.budget);

            // Assert
            ProjectWorkflow.validateDocumentCreated({
                project: this.budget.project,
                documentType: DOCUMENTS.budgetOrder,
            });
        });
    });

    describe('Process and Return Project', () => {
        it('should process project to payment phase', function () {
            // Arrange
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);

            // Act
            BudgetWorkflow.processProjectToPaymentPhase(this.budget.notice);

            // Assert
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.PAYMENT });
        });

        it('should return project to formalization phase', function () {
            // Arrange
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudget(this.budget);

            // Act
            BudgetWorkflow.returnProjectToFormalizationPhase();

            // Assert
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.FORMALIZATION });
        });
    });
});
