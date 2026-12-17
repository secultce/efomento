import '../commands.js';
import Notice from '../../pages/notice/NoticePage.js';

class NoticeWorkflow {
    gotToNoticePage() {
        Notice.visitPage();
        Notice.verifyPageLoaded();
    }

    accessNoticeProjectsList(noticeNup) {
        this.gotToNoticePage();

        Notice.searchNoticeByNup(noticeNup);
        Notice.goToNoticeDetailsPage(noticeNup);

        Notice.verifyNoticeDetailsPageIsDisplayed();
    }

    accessNoticeByNup(nup) {
        this.accessNoticeProjectsList(nup);
    }

    validateDashboardCardsAreVisible() {
        Notice.verifyDashboardCardsAreVisible();
    }

    validateAllDashBoardMetrics() {
        Notice.verifyAllDashboardMetrics();
    }

    accessNoticeDetails(nup) {
        Notice.searchNoticeByNup(nup);

        cy.url().should('match', /\/editais\/\d+\/projetos$/);
    }

    fillRequiredNoticeIdentificationData(notice) {
        Notice.openIdentificationDataForm();

        Notice.fillRequiredIdentificationDataFields({
            noticeNup: notice.noticeNup,
            instrumentType: notice.instrumentType,
            totalAmount: notice.totalAmount,
            quotaNumber: notice.quotaNumber,
        });
    }

    fillNoticeIdentificationData(notice) {
        this.gotToNoticePage();

        Notice.searchNoticeByTitle(notice.title);
        Notice.openIdentificationDataForm();

        Notice.fillIdentificationDataForm({
            noticeNup: notice.noticeNup,
            instrumentType: notice.instrumentType,
            totalAmount: notice.totalAmount,
            accompanimentManager: notice.accompanimentManager,
            managerEmail: notice.managerEmail,
            quotaNumber: notice.quotaNumber,
            publicPolicy: notice.publicPolicy,
        });
    }

    updateNoticeData(currentNotice, newNotice) {
        this.accessNoticeDetails(currentNotice.noticeNup);

        Notice.clickShowAllInformationButton();
        Notice.verifyDetailViewElements();

        Notice.updateDataAboutProcess(newNotice.noticeInstrumentType, newNotice.noticeManagerEmail);

        Notice.verifySuccessMessageUpdateNoticeData();

        Notice.verifyUpdatedDataAboutProcess(newNotice.noticeInstrumentType, newNotice.noticeManagerEmail);
    }

    uploadPaymentsReportFile(file = 'cypress/fixtures/documents/payments-report.csv') {
        this.gotToNoticePage();
        Notice.clickUploadPaymentsReportButton();
        Notice.uploadPaymentsReport(file);
    }

    uploadModifiedPaymentReport(transform) {
        cy.fixture('documents/payments-report.csv', 'utf8').then((csv) => {
            const rows = csv.trimEnd().split(/\r?\n/);
            this.uploadPaymentsReportFile({
                contents: Cypress.Buffer.from(transform(rows).join('\n')),
                fileName: 'report.csv',
                mimeType: 'text/csv',
            });
        });
    }

    validatePaidInstallment() {
        cy.getPaymentInstallment().then((installment) => {
            expect(installment).to.include({
                payment_order_number: '2026OB000025',
                payment_amount: '30.08',
                committed_amount: '30.08',
                settlement_amount: '30.08',
                amount: '30.08',
            });
            expect(installment.payment_date).to.match(/^2025-02-27/);
            expect(installment.settlement_date).to.match(/^2025-02-26/);
        });
    }

    validateRejectedPaymentReport(message) {
        Notice.verifyPaymentMessage(message);
        cy.getPaymentInstallment().should('include', { payment_date: null, payment_amount: null });
    }

    validateUnchangedPayment() {
        Notice.verifyPaymentMessage('Um problema ocorreu e os dados de pagamento não foram atualizados.');
        this.validatePaidInstallment();
    }

    validatePartialPaymentImport() {
        this.validatePaymentReportUpload();
        Notice.verifyPaymentMessage('1 projeto(s) foram ignorados');
        this.validatePaidInstallment();
    }

    preparePaymentUploadCheck() {
        this.gotToNoticePage();
        Notice.watchPaymentFilePicker();
    }

    attemptPaymentUpload() {
        Notice.clickPaymentUploadControl();
    }

    validatePaymentUploadBlocked() {
        Notice.verifyPaymentUploadBlocked();
    }

    uploadReportWithoutProcessColumn() {
        this.uploadModifiedPaymentReport(([summary, header, row]) => [
            summary,
            header.replace('Processo', 'Outra'),
            row,
        ]);
    }

    uploadReportWithUnknownNup() {
        this.uploadModifiedPaymentReport(([summary, header, row]) => [
            summary,
            header,
            row.replace('27001.501234', '99999.999999'),
        ]);
    }

    uploadReportWithMixedProjects() {
        this.uploadModifiedPaymentReport((rows) => [...rows, rows[2].replace('27001.501234', '27001.101234')]);
    }

    uploadReportWithLaterPayment() {
        this.uploadModifiedPaymentReport((rows) => rows.map((row) => row.replace('27/02/2025', '28/02/2025')));
    }

    getInitialNoticeTotal() {
        return Notice.getTotalNotices();
    }

    openIdentificationDataForm() {
        Notice.openIdentificationDataForm();
    }

    validatePaymentReportUpload() {
        Notice.verifyPaymentMessage('Importação concluída. 1 projeto(s) tiveram parcela(s) atualizada(s) com sucesso.');
    }

    validateIdentificationDataFormIsVisible() {
        Notice.verifyIdentificationDataFormIsVisible();
    }

    validateAllNoticesAreDisplayed(notice) {
        Notice.getTotalNotices().then((totalNotices) => {
            Notice.searchNoticeByNup(notice.noticeNup);
            Notice.clearNoticeSearch();

            Notice.validateAllNoticesAreDisplayed(totalNotices);
        });
    }

    validateNoticeDetailsPageUrl() {
        cy.url().should('match', /\/editais\/\d+\/projetos$/);
    }
}

export default new NoticeWorkflow();
