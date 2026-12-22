<script setup>
import { computed, ref } from 'vue';
import SplitScreenTab from '@/Components/SplitScreenTab.vue';
import SectionChips from '@/Components/SectionChips.vue';
import SectionContent from '@/Components/SectionContent.vue';
import RegistrationPhasesModal from '@/Components/RegistrationPhasesModal.vue';
import SectionForm from '@/Components/SectionForm.vue';
import AuxLinks from '@/Components/AuxLinks.vue';
import { getViewSections } from '@/Schemas/viewSections';
import { openingFormSections as formSections } from '@/Schemas/formSections';
import StepActions from '@/Components/StepActions.vue';
import { router, useForm } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import { useSnackbar } from '@/Composables/useSnackbar';
import TextField from '@/Components/TextField.vue';
import UserAutocompleteField from '@/Components/UserAutocompleteField.vue';
import FormField from '@/Components/FormField.vue';
import SelectField from '@/Components/SelectField.vue';
import { useDate } from '@/Composables/useDate';
import TramitButton from '@/Pages/ProjectDetails/Partials/Tabs/Actions/TramitButton.vue';
import SaveButton from '@/Pages/ProjectDetails/Partials/Tabs/Actions/SaveButton.vue';
import { useAlert } from '@/Composables/useAlert';
import { useSaveShortcut } from '@/Composables/useSaveShortcut';
import { useStageAdvance } from '@/Composables/useStageAdvance';

const catalogViewSections = getViewSections('opening');

const { showSnackbar } = useSnackbar();
const { normalizeDate } = useDate();
const { showAlert } = useAlert();

const props = defineProps({
    project: {
        type: Object,
        default: () => ({}),
    },
    availableSupervisors: {
        type: Array,
        default: () => [],
    },
    agentStatus: {
        type: Array,
        default: () => [],
    },
    reportStatus: {
        type: Array,
        default: () => [],
    },
    accountType: {
        type: Array,
        default: () => [],
    },
    expenseNature: {
        type: Array,
        default: () => [],
    },
    banks: {
        type: Array,
        default: () => [],
    },
    requiredDocuments: {
        type: Array,
        default: () => [],
    },
    currentStage: {
        type: Object,
        default: null,
    },
    canAdvance: {
        type: Boolean,
        default: false,
    },
});

const STAGE_SLUG = 'abertura';

const stage = props.project.stages?.find((s) => s.slug === STAGE_SLUG);

const { canUserHandle: canUserHandleOpening } = useStageAdvance(props, STAGE_SLUG);

defineEmits(['update:field']);

const form = useForm({
    opening: {
        opening_nup: null,
        opening_date: null,
        agent_status: null,
        opened_by: null,
        creditor_number: null,
        bank_id: null,
        account_type: null,
        branch: null,
        account: null,
        expense_nature: null,
        supervisors: [
            { id: null, registration_number: '', type: 'principal' },
            { id: null, registration_number: '', type: 'alternate' },
        ],
    },

    formalization: {
        report_status: null,
        eparcerias_certificate_date: null,
        term_signed_at: null,
    },
});

const canEditOpening = computed(() => canUserHandleOpening.value && stage?.status === 'em_andamento');

useSaveShortcut(
    () => submit(),
    computed(() => canEditOpening.value && !form.processing)
);

onMounted(() => {
    const opening = props.project.opening || {};
    const formalization = props.project.formalizations || {};

    form.opening = {
        opening_nup: (opening.opening_nup ?? '').replace(/\D/g, '') || null,
        opening_date: normalizeDate(opening.opening_date) ?? null,
        agent_status: opening.agent_status ?? null,
        opened_by: opening.opened_by ?? null,
        creditor_number: opening.creditor_number ?? null,
        bank_id: opening.bank_id ?? null,
        account_type: opening.account_type ?? null,
        branch: opening.branch ?? null,
        account: opening.account ?? null,
        expense_nature: opening.expense_nature ?? null,
        supervisors: (() => {
            const principal = opening.supervisors?.find((s) => s.type === 'principal');
            const alternate = opening.supervisors?.find((s) => s.type === 'alternate');
            return [
                {
                    id: principal?.user_id ?? null,
                    registration_number: principal?.user?.registration_number ?? '',
                    type: 'principal',
                },
                {
                    id: alternate?.user_id ?? null,
                    registration_number: alternate?.user?.registration_number ?? '',
                    type: 'alternate',
                },
            ];
        })(),
    };
    form.formalization = {
        report_status: formalization.report_status ?? null,
        eparcerias_certificate_date: normalizeDate(formalization.eparcerias_certificate_date) ?? null,
        term_signed_at: normalizeDate(formalization.term_signed_at) ?? null,
    };
});

const syncSupervisor = (index) => {
    const selectedId = form.opening.supervisors[index].id;

    const user = props.availableSupervisors.find((u) => u.id === selectedId);

    form.opening.supervisors[index].registration_number = user?.registration_number ?? '';
};

const availablePrincipal = computed(() => {
    const excludeId = form.opening.supervisors?.[1]?.id;
    if (!excludeId) return props.availableSupervisors;
    return props.availableSupervisors.filter((s) => s.id !== excludeId);
});

const submit = () => {
    form.patch(
        route('projects.openings.update', {
            project: props.project.id,
            opening: props.project.opening?.id,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                showSnackbar('Abertura atualizada com sucesso!', 'success');
            },
            onError: (errors) => {
                const message = Object.values(errors).flat().join(', ') || 'Ocorreu um erro ao atualizar a abertura';
                showSnackbar('Ocorreu um erro ao atualizar a abertura. ' + message, 'error');
            },
        }
    );
};

const tramitLoading = ref(false);
const showValidationErrors = ref(false);

const advanceStage = () => {
    router.patch(
        route('projects.stages.advance', {
            project: props.project.id,
            stage: stage?.id,
        }),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                showAlert({
                    alertTitle: 'Tramitação realizada',
                    alertMessage: 'O processo seguirá com outro setor a partir de agora.',
                    confirmText: 'Entendi',
                });
            },
            onError: (errors) => {
                const message = Object.values(errors).flat().join(', ') || 'Erro ao tramitar projeto';
                showSnackbar(message, 'error');
            },
            onFinish: () => {
                tramitLoading.value = false;
            },
        }
    );
};

const generatedOpeningDocumentTypes = computed(
    () => new Set((props.project.documents ?? []).map((document) => document.type))
);

const missingGeneratedDocuments = computed(() => {
    return props.requiredDocuments
        .filter(({ type }) => !generatedOpeningDocumentTypes.value.has(type))
        .map(({ label }) => label);
});

const hasGeneratedRequiredDocuments = computed(() => missingGeneratedDocuments.value.length === 0);

const MISSING_ALLOCATION_SPREADSHEET_MESSAGE =
    'A natureza da despesa depende da planilha de dotação orçamentária, que ainda não foi importada para este edital. Solicite ao setor orçamentário o upload da planilha antes de tramitar.';

const hasExpenseNatureOptions = computed(() => props.expenseNature.length > 0);

const tramit = () => {
    if (!form.opening.expense_nature && !hasExpenseNatureOptions.value) {
        showSnackbar(MISSING_ALLOCATION_SPREADSHEET_MESSAGE, 'warning');
        return;
    }

    if (!allRequiredFilled.value) {
        showValidationErrors.value = true;
        showSnackbar('Preencha e salve todos os campos obrigatórios em destaque antes de tramitar.', 'error');
        return;
    }

    if (!hasGeneratedRequiredDocuments.value) {
        showSnackbar(
            `Gere os documentos obrigatórios antes de tramitar: ${missingGeneratedDocuments.value.join(', ')}.`,
            'error'
        );
        return;
    }

    showValidationErrors.value = false;
    tramitLoading.value = true;

    form.patch(
        route('projects.openings.update', {
            project: props.project.id,
            opening: props.project.opening?.id,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                advanceStage();
            },
            onError: (errors) => {
                const message =
                    Object.values(errors).flat().join(', ') || 'Ocorreu um erro ao salvar antes de tramitar';
                showSnackbar('Erro ao salvar os dados: ' + message, 'error');
                tramitLoading.value = false;
            },
        }
    );
};

const isNupValid = computed(() => String(form.opening.opening_nup ?? '').replace(/\D/g, '').length === 17);
const hasPrincipalSupervisor = computed(() =>
    (form.opening.supervisors ?? []).some((s) => s.type === 'principal' && !!s.id)
);

const hasText = (value) => String(value ?? '').trim().length > 0;

const bankTitle = (bank) => (bank.code ? `${bank.code} - ${bank.name}` : bank.name);
const normalizeBankSearch = (value) =>
    String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();
const filterBank = (title, query, item) =>
    normalizeBankSearch(`${title} ${item.raw.short_name}`).includes(normalizeBankSearch(query).trim());

const allRequiredFilled = computed(() => {
    const opening = form.opening ?? {};

    return !!(
        isNupValid.value &&
        hasText(opening.creditor_number) &&
        opening.bank_id &&
        opening.account_type &&
        hasText(opening.branch) &&
        hasText(opening.account) &&
        opening.expense_nature &&
        hasPrincipalSupervisor.value
    );
});

const errors = computed(() => {
    if (!showValidationErrors.value) return {};

    const standardMessage = 'Preencha este campo';

    return {
        nup: !isNupValid.value ? 'Preencha o número do processo (17 dígitos)' : null,
        creditorNumber: !hasText(form.opening.creditor_number) ? standardMessage : null,
        bank: !form.opening.bank_id ? standardMessage : null,
        accountType: !form.opening.account_type ? standardMessage : null,
        branch: !hasText(form.opening.branch) ? standardMessage : null,
        account: !hasText(form.opening.account) ? standardMessage : null,
        expenseNature: !form.opening.expense_nature ? standardMessage : null,
        principalSupervisor: !hasPrincipalSupervisor.value ? standardMessage : null,
    };
});

const permissionMessage = computed(() => {
    if (stage?.status === 'bloqueado') {
        return 'Este projeto está bloqueado e não pode receber alterações no momento.';
    }

    if (stage?.status !== 'em_andamento') {
        return 'Projeto já foi tramitado e não está mais na fase de Abertura. Aguarde a resposta da Análise Jurídica ou entre em contato com o setor responsável para solicitar a devolução.';
    }

    if (!canUserHandleOpening.value) {
        return 'Usuário não tem permissão para fazer alterações na Abertura';
    }

    if (!allRequiredFilled.value) {
        return 'Preencha e salve todos os campos obrigatórios antes de tramitar.';
    }

    return '';
});

const activeViewIndex = ref('all');
const activeEditIndex = ref('all');

// Edital CNPJ (Mapas exige vínculo com instituição): avisa que o projeto é de pessoa jurídica.
const isCnpjNotice = computed(() => Boolean(props.project.notice?.is_cnpj));
const hasCollective = computed(() => Boolean(props.project.collective));

// Seção do coletivo só aparece em edital CNPJ com coletivo sincronizado; nesse caso o agente individual é o responsável.
const viewSections = computed(() =>
    catalogViewSections
        .filter((section) => section.key !== 'collectiveProject' || (isCnpjNotice.value && hasCollective.value))
        .map((section) =>
            section.key === 'agentProject' && isCnpjNotice.value && hasCollective.value
                ? { ...section, title: 'Dados do agente responsável' }
                : section
        )
);
const registrationPhases = computed(() => props.project.registration_phases ?? []);
const registrationPhasesOpen = ref(false);
</script>
<template>
    <split-screen-tab value="opening">
        <template #left-content>
            <div class="space-y-6">
                <div>
                    <p class="font-bold text-lg">Dados disponíveis para consulta</p>
                    <p class="text-sm text-gray-600">Utilize os filtros abaixo para navegar entre os dados</p>
                </div>
                <section-chips v-model="activeViewIndex" :sections="viewSections" show-all-option />
                <div
                    v-if="isCnpjNotice"
                    class="rounded-[10px] bg-[#F4F5F7] px-4 py-2 text-base text-[#1A1A1A]"
                    data-cy="opening-person-type-notice"
                >
                    Esse projeto é de <strong>pessoa jurídica.</strong> Para verificar os dados,
                    <button
                        type="button"
                        class="font-bold text-[#004F93] underline disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="!registrationPhases.length"
                        data-cy="opening-person-type-registration-link"
                        @click="registrationPhasesOpen = true"
                    >
                        confira a ficha de inscrição
                    </button>
                    <registration-phases-modal
                        v-model="registrationPhasesOpen"
                        :phases="registrationPhases"
                        :total-phases="project.total_phases"
                    />
                </div>
                <div
                    v-if="isCnpjNotice && !hasCollective"
                    class="rounded-[10px] bg-[#F4F5F7] px-4 py-2 text-sm text-gray-600"
                    data-cy="opening-collective-missing"
                >
                    Os dados do coletivo ainda não foram sincronizados do Mapas.
                </div>
                <div class="mt-4 space-y-8">
                    <template v-for="(section, index) in viewSections" :key="'view-' + section.title">
                        <section-content
                            v-if="activeViewIndex === 'all' || activeViewIndex === index"
                            :section="section"
                            :project="project"
                            :data-cy="section.key === 'collectiveProject' ? 'opening-collective-section' : undefined"
                        />
                    </template>
                </div>
            </div>
        </template>

        <template #right-content>
            <div class="space-y-6">
                <div>
                    <p class="font-bold text-lg">Campos para você inserir ou editar dados</p>
                    <p class="font-bold text-md mt-2 text-black">Links auxiliares</p>
                </div>
                <aux-links />
                <section-chips v-model="activeEditIndex" :sections="formSections" />
                <div
                    v-permission="{
                        condition: canEditOpening,
                        message: permissionMessage,
                    }"
                    class="mt-4"
                >
                    <section-form :active-edit-index="activeEditIndex" :sections="formSections">
                        <template #default="{ section }">
                            <template v-if="section.key === 'opening'">
                                <div class="grid grid-cols-2 gap-4">
                                    <form-field label="Status do agente cultural">
                                        <select-field
                                            v-model="form.opening.agent_status"
                                            :items="props.agentStatus"
                                            item-title="label"
                                            item-value="value"
                                            label="Selecione um status"
                                        />
                                    </form-field>

                                    <form-field label="Responsável por abrir o processo">
                                        <text-field
                                            v-model="form.opening.opened_by"
                                            label="Insira o nome do responsável"
                                        />
                                    </form-field>
                                </div>
                            </template>
                            <template v-else-if="section.key === 'creditor'">
                                <div class="grid grid-cols-2 gap-4">
                                    <form-field
                                        label="Número do cadastro do credor"
                                        required
                                        :error="errors.creditorNumber"
                                    >
                                        <text-field
                                            v-model="form.opening.creditor_number"
                                            label="Insira aqui o número"
                                            data-cy="creditor-number"
                                            :error="errors.creditorNumber"
                                        />
                                    </form-field>
                                </div>
                            </template>
                            <template v-else-if="section.key === 'term'">
                                <div class="grid grid-cols-2 gap-4">
                                    <form-field label="Data de assinatura do termo pelo proponente">
                                        <text-field
                                            v-model="form.formalization.term_signed_at"
                                            type="date"
                                            label="Insira a data de assinatura do proponente"
                                        />
                                    </form-field>
                                </div>
                            </template>
                            <template v-else-if="section.key === 'project_nup'">
                                <div class="grid grid-cols-2 gap-4">
                                    <form-field label="Número do processo" required :error="errors.nup">
                                        <text-field
                                            v-model="form.opening.opening_nup"
                                            mask="#####.######/####-##"
                                            label="Insira aqui o número do processo"
                                            data-cy="project-nup-opening-tab"
                                            :error="errors.nup"
                                        />
                                    </form-field>

                                    <form-field label="Data de abertura do processo">
                                        <text-field
                                            v-model="form.opening.opening_date"
                                            type="date"
                                            label="Insira a data de abertura"
                                        />
                                    </form-field>
                                </div>
                            </template>
                            <template v-else-if="section.key === 'certificate'">
                                <div class="grid grid-cols-2 gap-4">
                                    <form-field label="Regularidade e inadimplência">
                                        <select-field
                                            v-model="form.formalization.report_status"
                                            :items="props.reportStatus"
                                            item-title="label"
                                            item-value="value"
                                            label="Selecione um status"
                                        />
                                    </form-field>

                                    <form-field label="Data da certidão">
                                        <text-field
                                            v-model="form.formalization.eparcerias_certificate_date"
                                            label="Insira a data em que a certidão foi gerada no e-parcerias"
                                            type="date"
                                        />
                                    </form-field>
                                </div>
                            </template>
                            <template v-else-if="section.key === 'bank'">
                                <div class="grid grid-cols-2 gap-4">
                                    <form-field
                                        label="Banco"
                                        class="min-w-0"
                                        required
                                        clearable
                                        :error="form.errors['opening.bank_id'] || errors.bank"
                                    >
                                        <v-autocomplete
                                            v-model="form.opening.bank_id"
                                            data-cy="bank-select"
                                            :items="props.banks"
                                            :item-title="bankTitle"
                                            item-value="id"
                                            :custom-filter="filterBank"
                                            :menu-props="{ maxWidth: 0 }"
                                            label="Busque pelo nome ou código do banco"
                                            no-data-text="Nenhum banco encontrado"
                                            variant="outlined"
                                            class="mt-2"
                                            clearable
                                            :error="!!(form.errors['opening.bank_id'] || errors.bank)"
                                        >
                                            <template #item="{ props: itemProps }">
                                                <v-list-item v-bind="itemProps">
                                                    <template #title>
                                                        <span class="whitespace-normal break-words">
                                                            {{ itemProps.title }}
                                                        </span>
                                                    </template>
                                                </v-list-item>
                                            </template>
                                        </v-autocomplete>
                                    </form-field>
                                    <form-field label="Tipo de conta" required :error="errors.accountType">
                                        <select-field
                                            v-model="form.opening.account_type"
                                            item-title="label"
                                            item-value="value"
                                            :items="props.accountType"
                                            label="Selecione um tipo"
                                            data-cy="account-type-select"
                                            :error="errors.accountType"
                                        />
                                    </form-field>
                                    <form-field label="Agência" required :error="errors.branch">
                                        <text-field
                                            v-model="form.opening.branch"
                                            label="Insira aqui a agência"
                                            data-cy="bank-branch-select"
                                            :error="errors.branch"
                                        />
                                    </form-field>
                                    <form-field label="Conta" required :error="errors.account">
                                        <text-field
                                            v-model="form.opening.account"
                                            label="Insira aqui o número da conta"
                                            data-cy="account-number-input"
                                            :error="errors.account"
                                        />
                                    </form-field>
                                </div>
                            </template>
                            <template v-else-if="section.key === 'expense_nature'">
                                <div class="grid grid-cols-2 gap-4">
                                    <form-field
                                        label="Natureza da despesa"
                                        class="col-span-2"
                                        required
                                        :error="form.errors['opening.expense_nature'] || errors.expenseNature"
                                    >
                                        <select-field
                                            v-model="form.opening.expense_nature"
                                            data-cy="expense-nature-select"
                                            item-title="label"
                                            item-value="value"
                                            :items="props.expenseNature"
                                            label="Selecione a natureza da despesa"
                                            :error="form.errors['opening.expense_nature'] || errors.expenseNature"
                                        />
                                        <p
                                            v-if="!hasExpenseNatureOptions"
                                            data-cy="expense-nature-missing-spreadsheet"
                                            class="text-orange-600 whitespace-normal text-xs mt-1"
                                        >
                                            A planilha de dotação orçamentária ainda não foi importada para este edital.
                                            As naturezas da despesa ficam disponíveis após o upload pelo setor
                                            orçamentário.
                                        </p>
                                    </form-field>
                                </div>
                            </template>
                            <template v-else-if="section.key === 'supervisors'">
                                <div class="grid grid-cols-2 gap-4">
                                    <form-field label="Fiscal titular" required :error="errors.principalSupervisor">
                                        <user-autocomplete-field
                                            v-model="form.opening.supervisors[0].id"
                                            label="Selecione o fiscal titular"
                                            variant="outlined"
                                            :items="availablePrincipal"
                                            :error="errors.principalSupervisor"
                                            data-cy="principal-supervisor"
                                            @update:model-value="() => syncSupervisor(0)"
                                        />
                                    </form-field>

                                    <form-field label="Matrícula do fiscal titular">
                                        <text-field
                                            v-model="form.opening.supervisors[0].registration_number"
                                            :disabled="!form.opening.supervisors[0].id"
                                        />
                                    </form-field>
                                </div>
                            </template>
                        </template>
                    </section-form>
                    <step-actions>
                        <template #save>
                            <save-button :loading="form.processing" :can-save="canEditOpening" @click="submit" />
                        </template>
                        <tramit-button :action="tramit" :disabled="!canUserHandleOpening" :loading="tramitLoading" />
                    </step-actions>
                </div>
            </div>
        </template>
    </split-screen-tab>
</template>
