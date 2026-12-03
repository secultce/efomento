<?php

namespace App\Services;

use App\Exceptions\Domain\BusinessRuleException;
use App\Models\Formalization;
use App\Models\Notice;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NoticeService
{
    public function getNoticesForDashboard(?string $search = null): Collection
    {
        return Notice::query()
            ->with(['projects.stages'])
            ->search($search)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (Notice $notice) => [
                'id' => $notice->id,
                'titulo' => $notice->name,
                'mae' => $notice->nup,
                'type_ins' => $notice->instrument_type,
                'is_cnpj' => $notice->is_cnpj,
                'monitoring_report_request_deadline' => $notice->monitoring_report_request_deadline?->value,
                'status' => $this->resolveStatus($notice),
                'url' => $notice->notice_url,
                'created_at' => $notice->created_at,
            ]);
    }

    private function resolveStatus(Notice $notice): string
    {
        if (! $notice->nup) {
            return 'Pendente de abertura';
        }

        $allFormalizations = $notice->projects->isNotEmpty()
            && $notice->projects->every(fn (Project $project) => $project->hasCompletedPayment());

        return $allFormalizations
            ? 'Processos formalizados'
            : 'Processos em andamento';
    }

    /**
     * Retorna os totais para os cards de estatísticas do dashboard.
     */
    public function getTotals(): array
    {
        $statusCounts = Notice::query()
            ->with(['projects.stages'])
            ->get()
            ->countBy(fn (Notice $notice) => $this->resolveStatus($notice));

        $monitoramento = Notice::whereNotNull('creditor_registration_request_date')
            ->whereNull('creditor_registration_nup')
            ->count();

        return [
            'oportunidades' => $statusCounts->get('Processos em andamento', 0),
            'pendentes' => $statusCounts->get('Pendente de abertura', 0),
            'concluidos' => $statusCounts->get('Processos formalizados', 0),
            'monitoramento' => $monitoramento,
        ];
    }

    public function createFromMapasIfMissing(array $notice): Notice
    {
        $externalId = data_get($notice, 'id');

        if (! $externalId) {
            throw new BusinessRuleException('Edital sem id externo.');
        }

        $syncedAttributes = [
            'use_agent_relation_institution' => data_get($notice, 'useAgentRelationInstituicao'),
        ];

        $model = Notice::query()->firstOrCreate(
            [
                'external_id' => $externalId,
            ],
            [
                'name' => data_get($notice, 'name') ?: 'Edital sem nome',
                'notice_url' => data_get($notice, 'singleUrl'),
                ...$syncedAttributes,
            ]
        );

        // Editais já existentes: atualiza apenas os campos sincronizados,
        // preservando nome/URL que possam ter sido editados manualmente.
        $model->fill($syncedAttributes);

        if ($model->isDirty()) {
            $model->save();
        }

        return $model;
    }

    public function update(Notice $notice, array $data): Notice
    {
        return DB::transaction(function () use ($notice, $data) {
            if (array_key_exists('instrument_type', $data)) {
                if (is_null($data['instrument_type'])) {
                    unset($data['instrument_type']);
                } else {
                    $projectIds = Project::where('notice_id', $notice->id)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->pluck('id');

                    $lockedNotice = Notice::where('id', $notice->id)
                        ->lockForUpdate()
                        ->first();

                    $currentType = $lockedNotice->instrument_type instanceof \BackedEnum
                        ? $lockedNotice->instrument_type->value
                        : $lockedNotice->instrument_type;

                    $instrumentTypeChanged = $data['instrument_type'] !== $currentType;

                    $lockedNotice->update($data);

                    if ($instrumentTypeChanged) {
                        Formalization::whereIn('project_id', $projectIds)
                            ->lockForUpdate()
                            ->update(['term_number' => null]);
                    }

                    return $lockedNotice;
                }
            }

            $notice->update($data);

            return $notice;
        });
    }
}
