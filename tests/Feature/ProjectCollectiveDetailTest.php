<?php

namespace Tests\Feature;

use App\Models\Collective;
use App\Models\ProfileSnapshot;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProjectCollectiveDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['monitoring', 'coord_monitoring', 'super_admin', 'legal_analysis', 'coord_legal'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
    }

    public function test_project_detail_exposes_collective_with_latest_snapshot(): void
    {
        $collective = Collective::factory()->create(['name' => 'Associação Cultural Teste']);
        ProfileSnapshot::factory()->create([
            'object_id' => $collective->id,
            'object_type' => 'collective',
            'cpf_cnpj' => '12345678000199',
            'recorded_at' => now(),
        ]);
        $project = Project::factory()->create(['collective_id' => $collective->id]);

        $this->actingAs(User::factory()->create())
            ->get(route('notices.projects.show', [$project->notice, $project]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('project.collective.name', 'Associação Cultural Teste')
                ->where('project.collective.latest_snapshot.cpf_cnpj', '12345678000199')
            );
    }

    public function test_project_detail_exposes_null_collective_for_individual_project(): void
    {
        $project = Project::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('notices.projects.show', [$project->notice, $project]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('project.collective', null));
    }
}
