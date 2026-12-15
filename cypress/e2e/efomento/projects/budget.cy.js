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
            cy.loginByRole('budgetary');
            BudgetWorkflow.tramitWithMissingFields(this.budget, {
                missingOpinion: true,
                missingNumber: true,
                missingAmount: true,
            });
        });

        it('should require the budget opinion', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.tramitWithMissingFields(this.budget, { missingOpinion: true });
        });

        it('should require the installment number', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.tramitWithMissingFields(this.budget, { missingNumber: true });
        });

        it('should require the installment amount', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.tramitWithMissingFields(this.budget, { missingAmount: true });
        });

        it('should clear validation errors and advance after correction', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            BudgetWorkflow.correctAndTramitInstallment(this.installment);
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.PAYMENT });
        });

        it('should save without advancing the project', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            BudgetWorkflow.saveInstallment(this.installment);
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.BUDGET });
        });

        it('should retain installment data after reload', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            BudgetWorkflow.saveAndVerifyInstallmentAfterReload(this.installment);
        });

        it('should persist edits to a saved installment', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            BudgetWorkflow.saveAndVerifyInstallmentAfterReload(this.installment);
            BudgetWorkflow.saveAndVerifyInstallmentAfterReload({
                quotaNumber: 2,
                installmentAmount: 125075,
                requestDate: '2026-01-16',
            });
        });

        it('should display the transferred installment in Payment', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            BudgetWorkflow.processProjectToPaymentPhase(this.installment);

            cy.loginByRole('financial');
            PaymentWorkflow.validateTransferredInstallment(this.budget, this.installment);
        });

        it('should prevent the financial role from editing the budget', function () {
            cy.loginByRole('financial');
            BudgetWorkflow.validateReadOnlyBudget(this.budget);
        });
    });

    describe('Generate Documents', () => {
        it('should create budget order', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.createBudgetOpinion(this.budget);
            ProjectWorkflow.validateDocumentCreated({
                project: this.budget.project,
                documentType: DOCUMENTS.budgetOrder,
            });
        });
    });

    describe('Process and Return Project', () => {
        it('should process project to payment phase', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.openBudgetWithOpinion(this.budget);
            BudgetWorkflow.processProjectToPaymentPhase(this.budget.notice);
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.PAYMENT });
        });

        it('should return project to formalization phase', function () {
            cy.loginByRole('budgetary');
            BudgetWorkflow.returnProjectToFormalizationPhase(this.budget);
            ProjectWorkflow.validateProjectPhase({ ...this.budget, phase: PHASES.FORMALIZATION });
        });
    });
});
