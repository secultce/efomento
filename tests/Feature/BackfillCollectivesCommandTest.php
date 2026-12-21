<?php

namespace Tests\Feature;

use App\Enums\ProfileSnapshotSource;
use App\Models\Agent;
use App\Models\Collective;
use App\Models\ProfileSnapshot;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BackfillCollectivesCommandTest extends TestCase
{
    use RefreshDatabase;

    private const CNPJ = '11222333000181';

    private function cnpjAgent(string $cnpj = self::CNPJ): Agent
    {
        $agent = Agent::factory()->create();

        ProfileSnapshot::factory()->create([
            'object_id' => $agent->id,
            'object_type' => 'agent',
            'cpf_cnpj' => $cnpj,
            'source' => ProfileSnapshotSource::AGENT_UPDATE,
        ]);

        return $agent;
    }

    private function individualAgent(): Agent
    {
        $agent = Agent::factory()->create();

        ProfileSnapshot::factory()->create([
            'object_id' => $agent->id,
            'object_type' => 'agent',
            'cpf_cnpj' => '52998224725',
        ]);

        return $agent;
    }

    private function projectWithCnpjSnapshot(Agent $owner, string $cnpj = self::CNPJ): Project
    {
        $project = Project::factory()->create(['agent_id' => $owner->id]);

        ProfileSnapshot::factory()->forProject()->create([
            'object_id' => $project->id,
            'cpf_cnpj' => $cnpj,
        ]);

        return $project;
    }

    public function test_cenario_a_converte_vincula_e_remove_agente_cnpj(): void
    {
        $cnpjAgent = $this->cnpjAgent();
        $individual = $this->individualAgent();
        $project = $this->projectWithCnpjSnapshot($individual);

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $collective = Collective::firstOrFail();
        $this->assertSame($collective->id, $project->fresh()->collective_id);
        $this->assertSame($individual->id, $project->fresh()->agent_id);
        $this->assertTrue($collective->agents()->whereKey($individual->id)->exists());
        $this->assertSoftDeleted('agents', ['id' => $cnpjAgent->id]);
        $this->assertDatabaseHas('profile_snapshots', [
            'object_type' => 'collective',
            'object_id' => $collective->id,
            'cpf_cnpj' => self::CNPJ,
        ]);
        $this->assertDatabaseMissing('profile_snapshots', ['object_type' => 'agent', 'object_id' => $cnpjAgent->id]);
    }

    public function test_cenario_b_define_collective_id_e_mantem_agente(): void
    {
        $cnpjAgent = $this->cnpjAgent();
        $project = $this->projectWithCnpjSnapshot($cnpjAgent);

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $collective = Collective::firstOrFail();
        $this->assertSame($collective->id, $project->fresh()->collective_id);
        $this->assertSame($cnpjAgent->id, $project->fresh()->agent_id);
        $this->assertNotSoftDeleted('agents', ['id' => $cnpjAgent->id]);
    }

    public function test_dry_run_nao_grava_nada(): void
    {
        $cnpjAgent = $this->cnpjAgent();
        $individual = $this->individualAgent();
        $project = $this->projectWithCnpjSnapshot($individual);

        $this->artisan('app:backfill-collectives --dry-run')->assertSuccessful();

        $this->assertSame(0, Collective::count());
        $this->assertNull($project->fresh()->collective_id);
        $this->assertNotSoftDeleted('agents', ['id' => $cnpjAgent->id]);
        $this->assertDatabaseHas('profile_snapshots', ['object_type' => 'agent', 'object_id' => $cnpjAgent->id]);
    }

    public function test_segunda_execucao_e_idempotente(): void
    {
        $this->cnpjAgent();
        $individual = $this->individualAgent();
        $this->projectWithCnpjSnapshot($individual);

        $pendingAgent = $this->cnpjAgent('99888777000166');
        $this->projectWithCnpjSnapshot($pendingAgent, '99888777000166');

        $this->artisan('app:backfill-collectives')->assertSuccessful();
        $collectives = Collective::count();
        $snapshots = ProfileSnapshot::count();
        $pivots = DB::table('agent_collective')->count();

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $this->assertSame(2, $collectives);
        $this->assertSame($collectives, Collective::count());
        $this->assertSame($snapshots, ProfileSnapshot::count());
        $this->assertSame($pivots, DB::table('agent_collective')->count());
    }

    public function test_agentes_com_mesmo_cnpj_convergem_para_um_coletivo(): void
    {
        $first = $this->cnpjAgent();
        $second = $this->cnpjAgent();
        $individual = $this->individualAgent();
        $projectA = $this->projectWithCnpjSnapshot($individual);
        $projectB = $this->projectWithCnpjSnapshot($second);

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $this->assertSame(1, Collective::count());
        $collectiveId = Collective::firstOrFail()->id;
        $this->assertSame($collectiveId, $projectA->fresh()->collective_id);
        $this->assertSame($collectiveId, $projectB->fresh()->collective_id);
        $this->assertSoftDeleted('agents', ['id' => $first->id]);
        $this->assertNotSoftDeleted('agents', ['id' => $second->id]);
    }
}
