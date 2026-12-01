<?php

namespace Tests\Feature;

use App\Enums\FileStatus;
use App\Enums\ProjectStageSlug;
use App\Enums\ProjectStageStatus;
use App\Enums\Role as RoleEnum;
use App\Models\File;
use App\Models\LegalAnalysis;
use App\Models\LegalAnalysisFile;
use App\Models\Project;
use App\Models\ProjectRegistrationPhase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LegalAnalysisPhaseFilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // O recarregamento parcial confere se o arquivo da página existe, mas não conhece o padrão `Pagina/Index.vue`.
        config(['inertia.testing.ensure_pages_exist' => false]);

        // A página do projeto consulta usuários por perfil, o que exige os perfis cadastrados.
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web']);
        }
    }

    private function analyst(string $role = 'legal_analysis'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

        return $user;
    }

    private function phase(Project $project, int $order): ProjectRegistrationPhase
    {
        return ProjectRegistrationPhase::create([
            'project_id' => $project->id,
            'registration_id' => 100 + $order,
            'phase_order' => $order,
            'is_first' => $order === 1,
            'status' => 10,
            'data' => ['sections' => []],
            'content_hash' => str_repeat('a', 64),
            'fetched_at' => now(),
        ]);
    }

    private function mapasFile(string $type, int $objectId, string $externalId, array $extra = []): File
    {
        return File::factory()->create(array_merge([
            'object_type' => $type,
            'object_id' => $objectId,
            'source' => 'mapas',
            'external_id' => $externalId,
            'grp' => "rfc_{$externalId}",
            'title' => "Campo {$externalId}",
            'name' => "{$externalId}.pdf",
            'path' => "projects/1/mapas/{$externalId}.pdf",
            'private' => true,
        ], $extra));
    }

    private function projectPageUrl(Project $project): string
    {
        return route('notices.projects.show', [$project->notice_id, $project]);
    }

    /** Abre a página do projeto e carrega a prop adiada, como o Inertia faz no navegador. */
    private function loadLegalAnalysis(Project $project): array
    {
        $payload = [];

        $this->get($this->projectPageUrl($project))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$payload) {
                $page->missing('legalAnalysis')
                    ->loadDeferredProps(function (AssertableInertia $reload) use (&$payload) {
                        $payload = $reload->toArray()['props']['legalAnalysis'];
                    });
            });

        return $payload;
    }

    public function test_page_groups_project_and_phase_files_by_phase(): void
    {
        $this->actingAs($this->analyst());
        $project = Project::factory()->create();
        $phase2 = $this->phase($project, 2);
        $phase3 = $this->phase($project, 3);

        $this->mapasFile('project', $project->id, '1');
        $this->mapasFile('project_registration_phase', $phase3->id, '3');
        $this->mapasFile('project_registration_phase', $phase2->id, '2');
        $this->mapasFile('project', Project::factory()->create()->id, '99');

        $groups = $this->loadLegalAnalysis($project)['groups'];

        $this->assertSame(['Fase 1', 'Fase 2', 'Fase 3'], array_column($groups, 'group'));
        $this->assertSame(['Campo 1'], array_column($groups[0]['files'], 'title'));
        $this->assertSame(['Campo 2'], array_column($groups[1]['files'], 'title'));
    }

    public function test_page_prefers_project_row_when_phase_one_file_is_duplicated(): void
    {
        $this->actingAs($this->analyst());
        $project = Project::factory()->create();
        $phase1 = $this->phase($project, 1);

        $legacy = $this->mapasFile('project', $project->id, '7');
        $this->mapasFile('project_registration_phase', $phase1->id, '7');

        $groups = $this->loadLegalAnalysis($project)['groups'];

        $this->assertCount(1, $groups);
        $this->assertSame([$legacy->id], array_column($groups[0]['files'], 'id'));
    }

    public function test_page_keeps_the_duplicate_that_already_has_a_status(): void
    {
        $this->actingAs($this->analyst());
        $project = Project::factory()->create();
        $phase1 = $this->phase($project, 1);

        $this->mapasFile('project', $project->id, '7');
        $evaluated = $this->mapasFile('project_registration_phase', $phase1->id, '7');
        $analysis = LegalAnalysis::factory()->create(['project_id' => $project->id]);
        LegalAnalysisFile::factory()->create([
            'legal_analysis_id' => $analysis->id,
            'file_id' => $evaluated->id,
            'status' => FileStatus::VALID,
        ]);

        $files = $this->loadLegalAnalysis($project)['groups'][0]['files'];

        $this->assertSame([$evaluated->id], array_column($files, 'id'));
        $this->assertSame('valid', $files[0]['status']);
    }

    public function test_page_loads_statuses_in_a_single_query(): void
    {
        $this->actingAs($this->analyst());
        $project = Project::factory()->create();
        $phase = $this->phase($project, 2);
        foreach (range(1, 6) as $i) {
            $this->mapasFile('project_registration_phase', $phase->id, (string) $i);
        }
        LegalAnalysis::factory()->create(['project_id' => $project->id]);

        \DB::enableQueryLog();
        $this->loadLegalAnalysis($project);
        $statusQueries = collect(\DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'legal_analysis_files'));

        $this->assertCount(1, $statusQueries);
    }

    public function test_phase_file_can_be_served_and_evaluated(): void
    {
        $this->actingAs($this->analyst());
        Storage::fake('public');
        $project = Project::factory()->create();
        $phase = $this->phase($project, 2);
        $file = $this->mapasFile('project_registration_phase', $phase->id, '5');
        Storage::disk('public')->put($file->path, '%PDF-1.4 conteudo');

        $this->get(route('legal-analysis.files.serve', [$project, $file]))->assertOk();

        $this->putJson(route('legal-analysis.update-status', [$project, $file]), ['status' => 'valid'])
            ->assertOk();

        $this->assertDatabaseHas('legal_analysis_files', ['file_id' => $file->id]);
    }

    public function test_file_from_another_project_returns_404(): void
    {
        $this->actingAs($this->analyst());
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $file = $this->mapasFile('project_registration_phase', $this->phase($other, 2)->id, '8');

        $this->get(route('legal-analysis.files.serve', [$project, $file]))->assertNotFound();
        $this->putJson(route('legal-analysis.update-status', [$project, $file]), ['status' => 'valid'])
            ->assertNotFound();
    }

    public function test_html_is_forced_to_download_and_never_inline(): void
    {
        $this->actingAs($this->analyst());
        Storage::fake('public');
        $project = Project::factory()->create();
        $file = $this->mapasFile('project', $project->id, '9', ['name' => 'x.html', 'path' => 'projects/1/mapas/9.html']);
        Storage::disk('public')->put($file->path, '<script>alert(1)</script>');

        $response = $this->get(route('legal-analysis.files.serve', [$project, $file]));

        $response->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
    }

    public static function viewOnlyRoles(): array
    {
        return collect(RoleEnum::values())
            ->diff(RoleEnum::legalAnalysisEvaluationRoles())
            ->mapWithKeys(fn (string $role) => [$role => [$role]])
            ->all();
    }

    public static function evaluationRoles(): array
    {
        return [
            'legal_analysis' => ['legal_analysis'],
            'super_admin' => ['super_admin'],
        ];
    }

    #[DataProvider('viewOnlyRoles')]
    public function test_other_roles_can_view_but_not_evaluate(string $role): void
    {
        $this->actingAs($this->analyst($role));
        Storage::fake('public');
        $project = Project::factory()->create();
        $file = $this->mapasFile('project', $project->id, '10');
        Storage::disk('public')->put($file->path, '%PDF-1.4 conteudo');

        $this->assertCount(1, $this->loadLegalAnalysis($project)['groups']);
        $this->get(route('legal-analysis.files.serve', [$project, $file]))->assertOk();

        $this->putJson(route('legal-analysis.update-status', [$project, $file]), ['status' => 'valid'])
            ->assertForbidden();

        $this->assertDatabaseCount('legal_analysis_files', 0);
    }

    #[DataProvider('evaluationRoles')]
    public function test_evaluation_roles_can_evaluate(string $role): void
    {
        $this->actingAs($this->analyst($role));
        $project = Project::factory()->create();
        $file = $this->mapasFile('project', $project->id, '10');

        $this->putJson(route('legal-analysis.update-status', [$project, $file]), ['status' => 'valid'])
            ->assertOk();

        $this->assertDatabaseHas('legal_analysis_files', ['file_id' => $file->id]);
    }

    #[DataProvider('evaluationRoles')]
    public function test_cannot_evaluate_after_legal_analysis_stage_is_approved(string $role): void
    {
        $this->actingAs($this->analyst($role));
        $project = Project::factory()->create();
        $file = $this->mapasFile('project', $project->id, '11');
        $project->stages()->where('slug', ProjectStageSlug::ANALISE_JURIDICA)
            ->update(['status' => ProjectStageStatus::APROVADO]);

        $this->putJson(route('legal-analysis.update-status', [$project, $file]), ['status' => 'valid'])
            ->assertStatus(422);

        $this->assertDatabaseCount('legal_analysis_files', 0);
    }

    public function test_non_mapas_project_files_are_not_labeled_as_phase_one(): void
    {
        $this->actingAs($this->analyst());
        $project = Project::factory()->create();
        $this->mapasFile('project', $project->id, '1');
        $this->mapasFile('project', $project->id, '12', ['source' => 'upload', 'grp' => 'certidoes']);

        $groups = $this->loadLegalAnalysis($project)['groups'];

        $this->assertSame(['Fase 1', 'certidoes'], array_column($groups, 'group'));
        $this->assertNull($groups[1]['phase_order']);
        $this->assertCount(2, array_unique(array_column($groups, 'key')));
    }

    public function test_group_keys_are_unique_even_when_an_upload_group_is_named_like_a_phase(): void
    {
        $this->actingAs($this->analyst());
        $project = Project::factory()->create();
        $this->mapasFile('project', $project->id, '1');
        $this->mapasFile('project', $project->id, '2', ['source' => 'upload', 'grp' => 'Fase 1']);

        $groups = $this->loadLegalAnalysis($project)['groups'];

        $this->assertSame(['Fase 1', 'Fase 1'], array_column($groups, 'group'));
        $this->assertCount(2, array_unique(array_column($groups, 'key')));
    }
}
