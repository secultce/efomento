<?php

namespace App\Services;

use App\Enums\ProfileSnapshotSource;
use App\Models\Agent;
use App\Models\Collective;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;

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

        return DB::transaction(function () use ($mapasAgentId, $document, $name) {
            if ($document) {
                $this->lockDocument($document);
            }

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
        });
    }

    /**
     * Usado pela planilha: só aceita CNPJ (14 dígitos). Retorna null para qualquer outro documento.
     */
    public function updateOrCreateByDocument(?string $cnpj, ?string $name, bool $recordDocumentSnapshot = true): ?Collective
    {
        if (! DocumentNumber::isCnpj($cnpj)) {
            return null;
        }

        $document = DocumentNumber::normalize($cnpj);

        return DB::transaction(function () use ($document, $name, $recordDocumentSnapshot) {
            $this->lockDocument($document);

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

            // O backfill transfere os snapshots reais do agente legado (que já levam o CNPJ); um snapshot só
            // com o documento, mais recente, esconderia telefone, e-mail e endereço migrados.
            if ($recordDocumentSnapshot) {
                $this->ensureDocumentSnapshot($collective, $document);
            }

            return $collective;
        });
    }

    /**
     * Último CNPJ conhecido do coletivo (ignora snapshots sem documento), ou null.
     */
    public function currentDocument(Collective $collective): ?string
    {
        $document = $collective->profileSnapshots()
            ->whereNotNull('cpf_cnpj')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->value('cpf_cnpj');

        return DocumentNumber::isCnpj($document) ? DocumentNumber::normalize($document) : null;
    }

    /**
     * Idempotente: vincular o mesmo agente duas vezes não duplica a linha da pivô.
     */
    public function attachAgent(Collective $collective, Agent $agent): void
    {
        $collective->agents()->syncWithoutDetaching([$agent->id]);
    }

    /**
     * Coletivo cujo CNPJ VIGENTE (último snapshot com documento) é este. Um CNPJ antigo, já substituído,
     * não identifica o coletivo: senão projetos de CNPJs atuais diferentes seriam reunidos nele.
     * Ignora a formatação do documento gravado.
     */
    public function findByDocument(string $document): ?Collective
    {
        $row = DB::selectOne(
            <<<'SQL'
            select object_id from (
                select distinct on (object_id) object_id, cpf_cnpj, recorded_at, id
                from profile_snapshots
                where object_type = ? and cpf_cnpj is not null
                order by object_id, recorded_at desc, id desc
            ) latest
            where regexp_replace(cpf_cnpj, '\D', '', 'g') = ?
            order by recorded_at desc, id desc
            limit 1
            SQL,
            [(new Collective)->getMorphClass(), $document]
        );

        return $row ? Collective::find($row->object_id) : null;
    }

    /**
     * Serializa a criação por CNPJ: o coletivo (e o snapshot com o documento) ainda não existe quando duas
     * execuções paralelas procuram o mesmo CNPJ, então não há linha para travar. O lock vale até o fim da
     * transação, quando o coletivo recém-criado já é visível para a execução que estava esperando.
     */
    private function lockDocument(string $document): void
    {
        DB::selectOne('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['collective:'.$document]);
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
