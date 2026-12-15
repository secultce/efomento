import { ref } from 'vue';
import { useSnackbar } from '@/Composables/useSnackbar';
import { assignExpenseNature } from '@/Services/projectService';

export function useExpenseNatureAssignment() {
    const { showSnackbar } = useSnackbar();

    const processing = ref(false);

    const hasProjectsWithExpenseNature = (projects, selectedIds) => {
        return (projects ?? []).filter((p) => selectedIds?.includes(p.id)).some((p) => p.opening?.expense_nature);
    };

    const assign = (selectedIds, expenseNature, { onSuccess, onFinish } = {}) => {
        const projectIds = [...selectedIds];

        processing.value = true;

        assignExpenseNature(
            {
                selected_projects: projectIds,
                expense_nature: expenseNature,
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
                    onSuccess?.();
                },
                onError: (errors) => {
                    const message =
                        Object.values(errors).flat().join(', ') || 'Ocorreu um erro ao atribuir a natureza da despesa';
                    showSnackbar(message, 'error');
                },
                onFinish: () => {
                    processing.value = false;
                    onFinish?.();
                },
            }
        );
    };

    return {
        processing,
        hasProjectsWithExpenseNature,
        assign,
    };
}
