export const DOCUMENTS = {
    executionTerm: {
        createButton: 'Criar termo de execução cultural',
        editButton: 'Editar termo de execução cultural',
        chip: 'TC',
        text: 'Texto para o Termo de Execução Cultural',
        selectors: {
            create: '[data-cy="create-document-button"]',
            edit: '[data-cy="edit-document-button"]',
        },
    },
    summaryTerm: {
        createButton: 'Criar extrato do termo ',
        editButton: 'Editar extrato do termo',
        chip: 'ET',
        text: 'Texto para o Extrato do Termo',
        selectors: {
            create: '[data-cy="create-document-button"]',
            edit: '[data-cy="edit-document-button"]',
        },
    },
    legalOpinion: {
        createButton: 'Criar parecer jurídico',
        editButton: 'Editar parecer',
        chip: 'PJ',
        text: 'Texto para o Parecer Jurídico',
        selectors: {
            create: '[data-cy="create-document-button"]',
            edit: '[data-cy="edit-document-button"]',
        },
    },
    ci: {
        createButton: 'Criar comunicação interna (CI)',
        editButton: 'Editar comunicação interna (CI)',
        chip: 'CI',
        text: 'Texto para o CI',
        selectors: {
            create: '[data-cy="create-ci-button"]',
            edit: '[data-cy="edit-ci-button"]',
        },
    },
    budgetOrder: {
        createButton: 'Criar Despacho Orçamentário',
        editButton: 'Editar Despacho Orçamentário',
        chip: 'DO',
        text: 'Texto para o Despacho Orçamentário',
        selectors: {
            create: '[data-cy="create-budget-order"]',
            edit: '[data-cy="edit-budget-order"]',
        },
    },
    paymentOrder: {
        createButton: 'Criar',
        editButton: 'Editar Despacho de Pagamento (DP)',
        chip: 'DP',
        text: 'Texto para o Despacho para Pagamento',
        selectors: {
            create: '[data-cy="create-payment-order"]',
            edit: '[data-cy="edit-payment-order"]',
        },
    },
    devolutionMotive: 'Texto para devolução de processo',
};

export const OPENING_EXECUTION_TERM = {
    ...DOCUMENTS.executionTerm,
    selectors: {
        create: '[data-cy="create-tc-button"]',
        edit: '[data-cy="edit-tc-button"]',
    },
};
