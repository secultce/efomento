<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Collective;
use App\Services\AgentService;
use App\Services\CollectiveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectiveServiceTest extends TestCase
{
    use RefreshDatabase;

    private const CNPJ = '11222333000181';

    private CollectiveService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CollectiveService::class);
    }

    public function test_cria_coletivo_por_cnpj_e_encontra_na_segunda_chamada(): void
    {
        $first = $this->service->updateOrCreateByDocument('11.222.333/0001-81', 'Instituto Exemplo');
        $second = $this->service->updateOrCreateByDocument(self::CNPJ, 'Instituto Exemplo Ltda');

        $this->assertTrue($first->is($second));
        $this->assertSame('Instituto Exemplo Ltda', $second->fresh()->name);
        $this->assertSame(1, Collective::count());
        $this->assertDatabaseHas('profile_snapshots', [
            'object_type' => 'collective',
            'object_id' => $first->id,
            'cpf_cnpj' => self::CNPJ,
        ]);
    }

    public function test_recusa_cpf_e_documento_invalido(): void
    {
        $this->assertNull($this->service->updateOrCreateByDocument('52998224725', 'Pessoa'));
        $this->assertNull($this->service->updateOrCreateByDocument('123', 'Pessoa'));
        $this->assertNull($this->service->updateOrCreateByDocument(null, 'Pessoa'));
        $this->assertSame(0, Collective::count());
    }

    public function test_nome_vazio_nao_sobrescreve_nome_existente(): void
    {
        $collective = $this->service->updateOrCreateByDocument(self::CNPJ, 'Instituto Exemplo');
        $this->service->updateOrCreateByDocument(self::CNPJ, '   ');

        $this->assertSame('Instituto Exemplo', $collective->fresh()->name);
    }

    public function test_external_id_e_a_identidade_principal(): void
    {
        $first = $this->service->updateOrCreateByExternalId(777, self::CNPJ, 'Instituto Exemplo');
        $second = $this->service->updateOrCreateByExternalId(777, null, 'Instituto Renomeado');

        $this->assertTrue($first->is($second));
        $this->assertSame('Instituto Renomeado', $second->fresh()->name);
        $this->assertSame(1, Collective::count());
    }

    public function test_coletivo_criado_pela_planilha_recebe_external_id_depois(): void
    {
        $fromSheet = $this->service->updateOrCreateByDocument(self::CNPJ, 'Instituto Exemplo');
        $fromMapas = $this->service->updateOrCreateByExternalId(777, self::CNPJ, 'Instituto Exemplo');

        $this->assertTrue($fromSheet->is($fromMapas));
        $this->assertSame(777, $fromMapas->fresh()->external_id);
        $this->assertSame(1, Collective::count());
    }

    public function test_relacionamento_n_para_n_e_idempotente(): void
    {
        $collectiveA = Collective::factory()->create();
        $collectiveB = Collective::factory()->create();
        $agent1 = Agent::factory()->create();
        $agent2 = Agent::factory()->create();

        $this->service->attachAgent($collectiveA, $agent1);
        $this->service->attachAgent($collectiveA, $agent1);
        $this->service->attachAgent($collectiveA, $agent2);
        $this->service->attachAgent($collectiveB, $agent1);

        $this->assertCount(2, $collectiveA->agents);
        $this->assertCount(2, $agent1->collectives);
        $this->assertCount(1, $agent2->collectives);
        $this->assertDatabaseCount('agent_collective', 3);
    }

    public function test_agent_service_nao_cria_agente_para_cnpj(): void
    {
        $this->assertNull(app(AgentService::class)->updateOrCreatedByDocument(self::CNPJ, 'Instituto Exemplo'));
        $this->assertSame(0, Agent::count());
    }
}
