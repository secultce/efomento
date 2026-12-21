<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Collective;
use App\Models\ProfileSnapshot;
use App\Models\Project;
use App\Support\DocumentNumber;
use Illuminate\Support\Arr;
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
        $linkedProjects = [];
        $pendingProjects = [];

        foreach ($this->cnpjAgentIds() as $agentId => $cnpj) {
            $result = $dryRun
                ? $this->process($agentId, $cnpj, true)
                : DB::transaction(fn () => $this->process($agentId, $cnpj, false));

            $summary['details'][] = $result;
            $summary['converted'] += $result['status'] === 'skipped' ? 0 : 1;
            // Dois agentes legados com o mesmo CNPJ enxergam os mesmos projetos: o resumo conta projetos distintos.
            $linkedProjects += array_fill_keys($result['linked_ids'], true);
            $pendingProjects += array_fill_keys($result['pending_ids'], true);
            $summary['deleted'] += $result['deleted'] ? 1 : 0;
            $summary['skipped'] += $result['status'] === 'skipped' ? 1 : 0;

            if ($onAgent) {
                $onAgent($result);
            }
        }

        $summary['linked'] = count($linkedProjects);
        $summary['pending'] = count($pendingProjects);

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
        $result = ['agent_id' => $agentId, 'collective_id' => null, 'status' => 'converted', 'scenario' => 'none', 'linked' => 0, 'pending' => 0, 'linked_ids' => [], 'pending_ids' => [], 'deleted' => false];

        // Sem snapshot só-documental: os snapshots reais do agente (que já levam o CNPJ) são transferidos abaixo,
        // e um snapshot novo e mais recente esconderia telefone, e-mail e endereço migrados.
        $collective = $dryRun
            ? $this->findExistingCollective($cnpj)
            : $this->collectiveService->updateOrCreateByDocument($cnpj, $agent->name, recordDocumentSnapshot: false);

        $result['collective_id'] = $collective?->id;

        // Projeto já ligado a outro coletivo mantém o vínculo atual (o CNPJ histórico não o sobrescreve).
        $projects = $this->matchedProjects($agentId, $cnpj)
            ->reject(fn (Project $project) => $project->collective_id !== null && $project->collective_id !== $collective?->id)
            ->values();

        $individuals = [];
        $hasA = false;
        $hasB = false;

        foreach ($projects as $project) {
            if ($this->isCnpjAgent($project->agent_id)) {
                $hasB = true;
                $result['pending']++;
                $result['pending_ids'][] = $project->id;
            } else {
                $hasA = true;
                $individuals[$project->agent_id] = true;
                $result['linked']++;
                $result['linked_ids'][] = $project->id;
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
        $current = $this->currentProjectDocuments();

        $byDocument = array_keys(array_filter($current, fn (?string $document) => $document === $cnpj));

        return Project::withTrashed()
            ->where(fn ($q) => $q->where('agent_id', $agentId)->orWhereIn('id', $byDocument))
            ->get()
            // Projeto cujo CNPJ vigente é outro não pertence a este coletivo, mesmo apontando para o agente.
            ->reject(fn (Project $project) => isset($current[$project->id]) && $current[$project->id] !== $cnpj);
    }

    /**
     * CNPJ vigente (snapshot mais recente com CNPJ válido) de cada projeto que tem snapshot. [project_id => cnpj|null]
     *
     * @return array<int, string|null>
     */
    private function currentProjectDocuments(): array
    {
        $rows = DB::select(
            'select distinct on (object_id) object_id, cpf_cnpj from profile_snapshots
             where object_type = ? order by object_id, recorded_at desc, id desc',
            [(new Project)->getMorphClass()]
        );

        $documents = [];

        foreach ($rows as $row) {
            $documents[(int) $row->object_id] = DocumentNumber::isCnpj($row->cpf_cnpj) ? DocumentNumber::normalize($row->cpf_cnpj) : null;
        }

        return $documents;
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
            ->whereRaw("regexp_replace(coalesce(cpf_cnpj, ''), '\\D', '', 'g') = ?", [$cnpj])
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
            $exists = $this->identicalSnapshotExists($collective, $snapshot);

            if ($move) {
                // Uma execução anterior pode ter deixado a cópia no coletivo: não duplica, apenas descarta o original.
                $exists
                    ? $snapshot->delete()
                    : $snapshot->update(['object_type' => $collective->getMorphClass(), 'object_id' => $collective->id]);

                continue;
            }

            if (! $exists) {
                $copy = $snapshot->replicate();
                $copy->object_type = $collective->getMorphClass();
                $copy->object_id = $collective->id;
                $copy->save();
            }
        }
    }

    /**
     * Só uma cópia idêntica (todos os campos de dados) conta como duplicata; snapshots que diferem em
     * contato, endereço etc. são históricos distintos e precisam ser preservados.
     */
    private function identicalSnapshotExists(Collective $collective, ProfileSnapshot $snapshot): bool
    {
        $query = ProfileSnapshot::query()
            ->where('object_type', $collective->getMorphClass())
            ->where('object_id', $collective->id);

        $ignored = ['id', 'object_type', 'object_id', 'created_at', 'updated_at'];

        foreach (Arr::except($snapshot->getAttributes(), $ignored) as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }

        return $query->exists();
    }
}
