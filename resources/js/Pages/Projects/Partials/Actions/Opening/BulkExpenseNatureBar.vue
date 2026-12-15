<script setup>
import { computed, ref } from 'vue';
import { usePermissions } from '@/Composables/usePermissions';
import { useExpenseNatureAssignment } from '@/Composables/useExpenseNatureAssignment';

const props = defineProps({
    selectedProjects: { type: Array, default: () => [] },
    projects: { type: Array, default: () => [] },
    expenseNatures: { type: Array, default: () => [] },
});

const emit = defineEmits(['saved']);

const processing = defineModel('processing', { type: Boolean, default: false });

const { canAssignExpenseNature } = usePermissions();
const {
    processing: assigning,
    hasProjectsWithExpenseNature: anyHasExpenseNature,
    assign,
} = useExpenseNatureAssignment();

const expenseNature = ref(null);

const hasProjectsWithExpenseNature = computed(() => anyHasExpenseNature(props.projects, props.selectedProjects));

const canApplyExpenseNature = computed(
    () => canAssignExpenseNature.value && !!expenseNature.value && props.selectedProjects?.length > 0
);

function applyExpenseNature() {
    if (!canApplyExpenseNature.value) {
        return;
    }

    processing.value = true;

    assign(props.selectedProjects, expenseNature.value, {
        onSuccess: () => {
            expenseNature.value = null;
            emit('saved');
        },
        onFinish: () => {
            processing.value = false;
        },
    });
}
</script>

<template>
    <div
        v-permission="{
            condition: canAssignExpenseNature,
            message: 'Você não tem permissão para atribuir a natureza da despesa, contate o administrador do sistema.',
        }"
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
                item-title="proponent_type_label"
                item-value="value"
                :item-props="(item) => ({ subtitle: item.label })"
                :placeholder="
                    expenseNatures.length
                        ? 'Escolha se com ou sem fins lucrativos ou tipo jurídico'
                        : 'Importe a planilha de dotação orçamentária para habilitar'
                "
                :disabled="!expenseNatures.length || assigning"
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
                :loading="assigning"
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
</template>
