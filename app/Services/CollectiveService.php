<?php

namespace App\Services;

use App\Enums\ProfileSnapshotSource;
use App\Models\Agent;
use App\Models\Collective;
use App\Models\ProfileSnapshot;
use App\Support\DocumentNumber;

class CollectiveService
{
    private const FALLBACK_NAME = 'Nome não informado';

    public function __construct(
        private readonly ProfileSnapshotService $snapshotService,
    ) {}

    /**
     * Usado pelo sync do Mapas: a identidade principal é o id do agente coletivo no Mapas;
     * o CNPJ é o fallback para coletivos que chegaram antes pela planilha.
     */
    public function updateOrCreateByExternalId(int $mapasAgentId, ?string $cnpj, ?string $name): Collective
    {
        $document = DocumentNumber::isCnpj($cnpj) ? DocumentNumber::normalize($cnpj) : null;

        $collective = Collective::where('external_id', $mapasAgentId)->first()
            ?? ($document ? $this->findByDocument($document) : null);

        if ($collective) {
            $collective->fill(array_filter([
                'name' => $this->cleanName($name),
                'external_id' => $collective->external_id ?? $mapasAgentId,
            ]))->save();

            $this->ensureDocumentSnapshot($collective, $document);

            return $collective;
        }

        $collective = Collective::create([
            'name' => $this->cleanName($name) ?? self::FALLBACK_NAME,
            'external_id' => $mapasAgentId,
        ]);

        $this->ensureDocumentSnapshot($collective, $document);

        return $collective;
    }

    /**
     * Usado pela planilha: só aceita CNPJ (14 dígitos). Retorna null para qualquer outro documento.
     */
    public function updateOrCreateByDocument(?string $cnpj, ?string $name): ?Collective
    {
        if (! DocumentNumber::isCnpj($cnpj)) {
            return null;
        }

        $document = DocumentNumber::normalize($cnpj);
        $collective = $this->findByDocument($document);

        if ($collective) {
            if ($newName = $this->cleanName($name)) {
                $collective->update(['name' => $newName]);
            }

            return $collective;
        }

        $collective = Collective::create([
            'name' => $this->cleanName($name) ?? self::FALLBACK_NAME,
        ]);

        $this->ensureDocumentSnapshot($collective, $document);

        return $collective;
    }

    /**
     * Idempotente: vincular o mesmo agente duas vezes não duplica a linha da pivô.
     */
    public function attachAgent(Collective $collective, Agent $agent): void
    {
        $collective->agents()->syncWithoutDetaching([$agent->id]);
    }

    private function findByDocument(string $document): ?Collective
    {
        $collectiveId = ProfileSnapshot::query()
            ->where('cpf_cnpj', $document)
            ->where('object_type', (new Collective)->getMorphClass())
            ->orderByDesc('recorded_at')
            ->value('object_id');

        return $collectiveId ? Collective::find($collectiveId) : null;
    }

    /**
     * Sem um snapshot com o CNPJ o coletivo não seria achado na próxima busca por documento.
     */
    private function ensureDocumentSnapshot(Collective $collective, ?string $document): void
    {
        if ($document === null || $this->findByDocument($document)?->is($collective)) {
            return;
        }

        $this->snapshotService->recordIfChanged(
            $collective,
            ['cpf_cnpj' => $document],
            ProfileSnapshotSource::AGENT_UPDATE,
        );
    }

    private function cleanName(?string $name): ?string
    {
        $name = trim((string) $name);

        return $name === '' ? null : $name;
    }
}
