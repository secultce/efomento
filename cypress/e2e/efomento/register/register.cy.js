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
    });
});
