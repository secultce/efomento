<?php

namespace App\Services;

use App\Jobs\SyncProjectPhasesProjectJob;
use App\Models\Project;
use App\Support\DocumentNumber;

class ProjectService
{
    public function createFromRegistrationIfMissing(
        int $registrationId,
        array $registration,
        array $details,
        int $agentId,
        int $noticeId,
        ?int $categoryId,
        ?int $collectiveId = null,
    ): Project {
        $project = Project::query()->firstOrCreate(
            [
                'registration_id' => $registrationId,
            ],
            [
                'number' => data_get($details, 'registration.number'),
                'category_id' => $categoryId,
                'agent_id' => $agentId,
                'collective_id' => $collectiveId,
                'notice_id' => $noticeId,
                'create_timestamp' => data_get($registration, 'createTimestamp.date'),
                'sent_timestamp' => data_get($registration, 'sentTimestamp.date'),
                'consolidated_result' => data_get($details, 'registration.consolidatedResult'),
            ]
        );

        if ($project->wasRecentlyCreated) {
            // Sem isso o projeto novo só ganharia fases no disparo diário das 04:00.
            SyncProjectPhasesProjectJob::dispatch($project->id)->afterCommit();
        } elseif ($collectiveId !== null) {
            $this->linkCollective($project, $agentId, $collectiveId);
        }

        return $project;
    }

    /**
     * Projeto que já existia antes do coletivo: liga o coletivo e, se o projeto apontava para um
     * agente-CNPJ criado pela importação da planilha (sem o individual conhecido), devolve o
     * `agent_id` ao agente individual responsável vindo do Mapas.
     */
    private function linkCollective(Project $project, int $agentId, int $collectiveId): void
    {
        $changes = [];

        if ($project->collective_id === null) {
            $changes['collective_id'] = $collectiveId;
        }

        if ($project->agent_id !== $agentId && $this->agentHasCnpj($project)) {
            $changes['agent_id'] = $agentId;
        }

        if ($changes !== []) {
            $project->update($changes);
        }
    }

    private function agentHasCnpj(Project $project): bool
    {
        return DocumentNumber::isCnpj($project->agent()->first()?->latestSnapshot?->cpf_cnpj);
    }
}
