import Login from '../../../pages/auth/Login.js';
import Notice from '../../../pages/notice/NoticePage.js';
import LoginWorkflow from '../../../support/workflows/LoginWorkflow.js';
import Register from '../../../pages/groups/Register.js';
import RegisterWorkflow from '../../../support/workflows/RegisterWorkflow.js';

describe('User registration', () => {
    beforeEach(() => {
        // Arrange
        cy.resetCypressData();
    });

    describe('Access control', () => {
        it('should deny registration access to unauthorized users', () => {
            // Arrange
            cy.loginByRole('fomentation');

            // Act
            Register.visit({ failOnStatusCode: false });

            // Assert
            Register.verifyAccessDenied();
        });

        it('should redirect unauthenticated users to login', () => {
            // Act
            Register.visit();

            // Assert
            Login.validateUnloggedUserRedirectsToLogin();
        });
    });

    describe('Registration form', () => {
        beforeEach(() => {
            cy.loginByRole('administrator');
            cy.fixture('users')
                .its('fomentation')
                .as('user')
                .then((user) => RegisterWorkflow.newUser(user))
                .as('newUser');
            RegisterWorkflow.openRegistration();
        });

        describe('Field validation', () => {
            it('should reject a password shorter than the minimum length', function () {
                // Arrange
                RegisterWorkflow.fillRequired({ ...this.newUser, password: this.user.invalidPassword });

                // Act
                Register.submit();

                // Assert
                Register.verifyShortPassword();
            });

            it('should prevent registration when passwords do not match', function () {
                // Arrange
                Register.watchSubmissions();
                RegisterWorkflow.fillRequired(this.newUser, this.user.invalidPassword);

                // Act
                Register.submit();

                // Assert
                Register.verifyBlockedSubmission();
            });

            describe('Duplicate identifiers', () => {
                beforeEach(function () {
                    RegisterWorkflow.registerWithIdentifiers(this.newUser);
                    Register.open();
                    RegisterWorkflow.fillRequired(RegisterWorkflow.newUser(this.user));
                });

                it('should reject an existing CPF', function () {
                    // Arrange
                    Register.fillCpf(this.newUser.cpf);

                    // Act
                    Register.submit();

                    // Assert
                    Register.verifyDuplicateCpf();
                });

                it('should reject an existing registration number', function () {
                    // Arrange
                    Register.fillRegistration(this.newUser.registrationNumber);

                    // Act
                    Register.submit();

                    // Assert
                    Register.verifyDuplicateRegistration();
                });
            });

            it('should require name, email, password, confirmation and role', function () {
                // Act
                Register.submit();

                // Assert
                Register.verifyRequiredFields();
            });

            it('should format the CPF as the user types', function () {
                // Act
                Register.fillCpf(this.user.cpf);

                // Assert
                Register.verifyCpf(this.user.formattedCpf);
            });

            it('should clear entered data and validation errors on cancellation', function () {
                // Arrange
                RegisterWorkflow.fillRequired(this.user, this.user.invalidPassword);
                RegisterWorkflow.fillOptional(this.user);
                Register.verifyMismatch();

                // Act
                RegisterWorkflow.cancelAndReopen();

                // Assert
                Register.verifyEmptyForm();
            });

            it('should reject an existing email and preserve the form for correction', function () {
                // Arrange
                RegisterWorkflow.fillRequired(this.user);

                // Act
                Register.submit();

                // Assert
                Register.verifyDuplicateEmail(this.user.name);
            });

            it('should reject an invalid email', function () {
                // Arrange
                RegisterWorkflow.fillRequired({ ...this.user, email: this.user.invalidEmail });

                // Act
                Register.submit();

                // Assert
                Register.verifyInvalidEmail();
            });

            it('should reject photos over 10 MB before upload', function () {
                // Arrange
                const photo = {
                    contents: Cypress.Buffer.alloc(10 * 1024 * 1024 + 1),
                    fileName: 'large.png',
                    mimeType: 'image/png',
                };

                // Act
                Register.selectPhoto(photo);

                // Assert
                Register.verifyOversizedPhotoRejected();
            });

            it('should clear the mismatch error when the confirmation is corrected', function () {
                // Arrange
                RegisterWorkflow.fillRequired(this.user, this.user.invalidPassword);
                Register.submit();
                Register.verifyMismatch();

                // Act
                Register.confirmPassword(this.user.password);

                // Assert
                Register.verifyConfirmationAccepted();
            });
        });

        describe('Successful registration', () => {
            it('should save the user with the selected role', function () {
                // Arrange
                RegisterWorkflow.fillRequired(this.newUser);

                // Act
                Register.submit();

                // Assert
                RegisterWorkflow.verifyRegistration(this.newUser);
            });

            it('should register a user with all fields filled', function () {
                // Arrange
                RegisterWorkflow.fillRequired(this.newUser);
                RegisterWorkflow.fillOptional(this.newUser);
                Register.selectPhoto(this.user.photo);

                // Act
                Register.submit();

                // Assert
                RegisterWorkflow.verifyRegistration(this.newUser);
                Register.verifyAvatar(this.newUser.email);
            });

            it('should register a user with a valid profile photo', function () {
                // Arrange
                RegisterWorkflow.fillRequired(this.newUser);
                Register.selectPhoto(this.user.photo);

                // Act
                Register.submit();

                // Assert
                RegisterWorkflow.verifyRegistration(this.newUser);
                Register.verifyAvatar(this.newUser.email);
            });

            it('should register a user after correcting a duplicate email', function () {
                // Arrange
                RegisterWorkflow.fillRequired({ ...this.newUser, email: this.user.email });
                Register.submit();
                Register.verifyDuplicateEmail(this.newUser.name);

                // Act
                Register.replaceEmail(this.newUser.email);
                Register.submit();

                // Assert
                RegisterWorkflow.verifyRegistration(this.newUser);
            });

            it('should allow a newly registered user to sign in', function () {
                // Arrange
                RegisterWorkflow.fillRequired(this.newUser);
                Register.submit();
                Register.verifySuccess();
                Register.dismissSuccess();
                LoginWorkflow.logout();
                Login.validateLogoutRedirectsToLoginPage();

                // Act
                LoginWorkflow.login(this.newUser.email, this.newUser.password);
                LoginWorkflow.completeTwoFactorAuthentication();

                // Assert
                Login.verifyRedirectedToNoticesPage();
                Notice.verifyLoggedUserDisplayedInHeader(this.newUser.name);
            });
        });
    });
});
