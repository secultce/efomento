import { elements as el, TIMEOUTS } from './elements.js';
import { elements as noticeEl } from '../notice/elements.js';
import Notice from '../notice/NoticePage.js';

class Project {
    accessProjectPage(noticeId) {
        cy.visit(`/editais/${noticeId}/projetos`);
        cy.get(noticeEl.appContainer, { timeout: TIMEOUTS.LONG }).should('be.visible');
    }

    verifyProjectListUrl() {
        cy.url({ timeout: 10000 }).should('match', /\/editais\/\d+\/projetos$/);
    }

    verifyNoticeSummary() {
        [el.noticeTitleDetail, el.noticeNupDetail, el.totalAmountDetail].forEach((selector) => {
            cy.get(selector).should('be.visible');
        });
    }

    verifyDetailViewElements(visible = true) {
        this.verifyNoticeSummary();
        const detailElements = [
            el.publicPolicyDetail,
            el.instrumentTypeDetail,
            el.accompanimentManagerDetail,
            el.budgetAllocationRequestDateDetail,
            el.valueInFullDetail,
            el.managerEmailDetail,
            el.processNumberCreditorDetail,
            el.quotaNumberDetail,
            el.processNumberBudgetAllocationDetail,
            el.budgetAllocationCreditorDateDetail,
        ];

        detailElements.forEach((selector) => {
            cy.get(selector).should(visible ? 'be.visible' : 'not.be.visible');
        });
    }

    verifyFieldValue(selector, expected) {
        cy.get(selector)
            .children(el.noticeFieldValue)
            .should('be.visible')
            .invoke('text')
            .should((text) => {
                expect(text.trim().replace(/\s+/g, ' ')).to.equal(String(expected));
            });
    }

    verifyIdentificationData(notice) {
        cy.get(el.noticeTitleDetail).should('have.text', notice.title);
        cy.get(el.noticeNupDetail).should('contain.text', notice.formattedNup);
        cy.get(el.valueInFullDetail).should('have.text', `Valor por extenso: ${notice.valueInFull}`);
        this.verifyFieldValue(el.instrumentTypeDetail, notice.instrumentType);
        this.verifyFieldValue(el.totalAmountDetail, notice.formattedAmount);
        this.verifyNoticeManager(notice);
        this.verifyFieldValue(el.quotaNumberDetail, notice.quotaNumber);
        this.verifyFieldValue(el.publicPolicyDetail, notice.publicPolicy);
    }

    verifyBudgetAndCreditorData({ budgetDate, budgetNup, creditorDate, creditorNup }) {
        this.verifyFieldValue(el.budgetAllocationRequestDateDetail, budgetDate);
        this.verifyFieldValue(el.processNumberBudgetAllocationDetail, budgetNup);
        this.verifyFieldValue(el.budgetAllocationCreditorDateDetail, creditorDate);
        this.verifyFieldValue(el.processNumberCreditorDetail, creditorNup);
    }

    clickShowAllInformationButton() {
        cy.get(el.showAllInformationButton).should('be.visible').click();
    }

    editNoticeField(selector, value) {
        cy.get(selector).children(el.noticeFieldValue).should('be.visible').click();
        cy.get(selector).find(`${el.noticeEditTextField} input`).clear();
        cy.get(selector).find(`${el.noticeEditTextField} input`).type(`${value}{enter}`);
    }

    updateNoticeData({ accompanimentManager, managerEmail }) {
        this.editNoticeField(el.accompanimentManagerDetail, accompanimentManager);
        this.editNoticeField(el.managerEmailDetail, managerEmail);
        cy.get(el.updateDataButton).should('be.enabled').click();
    }

    verifySuccessMessageUpdateNoticeData() {
        cy.get(el.successAlert, { timeout: 20000 }).contains('Dados atualizados com sucesso').should('be.visible');
    }

    verifyNoticeManager({ accompanimentManager, managerEmail }) {
        this.verifyFieldValue(el.accompanimentManagerDetail, accompanimentManager);
        this.verifyFieldValue(el.managerEmailDetail, managerEmail);
    }

    displayProjectList() {
        cy.get(el.projectList, { timeout: TIMEOUTS.DEFAULT }).should('be.visible');
    }

    goToProjectDetailsPage(projectNup) {
        const expectedNup = Notice.normalizeNup(projectNup);

        cy.get(el.projectNupProjectList)
            .filter((index, element) => {
                const currentNup = Notice.normalizeNup(Cypress.$(element).text());

                return currentNup === expectedNup;
            })
            .first()
            .should('exist')
            .closest(el.rowTableProjectList)
            .find(el.openProjectOpeningTabButton)
            .should('be.visible')
            .click();

        cy.url({ timeout: 10000 }).should('match', /\/editais\/\d+\/projetos\/\d+(?:\?tab=.*)?$/);
    }

    getProjectData() {
        return cy
            .get(el.projectList)
            .find(el.rowTableProjectList)
            .filter((_, row) => {
                const agentName = Cypress.$(row).find(el.agentNameProjectList).text().trim();
                const projectNup = this.normalizeNup(Cypress.$(row).find(el.projectNupProjectList).text());

                return agentName.length > 0 && projectNup.length > 0;
            })
            .should('have.length.greaterThan', 0)
            .first()
            .then(($row) => ({
                agentName: $row.find(el.agentNameProjectList).text().trim(),
                projectNup: $row.find(el.projectNupProjectList).text().trim(),
            }));
    }

    findProjectByProjectNup(projectNup) {
        expect(projectNup, 'NUP utilizado na busca').to.exist;

        const expectedNup = Notice.normalizeNup(projectNup);
        const projectInput = `${el.findProjectPageInput} input`;

        cy.get(projectInput, {
            timeout: TIMEOUTS.DEFAULT,
        })
            .should('be.visible')
            .clear();

        cy.get(projectInput).type(projectNup);

        cy.get(el.projectList).within(() => {
            cy.get(el.projectNupProjectList, {
                timeout: TIMEOUTS.SEARCH,
            })
                .filter((index, element) => {
                    const currentNup = Notice.normalizeNup(Cypress.$(element).text());

                    return currentNup === expectedNup;
                })
                .should('be.visible');
        });
    }

    findProjectByNonExistentProjectNup() {
        cy.get(`${el.findProjectPageInput} input`, {
            timeout: TIMEOUTS.DEFAULT,
        })
            .should('be.visible')
            .clear();

        cy.get(`${el.findProjectPageInput} input`).type('123456789012345678901', {
            delay: 50,
        });

        cy.get(el.noDataAvailableMessage, { timeout: TIMEOUTS.SEARCH }).should('be.visible');
    }

    verifySearchResultByInexistentNup() {
        cy.get(el.noDataAvailableMessage, { timeout: TIMEOUTS.SEARCH })
            .should('be.visible')
            .should('contain', 'Não foi encontrado dados para sua pesquisa');
    }

    findProjectByAgentName(agentName) {
        expect(agentName, 'Nome do agente utilizado na busca').to.be.a('string').and.not.be.empty;

        cy.intercept('GET', '**/editais/*/projetos*', (request) => {
            const url = new URL(request.url);

            if (/\/editais\/\d+\/projetos$/.test(url.pathname) && url.searchParams.get('search') === agentName) {
                request.alias = 'searchProjectsByAgent';
            }
        });

        cy.get(`${el.findProjectPageInput} input`, { timeout: TIMEOUTS.DEFAULT }).should('be.visible').clear();

        cy.get(`${el.findProjectPageInput} input`).type(agentName, { parseSpecialCharSequences: false });

        return cy.wait('@searchProjectsByAgent').its('response.statusCode').should('eq', 200);
    }

    getProjectRowByNup(projectNup) {
        const expectedNup = Notice.normalizeNup(projectNup);

        return cy
            .get(el.projectNupProjectList, {
                timeout: TIMEOUTS.SEARCH,
            })
            .filter((index, element) => {
                const currentNup = Notice.normalizeNup(Cypress.$(element).text());

                return currentNup === expectedNup;
            })
            .first()
            .should('exist')
            .closest(el.rowTableProjectList);
    }

    clickFilterPhase(phase) {
        cy.get(el.filterProjectPhaseCard).contains(phase).should('be.visible').click();
    }

    clearPhaseFilter() {
        cy.get(el.showAllAgentsButton).click();
        cy.location('search').should((search) => {
            expect(new URLSearchParams(search).has('phase'), 'filtro de fase na URL').to.be.false;
        });
    }

    validateOpeningActions() {
        cy.get(el.openingActions)
            .should('be.visible')
            .within(() => {
                cy.contains('Ações disponíveis para você').should('be.visible');
                cy.contains('p', 'Comunicação Interna').should('be.visible');
                cy.contains('p', 'Termo de Execução Cultural').should('be.visible');
                cy.get(el.createCIButton).should('be.visible');
                cy.get(el.createTCButton).should('be.visible');
                cy.get(el.reviewCIDocumentsButton).should('be.visible');
                cy.get(el.reviewTCDocumentsButton).should('be.visible');
                cy.get('button')
                    .filter((_, button) => button.textContent.trim() === 'Baixar todos')
                    .should('have.length', 2)
                    .each(($button) => expect($button).to.be.visible);
                cy.contains('button', 'Atribuir Fiscal').should('be.visible');
                cy.contains('button', 'Conferir Histórico').should('be.visible');
            });
    }

    validateFormalizationActions() {
        const documents = [
            ['Termo de Execução Cultural', 'Criar termo de execução cultural (TC)'],
            ['Extrato do Termo', 'Criar extrato do termo (ET)'],
            ['Parecer Jurídico', 'Criar parecer jurídico (PJ)'],
        ];

        cy.get(el.formalizationActions)
            .should('be.visible')
            .within(() => {
                cy.contains('Ações disponíveis para você').should('be.visible');

                documents.forEach(([title, createLabel]) => {
                    cy.contains('p', title).should('be.visible');
                    cy.contains('button', createLabel).should('be.visible');
                });

                ['Baixar todos', 'Conferir documentos'].forEach((label) => {
                    cy.get('button')
                        .filter((_, button) => button.textContent.trim() === label)
                        .should('have.length', documents.length)
                        .each(($button) => expect($button).to.be.visible);
                });
            });
    }

    validatePaymentActions() {
        cy.get(el.paymentActions)
            .should('be.visible')
            .within(() => {
                cy.contains('Ações disponíveis para você').should('be.visible');
                cy.contains('p', 'Criar Despacho de Pagamento').should('be.visible');
                cy.get(el.createDPButton).should('be.visible');
                cy.contains('button', 'Conferir Histórico').should('be.visible');
            });
    }

    validateBudgetActions() {
        cy.get(el.budgetActions)
            .should('be.visible')
            .within(() => {
                cy.contains('Ações disponíveis para você').should('be.visible');
                cy.contains('p', 'Despacho Orçamentário').should('be.visible');
                cy.get(el.createDOButton).should('be.visible');
                cy.get('button')
                    .filter((_, button) => button.textContent.trim() === 'Baixar todos')
                    .should('have.length', 1)
                    .each(($button) => expect($button).to.be.visible);
                cy.contains('button', 'Conferir Histórico').should('be.visible');
            });
    }

    validateMonitoringActions() {
        cy.get(el.monitoringActions)
            .should('be.visible')
            .within(() => {
                cy.contains('Ações disponíveis para você').should('be.visible');
                cy.contains('p', 'Status').should('be.visible');
                cy.contains('Nenhum relatório foi enviado.').should('be.visible');
                cy.get(el.monitoringReportCard).should('not.exist');
                cy.contains('button', 'Conferir histórico').should('be.visible');
            });
    }

    validateOpeningActionsAbsent() {
        cy.get(el.openingActions).should('not.exist');
    }

    validatePaymentActionsAbsent() {
        cy.get(el.paymentActions).should('not.exist');
    }

    validateBudgetActionsAbsent() {
        cy.get(el.budgetActions).should('not.exist');
    }

    validateMonitoringActionsAbsent() {
        cy.get(el.monitoringActions).should('not.exist');
    }

    validateFilterPhase(phase) {
        cy.get(el.projectPhase).contains(phase).should('be.visible');
    }

    selectProject(projectNup) {
        const expectedNup = Notice.normalizeNup(projectNup);

        cy.get(el.rowTableProjectList)
            .filter((index, row) => {
                const currentNup = Notice.normalizeNup(Cypress.$(row).find(el.projectNupProjectList).text());

                return currentNup === expectedNup;
            })
            .should('have.length', 1)
            .within(() => {
                cy.get(el.checkboxProjectList).should('be.visible').click();
            });
    }

    clickCreateDocument(documentType) {
        const { createButton, selectors } = documentType;

        cy.get(selectors.create, { timeout: TIMEOUTS.LONG }).should('be.visible').contains(createButton).click();
    }

    clickAssignSupervisorButton() {
        cy.get(el.assignSupervisorButton).should('be.enabled').click();
    }

    selectAvailableSupervisor() {
        cy.get(el.selectSupervisorSelect).click();

        return cy
            .get(el.supervisorOption)
            .first()
            .should('be.visible')
            .then(($option) => {
                const supervisorName = $option.text().trim();
                expect(supervisorName, 'Nome do fiscal selecionado').not.to.be.empty;

                cy.wrap($option).click();

                return cy.wrap(supervisorName);
            });
    }

    clickSaveSupervisorButton() {
        cy.get(el.saveSupervisorButton).should('be.enabled').click();
    }

    verifySupervisorAssignmentSaved() {
        cy.get(el.successAlert, { timeout: TIMEOUTS.LONG })
            .contains('Sucesso ao atribuir fiscal ao projeto')
            .should('be.visible');
    }

    validatePrincipalSupervisor(supervisorName) {
        cy.get(el.principalSupervisorName).filter(':visible').should('have.text', supervisorName);
    }

    clickEditDocument(documentType) {
        const { editButton, selectors } = documentType;

        cy.get(selectors.edit, { timeout: TIMEOUTS.LONG }).should('be.visible').contains(editButton).click();
    }

    saveDocument() {
        cy.get(el.saveDocumentButton, { timeout: TIMEOUTS.LONG })
            .should('be.visible')
            .and('not.be.disabled')
            .should(($button) => {
                expect($button.css('pointer-events')).to.not.equal('none');
            })
            .click();
    }

    clickCancelDocumentButton() {
        cy.get(el.cancelDocumentButton).click();
    }

    validateDocumentContent(expectedText) {
        cy.window()
            .its('tinymce.activeEditor')
            .should('exist')
            .then((editor) => {
                cy.wrap(null).should(() => {
                    expect(editor.getContent({ format: 'text' })).to.contain(expectedText);
                });
            });
    }

    validateDocumentCreated(projectNup, chip) {
        expect(projectNup, 'O NUP do projeto deve ser informado para validar o documento').to.be.a('string').and.not.be
            .empty;

        const expectedNup = Notice.normalizeNup(projectNup);

        expect(expectedNup, 'NUP normalizado').to.not.be.empty;

        cy.get(el.rowTableProjectList, {
            timeout: TIMEOUTS.LONG,
        })
            .should('be.visible')
            .should('not.have.class', 'loading')
            .filter((index, row) => {
                const text = Cypress.$(row).find(el.projectNupProjectList).text();
                const currentNup = Notice.normalizeNup(text);

                return currentNup === expectedNup;
            })
            .should('have.length', 1)
            .within(() => {
                cy.get(el.chipProjectList).contains(chip).should('be.visible');
            });
    }

    fillDocument(text) {
        cy.window({ timeout: 10000 }).then((win) => {
            cy.wrap(null, { log: false }).should(() => {
                expect(win.tinymce).to.exist;
                expect(win.tinymce.activeEditor).to.exist;
                expect(win.tinymce.activeEditor.initialized).to.be.true;
            });
        });

        cy.window().then((win) => {
            const editor = win.tinymce.activeEditor;
            editor.setContent(`<p>${text}</p>`);
            editor.focus();

            editor.selection.select(editor.getBody(), true);

            editor.execCommand('Bold');
            editor.fire('change');
            editor.save();
        });
    }

    verifySuccessMessageSaveDocument() {
        // Verify success message
        cy.get(el.successAlert, { timeout: 5000 }).contains('Documento salvo com sucesso!').should('be.visible');
    }

    validateCurrentPhase(projectNup, expectedPhase) {
        const expectedNup = Notice.normalizeNup(projectNup);

        cy.get(el.projectNupProjectList)
            .filter((index, element) => {
                const currentNup = Notice.normalizeNup(Cypress.$(element).text());

                return currentNup === expectedNup;
            })
            .first()
            .closest(el.rowTableProjectList)
            .within(() => {
                cy.get(el.projectPhase).should('be.visible').and('have.text', expectedPhase);
            });
    }

    verifySearchResultByNup(nup) {
        const expectedNup = this.normalizeNup(nup);

        cy.get(el.projectList).within(() => {
            cy.get(el.projectNupProjectList).should(($elements) => {
                expect($elements, 'projetos encontrados').to.have.length(1);

                const actualNup = this.normalizeNup($elements.eq(0).text());

                expect(actualNup, 'NUP do projeto encontrado').to.equal(expectedNup);
            });
        });
    }

    validateSelectedPhase(phase) {
        cy.contains(el.filterProjectPhaseCard, phase).should('be.visible').and('have.attr', 'data-selected', 'true');
    }

    readListedProjectNups($rows) {
        return Array.from($rows, (row) =>
            this.normalizeNup(Cypress.$(row).find(el.projectNupProjectList).text())
        ).sort();
    }

    getListedProjectNups() {
        return cy
            .get(el.projectList)
            .find(el.rowTableProjectList)
            .then(($rows) => this.readListedProjectNups($rows));
    }

    validateListedProjectNups(expectedNups) {
        cy.get(el.projectList)
            .find(el.rowTableProjectList)
            .should(($rows) => {
                expect(this.readListedProjectNups($rows), 'NUPs após limpar o filtro').to.deep.equal(expectedNups);
            });
    }

    validateListedProjectPhases(phase, expectedNups) {
        const normalizedExpectedNups = expectedNups.map((nup) => this.normalizeNup(nup)).sort();

        cy.get(el.projectList)
            .find(el.rowTableProjectList)
            .should(($rows) => {
                const actualNups = Array.from($rows, (row) => {
                    const $row = Cypress.$(row);
                    const nup = this.normalizeNup($row.find(el.projectNupProjectList).text());

                    expect($row.find(el.projectPhase).text().trim(), `fase do projeto ${nup}`).to.equal(phase);

                    return nup;
                });

                expect(actualNups.sort(), 'NUPs da lista filtrada').to.deep.equal(normalizedExpectedNups);
            });
    }

    verifySearchResultByAgent(agentName, projectNup) {
        const normalizeName = (value) => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
        const expectedWords = [...new Set((agentName.match(/\p{L}[\p{L}\p{M}]*/gu) ?? []).map(normalizeName))];
        const expectedNup = this.normalizeNup(projectNup);

        expect(expectedWords, 'Palavras do nome utilizadas na busca').to.have.length.greaterThan(0);

        cy.get(el.projectList)
            .find(el.rowTableProjectList)
            .should(($rows) => {
                expect($rows, 'Projetos encontrados').to.have.length.greaterThan(0);

                const returnedNups = [];

                $rows.each((_, row) => {
                    const actualAgent = normalizeName(Cypress.$(row).find(el.agentNameProjectList).text());

                    expectedWords.forEach((word) => {
                        expect(actualAgent, `Agente do projeto encontrado deve conter "${word}"`).to.include(word);
                    });
                    returnedNups.push(this.normalizeNup(Cypress.$(row).find(el.projectNupProjectList).text()));
                });

                expect(returnedNups, 'NUP do projeto capturado antes da busca').to.include(expectedNup);
            });
    }

    uploadBudgetAllocation(filePath) {
        cy.get(el.uploadBudgetAllocationButton).should('be.visible').click();
        cy.get(el.uploadBudgetAllocationInput).selectFile(filePath, { force: true });
    }

    validateBudgetAllocationPreview({ code, region }) {
        cy.get(el.budgetAllocationImportDialog, { timeout: TIMEOUTS.LONG })
            .should('be.visible')
            .within(() => {
                cy.contains('Informações da vinculação orçamentária').should('be.visible');
                cy.contains('td', code).closest('tr').contains('td', region).scrollIntoView();
                cy.contains('td', code).closest('tr').contains('td', region).should('be.visible');
            });
    }

    confirmBudgetAllocationImport() {
        cy.intercept('POST', '**/vinculacoes-orcamentarias/import').as('importBudgetAllocation');
        cy.get(el.budgetAllocationImportDialog).contains('button', 'Confirmar importação').click();
    }

    validateBudgetAllocationImported() {
        cy.wait('@importBudgetAllocation').its('response.statusCode').should('eq', 200);
        cy.get('.v-snackbar__content[role=status]', { timeout: TIMEOUTS.LONG })
            .should('be.visible')
            .and('contain.text', 'Importação concluída');
    }

    normalizeNup(value) {
        return String(value).replace(/\D/g, '');
    }
}

export default new Project();
