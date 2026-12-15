import FormalizationTab from '../../pages/project/formalizationTab/FormalizationTab.js';
import ReturnProcess from '../../pages/project/returnProcess/ReturnProcess.js';
import ProjectWorkflow from './ProjectWorkflow.js';
import Tramit from '../../pages/project/processTramit/ProcessTramit.js';

class FormalizationWorkflow {
    accessFormalizationTab({ notice, project }) {
        ProjectWorkflow.accessProjectDetails({ notice, project });
        FormalizationTab.goToFormalizationTab();
    }

    processProjectToBudgetaryPhase() {
        FormalizationTab.fillRequiredFields();
        Tramit.tramit();
    }

    returnProcessToLegalAnalysis(reason) {
        ReturnProcess.clickReturnProcessButton();
        ReturnProcess.fillReturnMotive(reason);
        ReturnProcess.clickSentReturnButton();
        ReturnProcess.displayModalConfirmReturn();
    }
}

export default new FormalizationWorkflow();
