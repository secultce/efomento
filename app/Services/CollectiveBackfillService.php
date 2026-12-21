<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Collective;
use App\Models\ProfileSnapshot;
use App\Models\Project;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;

/**
 * Converte os agentes-CNPJ criados pela planilha (antes da entidade Collective) em coletivos.
 * Idempotente: pode ser reexecutado sem duplicar coletivos, vínculos nem snapshots.
 */
class CollectiveBackfillService
{
    public function __construct(
        private readonly CollectiveService $collectiveService,
    ) {}

    /**
     * @return array{converted: int, linked: int, pending: int, skipped: int, deleted: int, details: array<int, array<string, mixed>>}
     */
    public function run(bool $dryRun = false, ?callable $onAgent = null): array
    {
        $summary = ['converted' => 0, 'linked' => 0, 'pending' => 0, 'skipped' => 0, 'deleted' => 0, 'details' => []];

        foreach ($this->cnpjAgentIds() as $agentId => $cnpj) {
            $result = $dryRun
                ? $this->process($agentId, $cnpj, true)
                : DB::transaction(fn () => $this->process($agentId, $cnpj, false));

            $summary['details'][] = $result;
            $summary['converted'] += $result['status'] === 'skipped' ? 0 : 1;
            $summary['linked'] += $result['linked'];
            $summary['pending'] += $result['pending'];
            $summary['deleted'] += $result['deleted'] ? 1 : 0;
            $summary['skipped'] += $result['status'] === 'skipped' ? 1 : 0;

            if ($onAgent) {
                $onAgent($result);
            }
        }

        return $summary;
    }

    /**
     * Agentes não deletados cujo snapshot mais recente tem CNPJ. [agent_id => cnpj]
     *
     * @return array<int, string>
     */
    private function cnpjAgentIds(): array
    {
        $ids = ProfileSnapshot::query()
            ->where('object_type', (new Agent)->getMorphClass())
            ->whereRaw("length(regexp_replace(coalesce(cpf_cnpj, ''), '\\D', '', 'g')) = 14")
            ->distinct()
            ->pluck('object_id');

        $result = [];

        Agent::query()->whereIn('id', $ids)->orderBy('id')->pluck('id')->each(function (int $id) use (&$result) {
            $cnpj = $this->latestDocument('agent', $id);

            if (DocumentNumber::isCnpj($cnpj)) {
                $result[$id] = DocumentNumber::normalize($cnpj);
            }
        });

        return $result;
    }

    private function latestDocument(string $type, int $id): ?string
    {
        return ProfileSnapshot::query()
            ->where('object_type', $type)
            ->where('object_id', $id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->value('cpf_cnpj');
    }

    private function isCnpjAgent(int $agentId): bool
    {
        return DocumentNumber::isCnpj($this->latestDocument('agent', $agentId));
    }

    private function process(int $agentId, string $cnpj, bool $dryRun): array
    {
        $agent = Agent::findOrFail($agentId);
        $result = ['agent_id' => $agentId, 'collective_id' => null, 'status' => 'converted', 'scenario' => 'none', 'linked' => 0, 'pending' => 0, 'deleted' => false];

        $projects = $this->matchedProjects($agentId, $cnpj);

        $collective = $dryRun
            ? $this->findExistingCollective($cnpj)
            : $this->collectiveService->updateOrCreateByDocument($cnpj, $agent->name);

        $result['collective_id'] = $collective?->id;

        $individuals = [];
        $hasA = false;
        $hasB = false;

        foreach ($projects as $project) {
            if ($this->isCnpjAgent($project->agent_id)) {
                $hasB = true;
                $result['pending']++;
            } else {
                $hasA = true;
                $individuals[$project->agent_id] = true;
                $result['linked']++;
            }
        }

        $result['scenario'] = match (true) {
            $hasA && $hasB => 'A+B',
            $hasA => 'A',
            $hasB => 'B',
            default => 'none',
        };

        $willDelete = ! $this->hasProjectsAfter($agentId, $projects);
        $result['deleted'] = $willDelete;

        if ($dryRun) {
            return $result;
        }

        // Pendente (B): o agente continua apontado pelo projeto, então mantemos uma cópia dos snapshots
        // nele para que o agente siga identificável como CNPJ em reexecuções.
        $this->transferSnapshots($agent, $collective, $willDelete);

        foreach (array_keys($individuals) as $individualId) {
            if ($individual = Agent::withTrashed()->find($individualId)) {
                $this->collectiveService->attachAgent($collective, $individual);
            }
        }

        if ($projects->isNotEmpty()) {
            Project::withTrashed()->whereIn('id', $projects->pluck('id'))->update(['collective_id' => $collective->id]);
        }

        if ($willDelete) {
            $agent->delete();
        }

        return $result;
    }

    /**
     * Projetos (inclusive soft-deleted) do agente-CNPJ ou cujo snapshot de projeto tem o mesmo CNPJ.
     */
    private function matchedProjects(int $agentId, string $cnpj)
    {
        $byDocument = ProfileSnapshot::query()
            ->where('object_type', (new Project)->getMorphClass())
            ->whereRaw("regexp_replace(coalesce(cpf_cnpj, ''), '\\D', '', 'g') = ?", [$cnpj])
            ->pluck('object_id');

        return Project::withTrashed()
            ->where(fn ($q) => $q->where('agent_id', $agentId)->orWhereIn('id', $byDocument))
            ->get();
    }

    /**
     * O agente-CNPJ só pode ser apagado se nenhum projeto continuar apontando para ele.
     */
    private function hasProjectsAfter(int $agentId, $matched): bool
    {
        return Project::withTrashed()->where('agent_id', $agentId)->exists();
    }

    private function findExistingCollective(string $cnpj): ?Collective
    {
        $id = ProfileSnapshot::query()
            ->where('object_type', (new Collective)->getMorphClass())
            ->where('cpf_cnpj', $cnpj)
            ->orderByDesc('recorded_at')
            ->value('object_id');

        return $id ? Collective::find($id) : null;
    }

    private function transferSnapshots(Agent $agent, Collective $collective, bool $move): void
    {
        $snapshots = ProfileSnapshot::query()
            ->where('object_type', $agent->getMorphClass())
            ->where('object_id', $agent->id)
            ->get();

        foreach ($snapshots as $snapshot) {
            if ($move) {
                $snapshot->update(['object_type' => $collective->getMorphClass(), 'object_id' => $collective->id]);

                continue;
            }

            $exists = ProfileSnapshot::query()
                ->where('object_type', $collective->getMorphClass())
                ->where('object_id', $collective->id)
                ->where('recorded_at', $snapshot->recorded_at)
                ->where('source', $snapshot->source->value)
                ->where('cpf_cnpj', $snapshot->cpf_cnpj)
                ->exists();

            if (! $exists) {
                $copy = $snapshot->replicate();
                $copy->object_type = $collective->getMorphClass();
                $copy->object_id = $collective->id;
                $copy->save();
            }
        }
    }
}
