import { ref, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useSnackbar } from '@/Composables/useSnackbar';
import { useAlert } from '@/Composables/useAlert';

export function useLegalAnalysis(project) {
    const { showSnackbar } = useSnackbar();
    const { showAlert } = useAlert();
    const page = usePage();

    const in_progress = ref(false);

    // Prop adiada: undefined enquanto carrega.
    const groups = computed(() => page.props.legalAnalysis?.groups ?? []);
    const statusOptions = computed(() => page.props.legalAnalysis?.statusOptions ?? []);

    const stage = computed(() => project.value.stages?.find((s) => s.slug === 'analise_juridica'));

    const allFilesEvaluated = computed(
        () => groups.value.length > 0 && groups.value.every((g) => g.files.every((f) => f.status !== null))
    );

    const allFilesValid = computed(
        () => groups.value.length > 0 && groups.value.every((g) => g.files.every((f) => f.status === 'valid'))
    );

    // Atualiza a própria prop, sem requisição, para o histórico do navegador não restaurar o status antigo.
    // Copia só o caminho alterado: as demais props mantêm a referência e não disparam watchers.
    function onStatusUpdated({ fileId, status }) {
        router.replace({
            preserveScroll: true,
            preserveState: true,
            props: (currentProps) => {
                if (!currentProps.legalAnalysis) return currentProps;

                return {
                    ...currentProps,
                    legalAnalysis: {
                        ...currentProps.legalAnalysis,
                        groups: currentProps.legalAnalysis.groups.map((group) => ({
                            ...group,
                            files: group.files.map((file) => (file.id === fileId ? { ...file, status } : file)),
                        })),
                    },
                };
            },
        });
    }

    function process() {
        if (!allFilesEvaluated.value) {
            showSnackbar('Avalie todos os documentos antes de tramitar.', 'warning');
            return;
        }

        in_progress.value = true;

        router.patch(
            route('projects.stages.advance', {
                project: project.value.id,
                stage: stage.value.id,
            }),
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    const flash = page.props.flash;
                    if (flash?.error) {
                        showSnackbar(flash.error, 'error');
                        return;
                    }
                    showAlert({
                        alertTitle: 'Tramitação realizada',
                        alertMessage: 'O processo seguirá com outro setor a partir de agora.',
                        confirmText: 'Entendi',
                    });
                },
                onError: (errors) => {
                    const message = Object.values(errors).flat().join(', ') || 'Erro ao tramitar análise jurídica.';
                    showSnackbar(message, 'error');
                },
                onFinish: () => {
                    in_progress.value = false;
                },
            }
        );
    }

    return {
        groups,
        statusOptions,
        in_progress,
        allFilesEvaluated,
        allFilesValid,
        onStatusUpdated,
        process,
    };
}
