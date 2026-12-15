<script setup>
import { computed, ref } from 'vue';
import ListDataTable from '@/Components/ListDataTable.vue';
import BulkExpenseNatureBar from '@/Pages/Projects/Partials/Actions/Opening/BulkExpenseNatureBar.vue';
import { useCategoryFilter } from '@/Composables/useCategoryFilter';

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

const { selectedCategory, categoryOptions, filteredProjects, clearCategory } = useCategoryFilter(
    () => props.projects,
    selected
);

const applyingExpenseNature = ref(false);

const isSelectable = computed(() => props.tableConfig?.isSelectable ?? (() => true));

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
    clearCategory();
    emit('clearPhaseFilter');
}
</script>

<template>
    <div class="flex flex-col w-full h-full">
        <h3 class="!text-[#1a1a1aFF] mb-1">Lista de agentes culturais em processo</h3>
        <p class="text-sm text-[#3b3b3c] mb-4">
            Marque os selecionados abaixo para ativar as ações disponíveis ao lado
        </p>

        <div class="mb-2 flex w-full flex-col items-stretch gap-2 md:flex-row md:items-center md:gap-4">
            <v-text-field
                :model-value="search"
                placeholder="Busque pelo agente ou nº do processo"
                append-inner-icon="mdi-magnify"
                variant="outlined"
                density="compact"
                hide-details
                rounded="xl"
                class="min-w-0 md:flex-[1.4_1_0%]"
                data-cy="find-project-input"
                @update:model-value="onSearch"
            />

            <v-btn
                variant="outlined"
                class="!text-[#008344] !font-bold !border-[#008344] flex-none !h-[3em] !px-3 !py-1"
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
                class="!font-bold !border-[#cccccc] !text-[#3b3b3c] flex-none !h-[3em] !px-3 !py-1"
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
                class="category-filter min-w-0 md:flex-[1_1_0%]"
                data-cy="category-filter-select"
            >
                <template #selection="{ item }">
                    <span class="v-select__selection-text" :title="item.title">{{ item.title }}</span>
                </template>
            </v-select>
        </div>

        <BulkExpenseNatureBar
            v-if="selectedPhase === 'abertura'"
            v-model:processing="applyingExpenseNature"
            :selected-projects="selected"
            :projects="projects"
            :expense-natures="expenseNatures"
            class="mt-2 mb-4"
            @saved="emit('saved')"
        />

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
