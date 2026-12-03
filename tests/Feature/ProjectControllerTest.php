<?php

namespace Tests\Feature;

use App\Enums\MonitoringReportRequestDeadline;
use App\Enums\ProjectStageSlug;
use App\Enums\ProjectStageStatus;
use App\Models\BudgetAllocation;
use App\Models\Monitoring;
use App\Models\Notice;
use App\Models\Opening;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProjectControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'monitoring', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'coord_monitoring', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'legal_analysis', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'coord_legal', 'guard_name' => 'web']);

        $this->user = User::factory()->create();
    }

    // -------------------------------------------------------------------------
    // index
    // -------------------------------------------------------------------------

    public function test_index_returns_200_for_authenticated_user(): void
    {
        $notice = Notice::factory()->create();

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects', $notice));

        $response->assertStatus(200);
    }

    public function test_index_redirects_unauthenticated_user(): void
    {
        $notice = Notice::factory()->create();

        $response = $this->get(route('notices.projects', $notice));

        $response->assertRedirect(route('login'));
    }

    public function test_index_returns_projects_for_the_given_notice(): void
    {
        $notice = Notice::factory()->create();
        Project::factory()->count(3)->create(['notice_id' => $notice->id]);
        Project::factory()->create(); // outro edital, não deve aparecer

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects', $notice));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->has('projects', 3)
        );
    }

    public function test_index_accepts_search_and_phase_filters(): void
    {
        $notice = Notice::factory()->create();

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects', $notice).'?search=foo&phase=opening');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->where('filters.search', 'foo')
            ->where('filters.phase', 'opening')
        );
    }

    public function test_index_returns_monitoring_reports_count_for_the_given_notice(): void
    {
        $notice = Notice::factory()->create();
        $projectsWithMonitoring = Project::factory()->count(2)->create(['notice_id' => $notice->id]);
        Project::factory()->create(['notice_id' => $notice->id]); // sem monitoring, não deve contar

        foreach ($projectsWithMonitoring as $project) {
            Monitoring::factory()->create(['project_id' => $project->id]);
        }

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects', $notice));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->where('monitoringReportsCount', 2)
        );
    }

    public function test_index_monitoring_reports_count_ignores_other_notices(): void
    {
        $notice = Notice::factory()->create();
        $otherNotice = Notice::factory()->create();

        $project = Project::factory()->create(['notice_id' => $notice->id]);
        Monitoring::factory()->create(['project_id' => $project->id]);

        $otherProject = Project::factory()->create(['notice_id' => $otherNotice->id]);
        Monitoring::factory()->create(['project_id' => $otherProject->id]);

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects', $notice));

        $response->assertInertia(fn ($page) => $page
            ->where('monitoringReportsCount', 1)
        );
    }

    public function test_index_monitoring_reports_count_is_not_affected_by_phase_filter(): void
    {
        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);
        Monitoring::factory()->create(['project_id' => $project->id]);

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects', $notice).'?phase=opening');

        $response->assertInertia(fn ($page) => $page
            ->where('monitoringReportsCount', 1)
        );
    }

    public function test_index_indicates_whether_the_notice_has_budget_allocations(): void
    {
        $notice = Notice::factory()->create();

        $this->actingAs($this->user)
            ->get(route('notices.projects', $notice))
            ->assertInertia(fn ($page) => $page
                ->where('hasBudgetAllocations', false)
            );

        BudgetAllocation::factory()->create([
            'notice_id' => $notice->id,
        ]);

        $this->actingAs($this->user)
            ->get(route('notices.projects', $notice))
            ->assertInertia(fn ($page) => $page
                ->where('hasBudgetAllocations', true)
            );
    }

    // -------------------------------------------------------------------------
    // projectDetail
    // -------------------------------------------------------------------------

    public function test_project_detail_returns_200_for_authenticated_user(): void
    {
        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]));

        $response->assertStatus(200);
    }

    public function test_project_detail_renders_correct_inertia_component(): void
    {
        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]));

        $response->assertInertia(fn ($page) => $page
            ->has('project')
            ->has('supervisorsAvailable')
            ->has('currentStage')
        );
    }

    public function test_budget_stage_uses_alternative_label_in_filter_and_tab(): void
    {
        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);

        $this->assertSame('Orçamento', ProjectStageSlug::ORCAMENTO->label());

        $this->actingAs($this->user)
            ->get(route('notices.projects', $notice))
            ->assertInertia(fn ($page) => $page
                ->where('phases', fn ($phases) => $phases->pluck('title', 'value')->all() === [
                    'abertura' => 'Abertura',
                    'analise_juridica' => 'Análise Jurídica',
                    'formalizacao' => 'Formalização',
                    'orcamento' => 'Parcela',
                    'pagamento' => 'Pagamento',
                    'monitoramento' => 'Monitoramento',
                ])
            );

        $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]))
            ->assertInertia(fn ($page) => $page
                ->where('stageAlternativeLabels.orcamento', 'Parcela')
            );
    }

    public function test_project_phase_uses_alternative_label_in_budget_stage(): void
    {
        $project = Project::factory()->create();
        $project->stages()->where('slug', ProjectStageSlug::ABERTURA)->update(['status' => ProjectStageStatus::APROVADO]);
        $project->stages()->where('slug', ProjectStageSlug::ORCAMENTO)->update(['status' => ProjectStageStatus::EM_ANDAMENTO]);

        $this->assertSame('Parcela', $project->fresh()->phase);
    }

    public function test_project_detail_shares_required_opening_documents_from_backend(): void
    {
        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);

        $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]))
            ->assertInertia(fn ($page) => $page
                ->where('requiredOpeningDocuments', [
                    ['type' => 'ci', 'label' => 'Comunicação Interna'],
                    ['type' => 'tc', 'label' => 'Termo de Execução Cultural'],
                ])
            );
    }

    public function test_project_detail_includes_budget_allocations_before_a_budget_exists(): void
    {
        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);
        $allocation = BudgetAllocation::factory()->create([
            'notice_id' => $notice->id,
        ]);

        $this->assertNull($project->budgets);

        $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]))
            ->assertInertia(fn ($page) => $page
                ->where('project.notice.budget_allocations.0.id', $allocation->id)
            );
    }

    public function test_project_detail_includes_monitoring_report_request_deadline_days(): void
    {
        $notice = Notice::factory()->create([
            'monitoring_report_request_deadline' => MonitoringReportRequestDeadline::MECENAS,
        ]);
        $project = Project::factory()->create(['notice_id' => $notice->id]);

        $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]))
            ->assertInertia(fn ($page) => $page
                ->where('project.notice.monitoring_report_request_deadline', 'MECENAS')
                ->where('project.notice.monitoring_report_request_deadline_days', 240)
            );
    }

    public function test_project_detail_defaults_to_opening_tab(): void
    {
        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]));

        $response->assertInertia(fn ($page) => $page
            ->where('initialTab', 'opening')
        );
    }

    public function test_project_detail_accepts_custom_tab(): void
    {
        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]).'?tab=monitoring');

        $response->assertInertia(fn ($page) => $page
            ->where('initialTab', 'monitoring')
        );
    }

    public function test_project_detail_can_advance_is_true_when_user_has_current_stage_role(): void
    {
        Role::firstOrCreate(['name' => 'fomentation', 'guard_name' => 'web']);

        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);
        $this->user->assignRole('fomentation');

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]));

        $response->assertInertia(fn ($page) => $page
            ->where('canAdvance', true)
        );
    }

    public function test_project_detail_can_advance_is_false_when_user_lacks_current_stage_role(): void
    {
        $notice = Notice::factory()->create();
        $project = Project::factory()->create(['notice_id' => $notice->id]);

        $response = $this->actingAs($this->user)
            ->get(route('notices.projects.show', [$notice, $project]));

        $response->assertInertia(fn ($page) => $page
            ->where('canAdvance', false)
        );
    }

    // -------------------------------------------------------------------------
    // assignProjectSupervisor
    // -------------------------------------------------------------------------

    public function test_assign_supervisor_requires_selected_projects(): void
    {
        $supervisor = User::factory()->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.assign-supervisors'), [
                'selected_supervisors' => [$supervisor->id],
            ]);

        $response->assertSessionHasErrors('selected_projects');
    }

    public function test_assign_supervisor_requires_selected_supervisors(): void
    {
        $project = Project::factory()->has(Opening::factory())->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.assign-supervisors'), [
                'selected_projects' => [$project->id],
            ]);

        $response->assertSessionHasErrors('selected_supervisors');
    }

    public function test_assign_supervisor_returns_422_for_nonexistent_project(): void
    {
        $supervisor = User::factory()->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.assign-supervisors'), [
                'selected_projects' => [99999],
                'selected_supervisors' => [$supervisor->id],
            ]);

        $response->assertSessionHasErrors('selected_projects.0');
    }

    public function test_assign_supervisor_succeeds_with_valid_data(): void
    {
        $project = Project::factory()->has(Opening::factory())->create();
        $supervisor = User::factory()->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.assign-supervisors'), [
                'selected_projects' => [$project->id],
                'selected_supervisors' => [$supervisor->id],
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');
    }

    public function test_assign_supervisor_returns_error_when_project_has_no_opening(): void
    {
        $project = Project::factory()->create();
        $project->opening->forceDelete();
        $supervisor = User::factory()->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.assign-supervisors'), [
                'selected_projects' => [$project->id],
                'selected_supervisors' => [$supervisor->id],
            ]);

        $response->assertSessionHasErrors('message');
    }

    // -------------------------------------------------------------------------
    // createDocument
    // -------------------------------------------------------------------------

    public function test_create_document_requires_type(): void
    {
        $project = Project::factory()->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.create-document'), [
                'selected_projects' => [$project->id],
                'content' => 'Conteúdo',
            ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_create_document_rejects_invalid_type(): void
    {
        $project = Project::factory()->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.create-document'), [
                'type' => 'invalido',
                'selected_projects' => [$project->id],
                'content' => 'Conteúdo',
            ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_create_document_requires_selected_projects(): void
    {
        $response = $this->actingAs($this->user)
            ->post(route('projects.create-document'), [
                'type' => 'ci',
                'content' => 'Conteúdo',
            ]);

        $response->assertSessionHasErrors('selected_projects');
    }

    public function test_create_document_requires_content(): void
    {
        $project = Project::factory()->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.create-document'), [
                'type' => 'ci',
                'selected_projects' => [$project->id],
            ]);

        $response->assertSessionHasErrors('content');
    }

    public function test_create_document_succeeds_with_valid_data(): void
    {
        $project = Project::factory()->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.create-document'), [
                'type' => 'ci',
                'selected_projects' => [$project->id],
                'content' => 'Conteúdo da CI.',
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('documents', [
            'project_id' => $project->id,
            'type' => 'ci',
            'phase' => 'opening',
        ]);
    }

    public function test_create_document_does_not_create_record_for_nonexistent_project(): void
    {
        $response = $this->actingAs($this->user)
            ->post(route('projects.create-document'), [
                'type' => 'ci',
                'selected_projects' => [99999],
                'content' => 'Conteúdo válido',
            ]);

        $response->assertSessionHasErrors('selected_projects.0');
        $this->assertDatabaseCount('documents', 0);
    }

    #[DataProvider('allowedImageExtensions')]
    public function test_create_document_accepts_allowed_image_formats(string $extension): void
    {
        Storage::fake('public');
        $project = Project::factory()->create();

        $response = $this->actingAs($this->user)
            ->post(route('projects.create-document'), [
                'type' => 'ci',
                'selected_projects' => [$project->id],
                'content' => 'Conteúdo da CI.',
                'header_layout' => 'full',
                'header_images' => [
                    ['file' => UploadedFile::fake()->image("logo.{$extension}")],
                ],
            ]);

        $response->assertSessionHasNoErrors();
        $this->assertCount(1, Storage::disk('public')->files('documents'));
        $this->assertDatabaseCount('document_images', 1);
    }

    public static function allowedImageExtensions(): array
    {
        return [
            'jpg' => ['jpg'],
            'jpeg' => ['jpeg'],
            'png' => ['png'],
            'webp' => ['webp'],
        ];
    }

    #[DataProvider('disallowedImageFiles')]
    public function test_create_document_rejects_disallowed_image_formats(callable $makeFile): void
    {
        Storage::fake('public');
        $project = Project::factory()->create();

        $response = $this->actingAs($this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('projects.create-document'), [
                'type' => 'ci',
                'selected_projects' => [$project->id],
                'content' => 'Conteúdo da CI.',
                'footer_layout' => 'full',
                'footer_images' => [
                    ['file' => $makeFile()],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'footer_images.0.file' => 'Apenas imagens nos formatos .jpg, .jpeg, .png e .webp são permitidas.',
            ]);
        $this->assertEmpty(Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('documents', 0);
    }

    public static function disallowedImageFiles(): array
    {
        return [
            'gif' => [fn () => UploadedFile::fake()->image('logo.gif')],
            'bmp' => [fn () => UploadedFile::fake()->image('logo.bmp')],
            'svg' => [fn () => UploadedFile::fake()->createWithContent(
                'logo.svg',
                '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>',
            )],
            'pdf' => [fn () => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')],
            'png extension with gif content' => [function () {
                $path = tempnam(sys_get_temp_dir(), 'img');
                file_put_contents($path, base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));

                return new UploadedFile($path, 'logo.png', null, null, true);
            }],
        ];
    }
}
