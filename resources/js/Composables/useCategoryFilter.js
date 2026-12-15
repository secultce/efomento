import { computed, ref, toValue, watch } from 'vue';

export function useCategoryFilter(projects, selected) {
    const selectedCategory = ref(null);

    const categoryOptions = computed(() => {
        const categories = new Map();

        toValue(projects)?.forEach((project) => {
            if (project.category?.id) {
                categories.set(project.category.id, project.category.name);
            }
        });

        return [...categories]
            .map(([value, title]) => ({ value, title }))
            .sort((a, b) => a.title.localeCompare(b.title, 'pt-BR'));
    });

    const filteredProjects = computed(() => {
        const list = toValue(projects) ?? [];

        if (!selectedCategory.value) {
            return list;
        }

        return list.filter((p) => p.category?.id === selectedCategory.value);
    });

    watch(filteredProjects, (visible) => {
        const visibleIds = new Set(visible.map((p) => p.id));
        const kept = selected.value?.filter((id) => visibleIds.has(id)) ?? [];

        if (kept.length !== selected.value?.length) {
            selected.value = kept;
        }
    });

    const clearCategory = () => {
        selectedCategory.value = null;
    };

    return {
        selectedCategory,
        categoryOptions,
        filteredProjects,
        clearCategory,
    };
}
