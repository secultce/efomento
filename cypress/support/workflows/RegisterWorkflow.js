import Register from '../../pages/groups/Register.js';

class RegisterWorkflow {
    openRegistration() {
        Register.visit();
        Register.open();
    }

    newUser(user) {
        const id = String(Date.now());
        return {
            ...user,
            name: user.updatedName,
            email: user.updatedEmail.replace('@', `+${id}@`),
            cpf: id.slice(-11),
            registrationNumber: id,
        };
    }

    fillOptional({ cpf, registrationNumber }) {
        Register.fillCpf(cpf);
        Register.fillRegistration(registrationNumber);
    }

    registerWithIdentifiers(user) {
        this.fillRequired(user);
        this.fillOptional(user);
        Register.submit();
        Register.verifySuccess();
        Register.dismissSuccess();
    }

    fillRequired({ name, email, password, role }, confirmation = password) {
        Register.fillIdentity(name, email);
        Register.fillPassword(password);
        Register.confirmPassword(confirmation);
        Register.selectRole(role);
    }

    cancelAndReopen() {
        Register.cancel();
        Register.open();
    }

    verifyRegistration(user) {
        Register.verifySuccess();
        Register.reloadUserList();
        Register.verifyUser(user);
    }
}

export default new RegisterWorkflow();
