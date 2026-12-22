<?php

namespace Tests\Feature;

use App\Enums\ProfileSnapshotSource;
use App\Models\Agent;
use App\Models\Collective;
use App\Models\ProfileSnapshot;
use App\Models\Project;
use App\Services\CollectiveBackfillService;
use App\Services\CollectiveService;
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

    public function test_scenario_a_converts_links_and_removes_cnpj_agent(): void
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

    public function test_scenario_b_sets_collective_id_and_keeps_agent(): void
    {
        $cnpjAgent = $this->cnpjAgent();
        $project = $this->projectWithCnpjSnapshot($cnpjAgent);

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $collective = Collective::firstOrFail();
        $this->assertSame($collective->id, $project->fresh()->collective_id);
        $this->assertSame($cnpjAgent->id, $project->fresh()->agent_id);
        $this->assertNotSoftDeleted('agents', ['id' => $cnpjAgent->id]);
    }

    public function test_dry_run_writes_nothing(): void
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

    public function test_second_run_is_idempotent(): void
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

    public function test_agents_with_same_cnpj_converge_to_one_collective(): void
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

    public function test_new_collective_latest_snapshot_keeps_the_migrated_contact_data(): void
    {
        $cnpjAgent = $this->cnpjAgent();
        $cnpjAgent->latestSnapshot->update(['phone' => '85999990000', 'email' => 'migrado@instituto.test']);
        $this->projectWithCnpjSnapshot($this->individualAgent());

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $latest = Collective::firstOrFail()->latestSnapshot;
        $this->assertSame(self::CNPJ, $latest->cpf_cnpj);
        $this->assertSame('85999990000', $latest->phone);
        $this->assertSame('migrado@instituto.test', $latest->email);
    }

    public function test_project_already_linked_to_another_collective_keeps_its_link(): void
    {
        $this->cnpjAgent();
        $other = Collective::factory()->create();
        $project = $this->projectWithCnpjSnapshot($this->individualAgent());
        $project->update(['collective_id' => $other->id]);

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $this->assertSame($other->id, $project->fresh()->collective_id);
    }

    public function test_project_is_matched_by_its_current_cnpj_not_by_a_historical_one(): void
    {
        $this->cnpjAgent();
        $project = $this->projectWithCnpjSnapshot($this->individualAgent());
        ProfileSnapshot::factory()->forProject()->create([
            'object_id' => $project->id,
            'cpf_cnpj' => '99888777000166',
            'recorded_at' => now()->addMinute(),
        ]);

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $this->assertNull($project->fresh()->collective_id);
    }

    public function test_summary_counts_distinct_projects_when_agents_share_a_cnpj(): void
    {
        $this->cnpjAgent();
        $this->cnpjAgent();
        $this->projectWithCnpjSnapshot($this->individualAgent());
        $this->projectWithCnpjSnapshot($this->cnpjAgent());

        $summary = app(CollectiveBackfillService::class)->run(true);

        $this->assertSame(1, $summary['linked']);
        $this->assertSame(1, $summary['pending']);
    }

    public function test_moving_snapshots_does_not_duplicate_copies_left_by_a_previous_run(): void
    {
        $cnpjAgent = $this->cnpjAgent();
        $project = $this->projectWithCnpjSnapshot($cnpjAgent);

        $this->artisan('app:backfill-collectives')->assertSuccessful();
        $collective = Collective::firstOrFail();
        $copies = $collective->profileSnapshots()->count();

        $project->update(['agent_id' => $this->individualAgent()->id]);
        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $this->assertSame($copies, $collective->profileSnapshots()->count());
        $this->assertSoftDeleted('agents', ['id' => $cnpjAgent->id]);
    }

    public function test_snapshots_with_same_key_but_different_contact_are_both_kept(): void
    {
        foreach (['primeiro@instituto.test', 'segundo@instituto.test'] as $email) {
            $agent = Agent::factory()->create();
            ProfileSnapshot::factory()->create([
                'object_id' => $agent->id,
                'object_type' => 'agent',
                'cpf_cnpj' => self::CNPJ,
                'source' => ProfileSnapshotSource::AGENT_UPDATE,
                'recorded_at' => '2026-01-01 10:00:00',
                'email' => $email,
            ]);
        }

        $this->artisan('app:backfill-collectives')->assertSuccessful();
        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $this->assertSame(
            ['primeiro@instituto.test', 'segundo@instituto.test'],
            Collective::sole()->profileSnapshots()->orderBy('email')->pluck('email')->all()
        );
    }

    public function test_project_pointing_to_the_agent_but_with_another_current_cnpj_is_not_linked(): void
    {
        $cnpjAgent = $this->cnpjAgent();
        $project = Project::factory()->create(['agent_id' => $cnpjAgent->id]);
        ProfileSnapshot::factory()->forProject()->create([
            'object_id' => $project->id,
            'cpf_cnpj' => '99888777000166',
        ]);

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $this->assertNull($project->fresh()->collective_id);
        $this->assertNotSoftDeleted('agents', ['id' => $cnpjAgent->id]);
    }

    public function test_formatted_cnpj_in_legacy_snapshot_reuses_the_same_collective(): void
    {
        $this->cnpjAgent('11.222.333/0001-81');
        $this->cnpjAgent();

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $this->assertSame(1, Collective::count());
    }

    public function test_agent_with_a_replaced_cnpj_does_not_absorb_agents_with_the_old_one(): void
    {
        $changed = Agent::factory()->create();
        foreach ([['11222333000181', '2026-01-01 10:00:00'], ['99888777000166', '2026-06-01 10:00:00']] as [$cnpj, $at]) {
            ProfileSnapshot::factory()->create([
                'object_id' => $changed->id,
                'object_type' => 'agent',
                'cpf_cnpj' => $cnpj,
                'source' => ProfileSnapshotSource::AGENT_UPDATE,
                'recorded_at' => $at,
            ]);
        }
        $this->cnpjAgent('11222333000181');
        $project = $this->projectWithCnpjSnapshot($this->individualAgent(), '11222333000181');

        $this->artisan('app:backfill-collectives')->assertSuccessful();

        $this->assertSame(2, Collective::count());
        $linked = Collective::findOrFail($project->fresh()->collective_id);
        $this->assertSame('11222333000181', app(CollectiveService::class)->currentDocument($linked));
    }
}
