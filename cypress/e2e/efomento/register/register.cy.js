import Login from '../../../pages/auth/Login.js';
import Register from '../../../pages/groups/Register.js';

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
});
