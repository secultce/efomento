import '../commands.js';
import Notice from '../../pages/notice/NoticePage.js';
import Project from '../../pages/project/ProjectPage.js';

class NoticeWorkflow {
    gotToNoticePage() {
        Notice.visitPage();
        Notice.verifyPageLoaded();
    }

    accessNoticeProjectsList(noticeNup) {
        this.gotToNoticePage();

        Notice.searchNoticeByNup(noticeNup);
        Notice.goToNoticeDetailsPage(noticeNup);

        Project.verifyProjectListUrl();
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

    uploadPaymentsReportFile() {
        this.gotToNoticePage();

        Notice.clickUploadPaymentsReportButton();

        Notice.uploadPaymentsReport();
    }

    getInitialNoticeTotal() {
        return Notice.getTotalNotices();
    }

    openIdentificationDataForm() {
        Notice.openIdentificationDataForm();
    }

    validatePaymentReportUpload() {
        Notice.displaySuccessMessagePaymentReportUploaded();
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
}

export default new NoticeWorkflow();
