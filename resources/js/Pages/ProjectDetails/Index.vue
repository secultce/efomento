<script setup>
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AppContainer from '@/Components/AppContainer.vue';
import AppSubHeader from '@/Components/AppSubHeader.vue';
import AgentData from './Partials/AgentData.vue';
import ProcessTabs from './Partials/ProcessTabs.vue';

defineProps({
    project: { type: Object, default: null },
    supervisorsAvailable: { type: Array, default: () => [] },
    usersAvailableForFormalization: { type: Array, default: () => [] },
    agentStatus: { type: Array, default: () => [] },
    reportStatus: { type: Array, default: () => [] },
    deliberation: { type: Array, default: () => [] },
    cgeAtendeStatus: { type: Array, default: () => [] },
    accountType: { type: Array, default: () => [] },
    expenseNature: { type: Array, default: () => [] },
    banks: { type: Array, default: () => [] },
    openingStatus: { type: Array, default: () => [] },
    requiredOpeningDocuments: { type: Array, default: () => [] },
    currentStage: { type: Object, default: null },
    stageAlternativeLabels: { type: Object, default: () => ({}) },
    canReturn: { type: Boolean, default: false },
    canAdvance: { type: Boolean, default: false },
    initialTab: { type: String, default: 'opening' },
});
</script>

<template>
    <Head :title="`Projetos`" />
    <AuthenticatedLayout>
        <AppSubHeader
            show-back="true"
            :back-route="project?.notice?.id ? route('notices.projects', project.notice.id) : '/editais'"
        >
            <div class="grid grid-cols-[1fr_1fr_1fr_auto] items-start lg:w-10/12 gap-x-4 gap-y-2">
                <div class="col-span-3 col-start-1">
                    <h1>
                        {{ project?.notice?.name }}
                    </h1>
                </div>
            </div>
        </AppSubHeader>
        <AppContainer variant="large">
            <div class="gap-4 flex flex-col">
                <AgentData :project="project" :agent-status="agentStatus" :opening-status="openingStatus" />
                <ProcessTabs
                    :project="project"
                    :supervisors-available="supervisorsAvailable"
                    :users-available-for-formalization="usersAvailableForFormalization"
                    :agent-status="agentStatus"
                    :report-status="reportStatus"
                    :deliberation="deliberation"
                    :cge-atende-status="cgeAtendeStatus"
                    :account-type="accountType"
                    :expense-nature="expenseNature"
                    :banks="banks"
                    :required-opening-documents="requiredOpeningDocuments"
                    :current-stage="currentStage"
                    :stage-alternative-labels="stageAlternativeLabels"
                    :can-return="canReturn"
                    :can-advance="canAdvance"
                    :initial-tab="initialTab"
                />
            </div>
        </AppContainer>
    </AuthenticatedLayout>
</template>
