<?php

namespace App\Jobs;

use App\Models\Notice;
use App\Models\Opening;
use App\Services\AgentService;
use App\Services\CategoryService;
use App\Services\CollectiveService;
use App\Services\MapasClient;
use App\Services\ProfileSnapshotService;
use App\Services\ProjectService;
use App\Support\DocumentNumber;
use DateTimeInterface;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SyncRegistrationDetailsJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 10;

    public int $timeout = 120;

    public int $maxExceptions = 3;

    public function __construct(
        public int $registrationId,
        public array $registration
    ) {
        $this->onQueue('details');
    }

    public function middleware(): array
    {
        return [
            (new RateLimited('mapas-api'))->releaseAfter(30),

            (new WithoutOverlapping("sync-registration-details:{$this->registrationId}"))
                ->releaseAfter(60)
                ->expireAfter(600),
        ];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(2);
    }

    public function handle(
        MapasClient $mapasClient,
        ProfileSnapshotService $snapshotService,
        ProjectService $projectService,
        CategoryService $categoryService,
        AgentService $agentService,
        CollectiveService $collectiveService
    ): void {
        if ($this->batch()?->cancelled()) {
            return;
        }

        Log::info('sync.registration.details.start', [
            'registration_id' => $this->registrationId,
        ]);

        $details = $mapasClient->registrationDetails($this->registrationId);

        $ownerId = data_get($details, 'registration.owner.id');

        if (! $ownerId) {
            Log::warning('sync.registration.owner_missing', [
                'registration_id' => $this->registrationId,
            ]);

            return;
        }

        $agentData = $mapasClient->agentById((int) $ownerId);

        $agentDocument = DocumentNumber::normalize(
            data_get($agentData, 'cpf')
        );

        // O dono da inscrição é sempre o agente individual (CPF); CNPJ é tratado pelo coletivo.
        if (! $agentDocument || DocumentNumber::isCnpj($agentDocument)) {
            Log::warning('sync.registration.agent_cpf_missing', [
                'registration_id' => $this->registrationId,
                'owner_id' => $ownerId,
            ]);

            return;
        }

        $noticeExternalId = data_get($details, 'registration.opportunity.id');

        if (! $noticeExternalId) {
            Log::warning('sync.registration.notice_external_id_missing', [
                'registration_id' => $this->registrationId,
            ]);

            return;
        }

        $notice = Notice::firstWhere('external_id', $noticeExternalId);

        if (! $notice) {
            throw new RuntimeException("Edital local não encontrado para external_id {$noticeExternalId} na inscrição {$this->registrationId}.");
        }

        // Chamada ao Mapas fica fora da transação para não segurar a conexão com o banco.
        $institutionData = $notice->is_cnpj ? $this->resolveInstitution($mapasClient, $details) : null;

        DB::transaction(function () use (
            $details,
            $agentData,
            $agentDocument,
            $notice,
            $institutionData,
            $snapshotService,
            $projectService,
            $categoryService,
            $agentService,
            $collectiveService
        ) {
            $agent = $agentService->updateOrCreatedByDocument(
                document: $agentDocument,
                name: data_get($agentData, 'name'),
            );

            $collective = $institutionData
                ? $collectiveService->updateOrCreateByExternalId(
                    (int) data_get($institutionData, 'id'),
                    data_get($institutionData, 'cnpj'),
                    data_get($institutionData, 'name') ?: data_get($institutionData, 'nomeCompleto'),
                )
                : null;

            if ($collective) {
                $collectiveService->attachAgent($collective, $agent);
            }

            $category = $categoryService->findOrCreateProject(
                data_get($details, 'registration.category')
            );

            $categoryId = $category?->id;

            $project = $projectService->createFromRegistrationIfMissing(
                registrationId: $this->registrationId,
                registration: $this->registration,
                details: $details,
                agentId: $agent->id,
                noticeId: $notice->id,
                categoryId: $categoryId,
                collectiveId: $collective?->id
            );

            Opening::firstOrCreate(
                ['project_id' => $project->id],
                ['is_draft' => true]
            );

            DB::afterCommit(function () use (
                $agent,
                $agentData,
                $collective,
                $institutionData,
                $snapshotService,
                $collectiveService,
                $project,
                $details
            ) {
                $snapshotService->recordMapasAgentIfChanged(
                    $agent,
                    $agentData
                );

                if ($collective) {
                    // No coletivo o documento é o CNPJ; o mapa de campos do snapshot lê `cpf`. Sem CNPJ no Mapas,
                    // mantém o último conhecido (ex.: vindo da planilha) para o snapshot mais recente não perdê-lo.
                    $snapshotService->recordMapasAgentIfChanged(
                        $collective,
                        [...$institutionData, 'cpf' => data_get($institutionData, 'cnpj') ?? $collectiveService->currentDocument($collective)]
                    );
                }

                SyncProjectFilesJob::dispatch(
                    projectId: $project->id,
                    registrationId: $this->registrationId,
                    files: data_get($details, 'registration.files', []),
                    fileConfigurations: data_get($details, 'fileConfigurations', [])
                )->onQueue('files');
            });
        }, 3);

        Log::info('sync.registration.details.done', [
            'registration_id' => $this->registrationId,
        ]);
    }

    /**
     * Dados do agente coletivo da relação "Instituição responsável", ou null quando o Mapas não
     * traz a instituição ou o agente não é do tipo coletivo (a inscrição segue sem coletivo).
     * O CNPJ vem de `cnpj` ou, na falta dele, de `documento`; alguns coletivos não têm nenhum
     * dos dois no Mapas e o CNPJ chega depois pela planilha, então ele é opcional aqui.
     */
    private function resolveInstitution(MapasClient $mapasClient, array $details): ?array
    {
        $institution = $mapasClient->institutionAgent($details);

        if ($institution === null) {
            Log::warning('sync.registration.institution_missing', [
                'registration_id' => $this->registrationId,
            ]);

            return null;
        }

        if ((int) data_get($institution, 'type.id') !== MapasClient::AGENT_TYPE_COLLECTIVE) {
            Log::warning('sync.registration.institution_invalid', [
                'registration_id' => $this->registrationId,
                'agent_id' => data_get($institution, 'id'),
                'type_id' => data_get($institution, 'type.id'),
            ]);

            return null;
        }

        $institution['cnpj'] = collect([data_get($institution, 'cnpj'), data_get($institution, 'documento')])
            ->first(fn ($document) => DocumentNumber::isCnpj($document));
        $institution['cnpj'] = $institution['cnpj'] ? DocumentNumber::normalize($institution['cnpj']) : null;

        if ($institution['cnpj'] === null) {
            Log::warning('sync.registration.institution_without_cnpj', [
                'registration_id' => $this->registrationId,
                'agent_id' => data_get($institution, 'id'),
            ]);
        }

        return $institution;
    }

    public function backoff(): array
    {
        return [1, 5, 10, 30, 60];
    }

    public function failed(Throwable $exception): void
    {
        Log::error('sync.registration.failed', [
            'registration_id' => $this->registrationId,
            'message' => $exception->getMessage(),
        ]);
    }
}
