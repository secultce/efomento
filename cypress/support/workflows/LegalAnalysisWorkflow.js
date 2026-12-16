import LegalAnalysisTab from '../../pages/project/legalAnalysisTab/LegalAnalysisTab.js';
import ReturnProcess from '../../pages/project/returnProcess/ReturnProcess.js';
import ProjectWorkflow from './ProjectWorkflow.js';

class LegalAnalysisWorkflow {
    accessLegalAnalysisTab({ notice, project }) {
        ProjectWorkflow.accessProjectDetails({ notice, project });
        LegalAnalysisTab.goToLegalAnalysisTab();
    }

    returnProcessToOpeningPhase(reason) {
        ReturnProcess.clickReturnProcessButton();
        ReturnProcess.fillReturnMotive(reason);
        ReturnProcess.clickSentReturnButton();
        ReturnProcess.displayModalConfirmReturn();
    }
}

export default new LegalAnalysisWorkflow();
