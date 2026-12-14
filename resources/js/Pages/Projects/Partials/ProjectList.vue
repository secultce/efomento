<script setup>
import { computed, ref, watch } from 'vue';
import ListDataTable from '@/Components/ListDataTable.vue';
import { useSnackbar } from '@/Composables/useSnackbar';
import { usePermissions } from '@/Composables/usePermissions';
import { assignExpenseNature } from '@/Services/projectService';

const props = defineProps({
    projects: { type: Array, default: () => [] },
    tableConfig: { type: Object, default: null },
    search: { type: String, default: '' },
    selectedPhase: { type: String, default: null },
    totalProjects: { type: Number, default: 0 },
    expenseNatures: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:search', 'clearPhaseFilter', 'update:selectedProjects', 'action', 'saved']);

const selected = defineModel({ type: Array, default: () => [] });

const { showSnackbar } = useSnackbar();
const { canAssignExpenseNature } = usePermissions();

const selectedCategory = ref(null);

const categoryOptions = computed(() => {
    const categories = new Map();

    props.projects?.forEach((project) => {
        if (project.category?.id) {
            categories.set(project.category.id, project.category.name);
        }
    });

    return [...categories]
        .map(([value, title]) => ({ value, title }))
        .sort((a, b) => a.title.localeCompare(b.title, 'pt-BR'));
});

const filteredProjects = computed(() => {
    if (!selectedCategory.value) {
        return props.projects ?? [];
    }

    return props.projects?.filter((p) => p.category?.id === selectedCategory.value) ?? [];
});

watch(filteredProjects, (visible) => {
    const visibleIds = new Set(visible.map((p) => p.id));
    const kept = selected.value?.filter((id) => visibleIds.has(id)) ?? [];

    if (kept.length !== selected.value?.length) {
        selected.value = kept;
    }
});

const isSelectable = computed(() => props.tableConfig?.isSelectable ?? (() => true));

const expenseNature = ref(null);
const applyingExpenseNature = ref(false);

const isSelectableNow = (item) => !applyingExpenseNature.value && isSelectable.value(item);

const selectableProjects = computed(() => filteredProjects.value.filter((p) => isSelectable.value(p)));

const allSelected = computed(
    () => selectableProjects.value.length > 0 && selectableProjects.value.every((p) => selected.value?.includes(p.id))
);

function toggleAll() {
    if (applyingExpenseNature.value) {
        return;
    }

    if (allSelected.value) {
        selected.value = [];
    } else {
        selected.value = selectableProjects.value.map((p) => p.id);
    }
}

function onSearch(value) {
    emit('update:search', value);
}

function clear() {
    selectedCategory.value = null;
    emit('clearPhaseFilter');
}

const hasProjectsWithExpenseNature = computed(() => {
    return props.projects.filter((p) => selected.value?.includes(p.id)).some((p) => p.opening?.expense_nature);
});

const canApplyExpenseNature = computed(
    () => canAssignExpenseNature.value && !!expenseNature.value && selected.value?.length > 0
);

function applyExpenseNature() {
    if (!canApplyExpenseNature.value) {
        return;
    }

    applyingExpenseNature.value = true;

    const projectIds = [...selected.value];

    assignExpenseNature(
        {
            selected_projects: projectIds,
            expense_nature: expenseNature.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showSnackbar(
                    projectIds.length === 1
                        ? 'Natureza da despesa atribuída ao projeto'
                        : 'Natureza da despesa atribuída aos projetos',
                    'success'
                );
                expenseNature.value = null;
                emit('saved');
            },
            onError: (errors) => {
                const message =
                    Object.values(errors).flat().join(', ') || 'Ocorreu um erro ao atribuir a natureza da despesa';
                showSnackbar(message, 'error');
            },
            onFinish: () => {
                applyingExpenseNature.value = false;
            },
        }
    );
}
</script>

<template>
    <div class="flex flex-col w-full h-full">
        <h3 class="!text-[#1a1a1aFF] mb-1">Lista de agentes culturais em processo</h3>
        <p class="text-sm text-[#3b3b3c] mb-4">
            Marque os selecionados abaixo para ativar as ações disponíveis ao lado
        </p>

        <div class="d-flex w-full items-center gap-4">
            <v-text-field
                :model-value="search"
                placeholder="Busque pelo agente ou nº do processo"
                append-inner-icon="mdi-magnify"
                variant="outlined"
                density="compact"
                hide-details
                rounded="xl"
                class="mb-2 min-w-0 flex-[1.4_1_0%]"
                data-cy="find-project-input"
                @update:model-value="onSearch"
            />

            <v-btn
                variant="outlined"
                class="!text-[#008344] !font-bold !border-[#008344] flex-none !h-[3em] mb-2 !px-3 !py-1"
                density="compact"
                rounded="lg"
                data-cy="show-all-agents"
                @click="clear"
            >
                Exibir todos os proponentes
                <span class="ml-3 text-[#1a1a1a]" data-cy="total-projects-count">{{ totalProjects }}</span>
            </v-btn>

            <v-btn
                variant="outlined"
                class="!font-bold !border-[#cccccc] !text-[#3b3b3c] flex-none !h-[3em] mb-2 !px-3 !py-1"
                density="compact"
                rounded="lg"
                :disabled="applyingExpenseNature"
                @click="toggleAll"
            >
                <v-checkbox-btn
                    :model-value="allSelected"
                    density="compact"
                    hide-details
                    class="mr-1 pointer-events-none"
                    data-cy="select-all-checkbox"
                />
                Marcar todos
            </v-btn>

            <v-select
                v-model="selectedCategory"
                :items="categoryOptions"
                placeholder="Filtrar por categoria"
                variant="outlined"
                density="compact"
                hide-details
                clearable
                class="category-filter mb-2 min-w-0 flex-[1_1_0%]"
                data-cy="category-filter-select"
            >
                <template #selection="{ item }">
                    <span class="v-select__selection-text" :title="item.title">{{ item.title }}</span>
                </template>
            </v-select>
        </div>

        <div
            v-if="selectedPhase === 'abertura'"
            v-permission="{
                condition: canAssignExpenseNature,
                message:
                    'Você não tem permissão para atribuir a natureza da despesa, contate o administrador do sistema.',
            }"
            class="mt-2 mb-4"
        >
            <div class="flex w-full flex-col items-stretch gap-2 md:flex-row md:items-center md:gap-4">
                <label
                    for="bulk-expense-nature"
                    class="md:-mr-2 shrink-0 whitespace-nowrap text-sm leading-tight text-[#3b3b3c]"
                >
                    Tipo de pessoa jurídica dos<br />
                    proponentes selecionados:
                </label>

                <v-select
                    id="bulk-expense-nature"
                    v-model="expenseNature"
                    :items="expenseNatures"
                    item-title="legal_entity_type"
                    item-value="value"
                    :item-props="(item) => ({ subtitle: item.label })"
                    :placeholder="
                        expenseNatures.length
                            ? 'Escolha se com ou sem fins lucrativos ou tipo jurídico'
                            : 'Importe a planilha de dotação orçamentária para habilitar'
                    "
                    :disabled="!expenseNatures.length || applyingExpenseNature"
                    variant="solo-filled"
                    flat
                    density="compact"
                    hide-details
                    class="min-w-0 flex-1"
                    data-cy="bulk-expense-nature-select"
                />

                <v-btn
                    class="!shadow-none !font-bold !bg-[#ffcc05FF] !text-[#2d353fFF] !h-[3em] rounded-lg md:flex-[0_0_14em]"
                    :disabled="!canApplyExpenseNature"
                    :loading="applyingExpenseNature"
                    data-cy="bulk-expense-nature-apply"
                    @click="applyExpenseNature"
                >
                    Aplicar aos selecionados
                </v-btn>
            </div>
            <p v-if="hasProjectsWithExpenseNature" class="mt-1 text-orange-600 text-xs">
                Um ou mais projetos selecionados já possuem natureza da despesa. Ao atribuir uma nova, a anterior será
                substituída.
            </p>
        </div>

        <ListDataTable
            v-bind="tableConfig"
            v-model="selected"
            :is-selectable="isSelectableNow"
            :items="filteredProjects"
            selectable
            data-cy="project-list-table"
            @action="(payload) => emit('action', payload)"
        />
    </div>
</template>

<style scoped>
.category-filter :deep(.v-field__input) {
    flex-wrap: nowrap;
    min-width: 0;
}

.category-filter :deep(.v-select__selection) {
    min-width: 0;
    max-width: 100%;
}

.category-filter :deep(.v-select__selection-text) {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>
