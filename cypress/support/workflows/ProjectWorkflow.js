import '../commands.js';
import Project from '../../pages/project/ProjectPage.js';
import NoticeWorkflow from '../workflows/NoticeWorkflow.js';

class ProjectWorkflow {
    accessProjectListByNotice(notice) {
        NoticeWorkflow.accessNoticeProjectsList(notice.noticeNup);
    }

    accessProjectDetails({ notice, project }) {
        this.accessProjectListByNotice(notice);

        Project.findProjectByProjectNup(project.nup ?? project.projectNup);
        Project.goToProjectDetailsPage(project.nup ?? project.projectNup);
    }

    accessProjectByNup({ notice, project }) {
        this.accessProjectDetails({ notice, project });
    }

    validateBudgetAllocationUploaded({ project }) {
        Project.findProjectByProjectNup(project.nup ?? project.projectNup);
        Project.goToProjectDetailsPage(project.nup ?? project.projectNup);

        Project.validateBudgetAllocationUploaded();
    }

    filterByPhase(phase) {
        Project.clickFilterPhase(phase);
    }

    validateProjectsFilteredByPhase({ expectedNups, phase, phaseQuery }) {
        Project.validateSelectedPhase(phase);
        cy.location('search').should((search) => {
            expect(new URLSearchParams(search).get('phase'), 'fase na URL').to.equal(phaseQuery);
        });
        Project.validateListedProjectPhases(phase, expectedNups);
    }

    clearPhaseFilterAndValidateProjectList(expectedNups) {
        Project.clearPhaseFilter();
        Project.validateListedProjectNups(expectedNups);
        Project.validateOpeningActionsAbsent();
    }

    validateProjectPhase({ notice, project, phase }) {
        cy.reload();

        NoticeWorkflow.accessNoticeProjectsList(notice.noticeNup);

        Project.findProjectByProjectNup(project.nup ?? project.projectNup);
        Project.validateCurrentPhase(project.nup ?? project.projectNup, phase);
    }

    validateDocumentCreated({ project, documentType }) {
        cy.reload();

        Project.findProjectByProjectNup(project.nup ?? project.projectNup);
        Project.selectProject(project.nup ?? project.projectNup);

        Project.clickEditDocument(documentType);
        Project.validateDocumentContent(documentType.text);
        Project.clickCancelDocumentButton();

        Project.validateDocumentCreated(project.nup ?? project.projectNup, documentType.chip);
    }

    assignSupervisor({ project, phase }) {
        const projectNup = project.nup ?? project.projectNup;

        this.filterByPhase(phase);
        Project.findProjectByProjectNup(projectNup);
        Project.validateCurrentPhase(projectNup, phase);
        Project.selectProject(projectNup);
        Project.clickAssignSupervisorButton();

        return Project.selectAvailableSupervisor().then((supervisorName) => {
            Project.clickSaveSupervisorButton();
            Project.verifySupervisorAssignmentSaved();

            return cy.wrap(supervisorName);
        });
    }

    validateSupervisorAssigned({ notice, project, supervisorName }) {
        this.accessProjectDetails({ notice, project });
        Project.validatePrincipalSupervisor(supervisorName);
    }
}

export default new ProjectWorkflow();
