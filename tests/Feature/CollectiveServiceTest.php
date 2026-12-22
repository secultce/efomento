<?php

namespace Tests\Feature;

use App\Enums\ProfileSnapshotSource;
use App\Models\Agent;
use App\Models\Collective;
use App\Services\AgentService;
use App\Services\CollectiveService;
use App\Services\ProfileSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_creates_collective_by_cnpj_and_finds_it_on_second_call(): void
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

    public function test_rejects_cpf_and_invalid_document(): void
    {
        $this->assertNull($this->service->updateOrCreateByDocument('52998224725', 'Pessoa'));
        $this->assertNull($this->service->updateOrCreateByDocument('123', 'Pessoa'));
        $this->assertNull($this->service->updateOrCreateByDocument(null, 'Pessoa'));
        $this->assertSame(0, Collective::count());
    }

    public function test_empty_name_does_not_overwrite_existing_name(): void
    {
        $collective = $this->service->updateOrCreateByDocument(self::CNPJ, 'Instituto Exemplo');
        $this->service->updateOrCreateByDocument(self::CNPJ, '   ');

        $this->assertSame('Instituto Exemplo', $collective->fresh()->name);
    }

    public function test_external_id_is_the_main_identity(): void
    {
        $first = $this->service->updateOrCreateByExternalId(777, self::CNPJ, 'Instituto Exemplo');
        $second = $this->service->updateOrCreateByExternalId(777, null, 'Instituto Renomeado');

        $this->assertTrue($first->is($second));
        $this->assertSame('Instituto Renomeado', $second->fresh()->name);
        $this->assertSame(1, Collective::count());
    }

    public function test_collective_created_by_spreadsheet_gets_external_id_later(): void
    {
        $fromSheet = $this->service->updateOrCreateByDocument(self::CNPJ, 'Instituto Exemplo');
        $fromMapas = $this->service->updateOrCreateByExternalId(777, self::CNPJ, 'Instituto Exemplo');

        $this->assertTrue($fromSheet->is($fromMapas));
        $this->assertSame(777, $fromMapas->fresh()->external_id);
        $this->assertSame(1, Collective::count());
    }

    public function test_many_to_many_relation_is_idempotent(): void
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

    public function test_agent_service_does_not_create_agent_for_cnpj(): void
    {
        $this->assertNull(app(AgentService::class)->updateOrCreatedByDocument(self::CNPJ, 'Instituto Exemplo'));
        $this->assertSame(0, Agent::count());
    }

    public function test_collective_is_identified_only_by_its_current_cnpj(): void
    {
        $old = $this->service->updateOrCreateByDocument(self::CNPJ, 'Instituto');
        app(ProfileSnapshotService::class)->record(
            $old,
            ['cpf_cnpj' => '99888777000166', 'recorded_at' => now()->addMinute()],
            ProfileSnapshotSource::AGENT_UPDATE,
        );

        $byOldDocument = $this->service->updateOrCreateByDocument(self::CNPJ, 'Outro Instituto');
        $byCurrentDocument = $this->service->updateOrCreateByDocument('99888777000166', 'Instituto');

        $this->assertFalse($byOldDocument->is($old));
        $this->assertTrue($byCurrentDocument->is($old));
        $this->assertSame(2, Collective::count());
    }

    public function test_creation_holds_a_lock_on_the_cnpj_until_the_transaction_ends(): void
    {
        $this->service->updateOrCreateByDocument(self::CNPJ, 'Instituto');
        $this->service->updateOrCreateByExternalId(777, '99888777000166', 'Outro');

        // Outra sessão (outro worker) não consegue o lock dos CNPJs em criação, mas consegue o de um CNPJ livre.
        $other = DB::connectUsing('lock_probe', config('database.connections.'.config('database.default')), true);
        $tryLock = fn (string $cnpj) => (bool) $other->selectOne(
            'select pg_try_advisory_xact_lock(hashtextextended(?, 0)) as acquired',
            ['collective:'.$cnpj]
        )->acquired;

        $this->assertFalse($tryLock(self::CNPJ));
        $this->assertFalse($tryLock('99888777000166'));
        $this->assertTrue($tryLock('55444333000122'));
    }
}
