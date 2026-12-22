<?php

namespace Tests\Feature;

use App\Enums\ProfileSnapshotSource;
use App\Jobs\SyncRegistrationDetailsJob;
use App\Models\Agent;
use App\Models\Collective;
use App\Models\Notice;
use App\Models\ProfileSnapshot;
use App\Models\Project;
use App\Services\ProfileSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncRegistrationDetailsCollectiveTest extends TestCase
{
    use RefreshDatabase;

    private const REGISTRATION_ID = 9000001;

    private const OWNER_ID = 500100;

    private const INSTITUTION_ID = 600200;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'efomento.mapas_domain' => 'https://mapas.test',
            'efomento.http_retries' => 1,
        ]);

        Cache::flush();
        Bus::fake();
    }

    private function fixture(string $name): array
    {
        return json_decode(
            file_get_contents(base_path("tests/Fixtures/mapas/{$name}.json")),
            true,
            flags: JSON_THROW_ON_ERROR
        );
    }

    /**
     * @param  array<int, array>  $agents  agentes por id devolvidos por /api/agent/findOne
     */
    private function fakeMapas(array $details, array $agents): void
    {
        Http::fake(function (Request $request) use ($details, $agents) {
            if (str_contains($request->url(), '/registration/detalhes/')) {
                return Http::response($details);
            }

            if (str_contains($request->url(), '/api/agent/findOne')) {
                preg_match('/EQ\((\d+)\)/', (string) data_get($request->data(), 'id'), $match);

                return Http::response($agents[(int) $match[1]] ?? [], isset($agents[(int) $match[1]]) ? 200 : 404);
            }

            return Http::response([], 404);
        });
    }

    private function noticeWith(?string $relation, int $externalId = 7784): Notice
    {
        return Notice::factory()->create([
            'external_id' => $externalId,
            'use_agent_relation_institution' => $relation,
        ]);
    }

    private function runJob(): void
    {
        $registration = ['id' => self::REGISTRATION_ID, 'createTimestamp' => ['date' => '2026-01-01 10:00:00']];

        $this->app->call([new SyncRegistrationDetailsJob(self::REGISTRATION_ID, $registration), 'handle']);
    }

    private function cnpjScenario(): void
    {
        $this->fakeMapas($this->fixture('registration_details_cnpj'), [
            self::OWNER_ID => $this->fixture('agent_individual'),
            self::INSTITUTION_ID => $this->fixture('agent_collective'),
        ]);
    }

    public function test_cnpj_notice_creates_collective_linked_to_individual_and_project(): void
    {
        $this->noticeWith('required');
        $this->cnpjScenario();

        $this->runJob();

        $collective = Collective::sole();
        $project = Project::sole();
        $agent = Agent::sole();

        $this->assertSame(self::INSTITUTION_ID, $collective->external_id);
        $this->assertSame('Instituto Exemplo Cultural', $collective->name);
        $this->assertSame($collective->id, $project->collective_id);
        $this->assertSame($agent->id, $project->agent_id);
        $this->assertTrue($collective->agents->contains($agent));

        $this->assertSame('11222333000181', $collective->latestSnapshot->cpf_cnpj);
        $this->assertSame('contato@instituto.example', $collective->latestSnapshot->email);
        $this->assertSame('52998224725', $agent->latestSnapshot->cpf_cnpj);
        $this->assertSame(
            0,
            ProfileSnapshot::where('object_type', 'agent')->whereRaw('LENGTH(cpf_cnpj) = 14')->count()
        );
    }

    public function test_running_twice_does_not_duplicate_anything(): void
    {
        $this->noticeWith('required');
        $this->cnpjScenario();

        $this->runJob();
        $this->runJob();

        $this->assertSame(1, Collective::count());
        $this->assertSame(1, Agent::count());
        $this->assertSame(1, Project::count());
        $this->assertDatabaseCount('agent_collective', 1);
    }

    public function test_non_cnpj_notice_does_not_create_collective_nor_look_for_institution(): void
    {
        $this->noticeWith('dontUse', 7049);
        $this->fakeMapas($this->fixture('registration_details_non_cnpj'), [
            self::OWNER_ID => $this->fixture('agent_individual'),
        ]);

        $this->runJob();

        $this->assertSame(0, Collective::count());
        $this->assertNull(Project::sole()->collective_id);
        Http::assertSentCount(2);
    }

    public function test_optional_notice_is_not_treated_as_cnpj(): void
    {
        $this->noticeWith('optional');
        $this->cnpjScenario();

        $this->runJob();

        $this->assertSame(0, Collective::count());
        $this->assertNull(Project::sole()->collective_id);
    }

    public function test_cnpj_notice_without_institution_slot_still_creates_project(): void
    {
        $this->noticeWith('required');
        $this->fakeMapas($this->fixture('registration_details_cnpj_without_institution'), [
            self::OWNER_ID => $this->fixture('agent_individual'),
        ]);

        $this->runJob();

        $this->assertSame(0, Collective::count());
        $this->assertNull(Project::sole()->collective_id);
    }

    public function test_institution_that_is_not_a_collective_is_ignored(): void
    {
        $this->noticeWith('required');
        $this->fakeMapas($this->fixture('registration_details_cnpj'), [
            self::OWNER_ID => $this->fixture('agent_individual'),
            self::INSTITUTION_ID => [...$this->fixture('agent_individual'), 'id' => self::INSTITUTION_ID],
        ]);

        $this->runJob();

        $this->assertSame(0, Collective::count());
        $this->assertNull(Project::sole()->collective_id);
    }

    public function test_collective_without_cnpj_in_mapas_is_created_and_cnpj_comes_later(): void
    {
        $this->noticeWith('required');
        $this->fakeMapas($this->fixture('registration_details_cnpj'), [
            self::OWNER_ID => $this->fixture('agent_individual'),
            self::INSTITUTION_ID => [...$this->fixture('agent_collective'), 'cnpj' => null, 'documento' => null],
        ]);

        $this->runJob();

        $collective = Collective::sole();
        $this->assertSame(self::INSTITUTION_ID, $collective->external_id);
        $this->assertSame($collective->id, Project::sole()->collective_id);
        $this->assertNull($collective->latestSnapshot?->cpf_cnpj);
    }

    public function test_cnpj_is_read_from_documento_when_cnpj_field_is_empty(): void
    {
        $this->noticeWith('required');
        $this->fakeMapas($this->fixture('registration_details_cnpj'), [
            self::OWNER_ID => $this->fixture('agent_individual'),
            self::INSTITUTION_ID => [
                ...$this->fixture('agent_collective'),
                'cnpj' => null,
                'cpf' => '529.982.247-25',
                'documento' => '11222333000181',
            ],
        ]);

        $this->runJob();

        $this->assertSame('11222333000181', Collective::sole()->latestSnapshot->cpf_cnpj);
    }

    public function test_existing_project_pointing_to_cnpj_agent_is_repointed_to_individual(): void
    {
        $notice = $this->noticeWith('required');
        $cnpjAgent = Agent::factory()->create();
        app(ProfileSnapshotService::class)->record(
            $cnpjAgent,
            ['cpf_cnpj' => '11222333000181'],
            ProfileSnapshotSource::AGENT_UPDATE,
        );
        Project::factory()->create([
            'registration_id' => self::REGISTRATION_ID,
            'notice_id' => $notice->id,
            'agent_id' => $cnpjAgent->id,
        ]);
        $this->cnpjScenario();

        $this->runJob();

        $project = Project::sole();
        $individual = Agent::where('id', '!=', $cnpjAgent->id)->sole();

        $this->assertSame($individual->id, $project->agent_id);
        $this->assertSame(Collective::sole()->id, $project->collective_id);
    }

    public function test_existing_project_with_individual_agent_keeps_its_agent_and_gets_collective(): void
    {
        $notice = $this->noticeWith('required');
        $individual = Agent::factory()->create();
        app(ProfileSnapshotService::class)->record(
            $individual,
            ['cpf_cnpj' => '52998224725'],
            ProfileSnapshotSource::AGENT_UPDATE,
        );
        Project::factory()->create([
            'registration_id' => self::REGISTRATION_ID,
            'notice_id' => $notice->id,
            'agent_id' => $individual->id,
        ]);
        $this->cnpjScenario();

        $this->runJob();

        $project = Project::sole();
        $this->assertSame($individual->id, $project->agent_id);
        $this->assertSame(Collective::sole()->id, $project->collective_id);
        $this->assertSame(1, Agent::count());
    }

    public function test_sync_without_cnpj_in_mapas_keeps_the_known_cnpj_as_current(): void
    {
        $this->noticeWith('required');
        $this->cnpjScenario();
        $this->runJob();
        $collective = Collective::sole();

        Cache::flush();
        $this->fakeMapas($this->fixture('registration_details_cnpj'), [
            self::OWNER_ID => $this->fixture('agent_individual'),
            self::INSTITUTION_ID => [...$this->fixture('agent_collective'), 'cnpj' => null, 'documento' => null, 'name' => 'Instituto Renomeado'],
        ]);
        $this->runJob();

        $this->assertSame(1, Collective::count());
        $this->assertSame('11222333000181', $collective->fresh()->latestSnapshot->cpf_cnpj);
    }

    public function test_existing_project_pointing_to_cnpj_agent_is_repointed_even_without_institution(): void
    {
        $notice = $this->noticeWith('required');
        $cnpjAgent = Agent::factory()->create();
        app(ProfileSnapshotService::class)->record(
            $cnpjAgent,
            ['cpf_cnpj' => '11222333000181'],
            ProfileSnapshotSource::AGENT_UPDATE,
        );
        Project::factory()->create([
            'registration_id' => self::REGISTRATION_ID,
            'notice_id' => $notice->id,
            'agent_id' => $cnpjAgent->id,
        ]);
        $this->fakeMapas($this->fixture('registration_details_cnpj_without_institution'), [
            self::OWNER_ID => $this->fixture('agent_individual'),
        ]);

        $this->runJob();

        $project = Project::sole();
        $this->assertNotSame($cnpjAgent->id, $project->agent_id);
        $this->assertSame(52998224725, (int) $project->agent->latestSnapshot->cpf_cnpj);
        $this->assertNull($project->collective_id);
    }
}
