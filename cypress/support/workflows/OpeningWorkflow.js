import '../commands.js';
import { DOCUMENTS } from '../constants/documents.js';
import OpeningTab from '../../pages/project/openingTab/OpeningTab.js';
import ProcessTramit from '../../pages/project/processTramit/ProcessTramit.js';
import ProjectWorkflow from './ProjectWorkflow.js';
import DocumentWorkflow from './DocumentWorkflow.js';

class OpeningWorkflow {
    createCI({ notice, project, phase }) {
        DocumentWorkflow.create({
            notice,
            project,
            phase,
            documentType: DOCUMENTS.ci,
        });
    }

    createCulturalExecutionTerm({ notice, project, phase }) {
        DocumentWorkflow.create({
            notice,
            project,
            phase,
            documentType: {
                ...DOCUMENTS.executionTerm,
                selectors: {
                    create: '[data-cy="create-tc-button"]',
                    edit: '[data-cy="edit-tc-button"]',
                },
            },
        });
    }

    accessOpeningTab({ notice, project }) {
        ProjectWorkflow.accessProjectDetails({
            notice,
            project,
        });

        OpeningTab.goToOpeningTab();
        OpeningTab.validatePage();
    }

    tramitWithMissingDocuments({ role, notice, project, missingDocuments, presentDocuments = [] }) {
        this.accessOpeningTab({ role, notice, project });

        ProcessTramit.clickTramitButton();
        ProcessTramit.confirmTramit();
        ProcessTramit.displayMissingDocumentsError(missingDocuments, presentDocuments);
    }

    tramitWithRequiredDocuments({ notice, project }) {
        this.accessOpeningTab({ notice, project });
        ProcessTramit.tramit();
    }
}

export default new OpeningWorkflow();
