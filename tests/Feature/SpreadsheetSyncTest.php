<?php

namespace Tests\Feature;

use App\Enums\AgentStatus;
use App\Enums\DisabilityType;
use App\Enums\ProfileSnapshotSource;
use App\Imports\ProjectImport;
use App\Jobs\ImportGoogleSheetsJob;
use App\Jobs\LoadSpreadsheetProjectFilesJob;
use App\Jobs\SyncProjectPhasesProjectJob;
use App\Models\Notice;
use App\Models\Opening;
use App\Models\Project;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\GoogleSheetsService;
use App\Services\SpreadsheetImportService;
use App\Support\Notify;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SpreadsheetSyncTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_super_admin_queues_import_with_separate_responsible_user(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        $admin = $this->admin();
        $responsible = User::factory()->create();
        $notice = Notice::factory()->create();

        $this->actingAs($admin)->from('/editais')->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/sheet-123/edit#gid=42',
            'user_id' => $responsible->id,
            'fallback_notice_id' => $notice->id,
            'triggered_by_user_id' => $responsible->id,
            'with_files' => false,
        ])->assertRedirect('/editais')->assertSessionHas('success');

        Queue::assertPushedOn('default', ImportGoogleSheetsJob::class, fn ($job) => $job->spreadsheetId === 'sheet-123'
            && $job->userId === $responsible->id
            && $job->fallbackNoticeId === $notice->id
            && $job->triggeredByUserId === $admin->id);
        Queue::assertPushed(ImportGoogleSheetsJob::class, 1);
        Http::assertNothingSent();
    }

    public function test_guests_cannot_import_or_list_users(): void
    {
        Queue::fake();
        $this->post(route('spreadsheets.sync'))->assertRedirect(route('login'));
        $this->get(route('spreadsheets.users'))->assertRedirect(route('login'));
        Queue::assertNothingPushed();
    }

    #[DataProvider('emptyFallbackValues')]
    public function test_import_can_be_queued_without_a_fallback_edital(array $fallback): void
    {
        Queue::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'sheet-id',
            'user_id' => $admin->id,
            ...$fallback,
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');

        Queue::assertPushed(ImportGoogleSheetsJob::class, fn ($job) => $job->fallbackNoticeId === null);
    }

    public static function emptyFallbackValues(): array
    {
        return [[[]], [['fallback_notice_id' => null]], [['fallback_notice_id' => '']]];
    }

    public function test_queued_import_resolves_edital_from_sheet_and_imports_all_tabs_without_fallback(): void
    {
        Queue::fake();
        Notification::fake();
        Http::preventStrayRequests();
        $admin = $this->admin();
        $notice = Notice::factory()->create(['external_id' => '987654']);
        $opening = [
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/123456',
            'CPF / CNPJ DO PROPONENTE' => '52998224725',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Agente de teste',
            'Nº DA INSCRIÇÃO NO MAPA DA CULTURA' => $notice->external_id,
            'N° DO PROCESSO (NUP)' => '12345678901234567',
        ];

        Http::fake(['docs.google.com/*' => function ($request) use ($opening) {
            $row = $request['sheet'] === 'Abertura'
                ? $opening
                : ['CÓDIGO INSCRIÇÃO MAPAS' => 'on-123456'];

            return Http::response(['table' => [
                'cols' => array_map(fn ($label) => ['label' => $label], array_keys($row)),
                'rows' => [['c' => array_map(fn ($value) => ['v' => $value], array_values($row))]],
            ]]);
        }]);

        $this->actingAs($admin)->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/sheet-id/edit',
            'user_id' => $admin->id,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $job = Queue::pushed(ImportGoogleSheetsJob::class)->first();
        $job->handle(app(GoogleSheetsService::class), app(Notify::class));

        $this->assertDatabaseHas('projects', ['registration_id' => '123456', 'notice_id' => $notice->id]);
        Http::assertSentCount(4);
        Queue::assertPushed(LoadSpreadsheetProjectFilesJob::class);
        $projectId = Project::where('registration_id', '123456')->value('id');
        Queue::assertPushedOn('details', SyncProjectPhasesProjectJob::class, fn ($job) => $job->projectId === $projectId);
        Queue::assertPushed(SyncProjectPhasesProjectJob::class, 1);
        Notification::assertSentTo($admin, AppNotification::class, fn ($notification) => $notification->type === 'success'
            && $notification->meta['counts'] === ['Abertura' => 1, 'Formalização' => 1, 'Orçamento' => 1, 'Pagamento' => 1]);
    }

    #[DataProvider('withFilesFlags')]
    public function test_row_schedules_phase_sync_and_files_load_only_when_requested(bool $withFiles, bool $expectsFilesJob): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $notice = Notice::factory()->create();

        $project = app(SpreadsheetImportService::class)->processRow([
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/123456',
            'CPF / CNPJ DO PROPONENTE' => '52998224725',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Agente de teste',
            'N° DO PROCESSO (NUP)' => '12345678901234567',
        ], $withFiles, $user->id, $notice->id);

        $this->assertNotNull($project);
        Queue::assertPushedOn('details', SyncProjectPhasesProjectJob::class, fn ($job) => $job->projectId === $project->id);
        Queue::assertPushed(SyncProjectPhasesProjectJob::class, 1);

        if ($expectsFilesJob) {
            Queue::assertPushed(LoadSpreadsheetProjectFilesJob::class, 1);
        } else {
            Queue::assertNotPushed(LoadSpreadsheetProjectFilesJob::class);
        }
    }

    #[DataProvider('agentStatusValues')]
    public function test_row_maps_agent_status_from_sheet(string $sheetValue, AgentStatus $expected): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $notice = Notice::factory()->create();

        $project = app(SpreadsheetImportService::class)->processRow([
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/123456',
            'CPF / CNPJ DO PROPONENTE' => '52998224725',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Agente de teste',
            'N° DO PROCESSO (NUP)' => '12345678901234567',
            'STATUS' => $sheetValue,
        ], false, $user->id, $notice->id);

        $this->assertSame($expected, Opening::where('project_id', $project->id)->first()->agent_status);
    }

    public static function agentStatusValues(): array
    {
        return [
            'suplente' => ['Suplente', AgentStatus::SUPLENTE],
            'suplente maiúsculo' => ['SUPLENTE', AgentStatus::SUPLENTE],
            'suplente minúsculo com espaços' => ['  suplente ', AgentStatus::SUPLENTE],
            'ativo (suplente)' => ['Ativo (suplente)', AgentStatus::SUPLENTE],
            'ativo (suplente) minúsculo' => ['ativo (suplente)', AgentStatus::SUPLENTE],
            'ativo (suplente) maiúsculo' => ['ATIVO (SUPLENTE)', AgentStatus::SUPLENTE],
            'habilitado - suplente' => ['Habilitado - Suplente', AgentStatus::SUPLENTE],
            'habilitado' => ['Habilitado', AgentStatus::ATIVO],
            'em análise' => ['Em análise', AgentStatus::EM_ANALISE],
            'desistente' => ['DESISTENTE', AgentStatus::DESISTENTE],
            'desclassificado' => ['desclassificado ', AgentStatus::DESCLASSIFICADO],
            'vazio' => ['', AgentStatus::EM_ANALISE],
        ];
    }

    #[DataProvider('disabilityValues')]
    public function test_row_maps_disability_from_sheet(string $sheetValue, DisabilityType $expected): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $notice = Notice::factory()->create();

        $project = app(SpreadsheetImportService::class)->processRow([
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/123456',
            'CPF / CNPJ DO PROPONENTE' => '52998224725',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Agente de teste',
            'N° DO PROCESSO (NUP)' => '12345678901234567',
            'POSSUI DEFICIENCIA (PESSOA FÍSICA)' => $sheetValue,
        ], false, $user->id, $notice->id);

        $this->assertSame(
            $expected->value,
            $project->profileSnapshots()
                ->where('source', ProfileSnapshotSource::PROJECT_REGISTRATION->value)
                ->value('has_disability'),
        );
    }

    public static function disabilityValues(): array
    {
        return [
            'auditiva' => [' auditiva', DisabilityType::AUDITIVA],
            'física' => ['FÍSICA', DisabilityType::FISICA_MOTORA],
            'intelectual' => ['Intelectual', DisabilityType::INTELECTUAL],
            'múltipla' => ['multipla', DisabilityType::MULTIPLA],
            'visual' => ['Visual ', DisabilityType::VISUAL],
            'não' => ['Não', DisabilityType::NAO],
            'em branco' => ['', DisabilityType::NAO],
        ];
    }

    public function test_row_without_disability_column_records_unknown_disability(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $notice = Notice::factory()->create();

        $project = app(SpreadsheetImportService::class)->processRow([
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/123456',
            'CPF / CNPJ DO PROPONENTE' => '52998224725',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Agente de teste',
        ], false, $user->id, $notice->id);

        $snapshot = $project->profileSnapshots()
            ->where('source', ProfileSnapshotSource::PROJECT_REGISTRATION->value)
            ->first();

        $this->assertNotNull($snapshot);
        $this->assertNull($snapshot->has_disability);
    }

    public function test_row_without_nup_column_keeps_existing_opening_nup(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $notice = Notice::factory()->create();
        $row = [
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/123456',
            'CPF / CNPJ DO PROPONENTE' => '52998224725',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Agente de teste',
        ];

        $project = app(SpreadsheetImportService::class)->processRow(
            [...$row, 'N° DO PROCESSO (NUP)' => '12345678901234567'],
            false,
            $user->id,
            $notice->id,
        );
        app(SpreadsheetImportService::class)->processRow([...$row, 'STATUS' => 'Suplente'], false, $user->id, $notice->id);

        $opening = Opening::where('project_id', $project->id)->first();
        $this->assertSame('12345678901234567', $opening->opening_nup);
        $this->assertSame(AgentStatus::SUPLENTE, $opening->agent_status);
    }

    public function test_formalization_sync_includes_disqualified_and_withdrawn_rows(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $disqualified = Project::factory()->create(['number' => 'on-1']);
        $withdrawn = Project::factory()->create(['number' => 'on-2']);
        $active = Project::factory()->create(['number' => 'on-3']);
        $rows = [
            ['CÓDIGO INSCRIÇÃO MAPAS' => 'on-1', 'STATUS' => 'desclassificado'],
            ['CÓDIGO INSCRIÇÃO MAPAS' => 'on-2', 'STATUS' => ' DESISTENTE '],
            ['CÓDIGO INSCRIÇÃO MAPAS' => 'on-3', 'STATUS' => 'Ativo'],
        ];

        Http::fake(['docs.google.com/*' => Http::response(['table' => [
            'cols' => [['label' => 'CÓDIGO INSCRIÇÃO MAPAS'], ['label' => 'Status']],
            'rows' => array_map(fn ($row) => ['c' => array_map(fn ($value) => ['v' => $value], array_values($row))], $rows),
        ]])]);

        $count = app(GoogleSheetsService::class)->syncFormalization('sheet-id', 'Formalização', $user->id);

        $this->assertSame(3, $count);
        $this->assertDatabaseHas('formalizations', ['project_id' => $active->id]);
        $this->assertDatabaseHas('formalizations', ['project_id' => $disqualified->id]);
        $this->assertDatabaseHas('formalizations', ['project_id' => $withdrawn->id]);
    }

    public static function withFilesFlags(): array
    {
        return [
            'sem arquivos' => [false, false],
            'com arquivos' => [true, true],
        ];
    }

    #[DataProvider('disallowedRoles')]
    public function test_other_roles_cannot_import_or_list_users(?string $role): void
    {
        Queue::fake();
        $user = User::factory()->create();
        if ($role) {
            Role::findOrCreate($role, 'web');
            $user->assignRole($role);
        }

        $this->actingAs($user)->post(route('spreadsheets.sync'))->assertForbidden();
        $this->get(route('spreadsheets.users'))->assertForbidden();
        Queue::assertNothingPushed();
    }

    public static function disallowedRoles(): array
    {
        return [[null], ['fomentation'], ['coord_fomentation'], ['financial']];
    }

    public function test_required_and_invalid_inputs_do_not_queue_an_import(): void
    {
        Queue::fake();
        $this->actingAs($this->admin())->post(route('spreadsheets.sync'), [])
            ->assertSessionHasErrors(['spreadsheet_url', 'user_id'])
            ->assertSessionDoesntHaveErrors('fallback_notice_id');

        $this->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'https://example.com/spreadsheets/d/sheet-id/edit',
            'user_id' => 999999,
            'fallback_notice_id' => 999999,
        ])->assertSessionHasErrors(['spreadsheet_url', 'user_id', 'fallback_notice_id']);

        $this->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => ['sheet-id'],
            'user_id' => 'not-a-user',
            'fallback_notice_id' => 1.5,
        ])->assertSessionHasErrors(['spreadsheet_url', 'user_id', 'fallback_notice_id']);

        Queue::assertNothingPushed();
    }

    public function test_user_list_contains_only_picker_fields(): void
    {
        $admin = $this->admin();
        $response = $this->actingAs($admin)->getJson(route('spreadsheets.users'))->assertOk();
        $response->assertJsonFragment(['id' => $admin->id, 'name' => $admin->name, 'avatar' => null]);
        $this->assertSame(['id', 'name', 'avatar'], array_keys($response->json('0')));
    }

    public function test_deleted_edital_cannot_be_used_as_fallback(): void
    {
        Queue::fake();
        $admin = $this->admin();
        $notice = Notice::factory()->create();
        $notice->delete();

        $this->actingAs($admin)->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'sheet-id',
            'user_id' => $admin->id,
            'fallback_notice_id' => $notice->id,
        ])->assertSessionHasErrors('fallback_notice_id');

        Queue::assertNothingPushed();
    }

    public function test_google_sheets_import_normalizes_column_headers(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $notice = Notice::factory()->create(['external_id' => '987654']);
        $row = [
            ' link ficha de inscrição ' => 'https://mapacultural.secult.ce.gov.br/inscricao/123456',
            'CPF / CNPJ do proponente' => '52998224725',
            'Nome completo / razão social do proponente' => 'Agente de teste',
            'Nº da inscrição no mapa da cultura' => $notice->external_id,
            'N° do processo (NUP)' => '12345678901234567',
            "Status\u{00A0}" => 'suplente',
            'STATUS ' => 'Ativo',
            'Possui deficiencia  (pessoa física)' => 'FISICA',
        ];

        Http::fake(['docs.google.com/*' => Http::response(['table' => [
            'cols' => array_map(fn ($label) => ['label' => $label], array_keys($row)),
            'rows' => [['c' => array_map(fn ($value) => ['v' => $value], array_values($row))]],
        ]])]);

        $count = app(GoogleSheetsService::class)->importSheet('sheet-id', 'Abertura', false, $user->id);

        $this->assertSame(1, $count);
        $project = Project::where('registration_id', '123456')->firstOrFail();
        $this->assertSame($notice->id, $project->notice_id);
        $this->assertSame(AgentStatus::SUPLENTE, Opening::where('project_id', $project->id)->first()->agent_status);
    }

    public function test_excel_import_reads_rows_by_normalized_header(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $notice = Notice::factory()->create(['external_id' => '987654']);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Link ficha de inscrição', 'CPF / CNPJ DO PROPONENTE', 'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE', 'Nº DA INSCRIÇÃO NO MAPA DA CULTURA', 'N° DO PROCESSO (NUP)', 'Status ', '', 'STATUS'],
            ['https://mapacultural.secult.ce.gov.br/inscricao/123456', '52998224725', 'Agente de teste', $notice->external_id, '12345678901234567', 'SUPLENTE', 'sem cabeçalho', 'Ativo'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'import').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        try {
            Excel::import(new ProjectImport(app(SpreadsheetImportService::class), $user->id), $path);
        } finally {
            @unlink($path);
        }

        $project = Project::where('registration_id', '123456')->firstOrFail();
        $this->assertSame(AgentStatus::SUPLENTE, Opening::where('project_id', $project->id)->first()->agent_status);
    }
}
