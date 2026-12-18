import ProjectWorkflow from './ProjectWorkflow.js';
import { DOCUMENTS } from '../constants/documents.js';
import { PHASES } from '../constants/phases.js';
import BudgetTab from '../../pages/project/budget/BudgetTab.js';
import DocumentWorkflow from './DocumentWorkflow.js';
import Project from '../../pages/project/ProjectPage.js';
import Tramit from '../../pages/project/processTramit/ProcessTramit.js';
import ReturnProcess from '../../pages/project/returnProcess/ReturnProcess.js';

class BudgetWorkflows {
    accessBudgetOpinionTab() {
        BudgetTab.goToBudgetTab();
        BudgetTab.validatePage();
    }

    createBudgetOpinion({ notice, project }) {
        DocumentWorkflow.create({ notice, project, phase: PHASES.BUDGET, documentType: DOCUMENTS.budgetOrder });
        Project.validateDocumentCreated(project.nup, DOCUMENTS.budgetOrder.chip);
    }

    openBudget(context) {
        ProjectWorkflow.accessProjectByNup(context);
        this.accessBudgetOpinionTab();
    }

    openBudgetWithOpinion(context) {
        this.createBudgetOpinion(context);
        this.openBudget(context);
        BudgetTab.validateOpinion();
    }

    attemptInvalidTransfer() {
        Tramit.clickTramitButton();
        Tramit.confirmTramit();
    }

    prepareInstallmentWithMissingFields(context, missingFields) {
        if (missingFields.missingOpinion) {
            this.openBudget(context);
        } else {
            this.openBudgetWithOpinion(context);
        }
        BudgetTab.fillInstallment({
            quotaNumber: missingFields.missingNumber ? undefined : context.notice.quotaNumber,
            installmentAmount: missingFields.missingAmount ? undefined : context.notice.installmentAmount,
        });
        BudgetTab.prepareMissingFields(missingFields);
    }

    correctAndTramitInstallment(installment) {
        BudgetTab.fillInstallment(installment);
        BudgetTab.validateNoFieldErrors();
        Tramit.tramit();
    }

    saveInstallment(installment) {
        BudgetTab.fillInstallment(installment);
        BudgetTab.save();
    }

    verifyInstallmentAfterReload(installment) {
        cy.reload();
        this.accessBudgetOpinionTab();
        BudgetTab.validateInstallment(installment);
    }

    processProjectToPaymentPhase(installment) {
        BudgetTab.fillInstallment(installment);
        Tramit.tramit();
    }

    returnProjectToFormalizationPhase() {
        ReturnProcess.retunProcesss(DOCUMENTS.devolutionMotive);
    }
}

export default new BudgetWorkflows();
