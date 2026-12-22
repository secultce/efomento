<?php

namespace Tests\Feature;

use App\Enums\AgentStatus;
use App\Enums\DisabilityType;
use App\Enums\ProfileSnapshotSource;
use App\Imports\ProjectImport;
use App\Jobs\ImportGoogleSheetsJob;
use App\Jobs\LoadSpreadsheetProjectFilesJob;
use App\Jobs\SyncProjectPhasesProjectJob;
use App\Models\Agent;
use App\Models\Collective;
use App\Models\Notice;
use App\Models\Opening;
use App\Models\Project;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\GoogleSheetsService;
use App\Services\ProfileSnapshotService;
use App\Services\SpreadsheetImportService;
use App\Support\Notify;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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

    private const PUBLIC_SHEET = 'google.visualization.Query.setResponse({"status":"ok","table":{"cols":[],"rows":[]}});';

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
        Http::fake(['docs.google.com/*' => Http::response(self::PUBLIC_SHEET)]);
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
        Http::assertSentCount(1);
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
        Http::fake(['docs.google.com/*' => Http::response(self::PUBLIC_SHEET)]);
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
            $row = ($request->data()['sheet'] ?? null) === 'Abertura'
                ? $opening
                : ['CÓDIGO INSCRIÇÃO MAPAS' => 'on-123456'];

            return Http::response('google.visualization.Query.setResponse('.json_encode(['status' => 'ok', 'table' => [
                'cols' => array_map(fn ($label) => ['label' => $label], array_keys($row)),
                'rows' => [['c' => array_map(fn ($value) => ['v' => $value], array_values($row))]],
            ]]).');');
        }]);

        $this->actingAs($admin)->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/sheet-id/edit',
            'user_id' => $admin->id,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $job = Queue::pushed(ImportGoogleSheetsJob::class)->first();
        $job->handle(app(GoogleSheetsService::class), app(Notify::class));

        $this->assertDatabaseHas('projects', ['registration_id' => '123456', 'notice_id' => $notice->id]);
        Http::assertSentCount(5);
        Http::assertSent(fn ($request) => ! isset($request['sheet']) && $request['tq'] === 'limit 1');
        Http::assertNotSent(fn ($request) => isset($request['sheet'], $request['tq']));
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

    private function importSupervisorRow(array $supervisorColumns, string $registrationId = '123456'): Project
    {
        Queue::fake();
        $notice = Notice::factory()->create();

        return app(SpreadsheetImportService::class)->processRow([
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/'.$registrationId,
            'CPF / CNPJ DO PROPONENTE' => '52998224725',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Agente de teste',
            'FISCAL' => 'Fiscal da Planilha',
            ...$supervisorColumns,
        ], false, User::factory()->create()->id, $notice->id);
    }

    private function supervisorIdOf(Project $project): ?int
    {
        return Opening::where('project_id', $project->id)->value('supervisor_id');
    }

    public function test_supervisor_is_resolved_by_cpf_without_creating_user(): void
    {
        $fiscal = User::factory()->create(['cpf' => '11144477735', 'registration_number' => 'M-1']);
        $users = User::count();

        $project = $this->importSupervisorRow(['CPF FISCAL' => '111.444.777-35', 'MATRICULA DO FISCAL' => 'M-1']);

        $this->assertSame($fiscal->id, $this->supervisorIdOf($project));
        $this->assertSame($users + 1, User::count());
    }

    #[DataProvider('supervisorRegistrations')]
    public function test_masked_cpf_from_user_registration_matches_spreadsheet(?string $registration): void
    {
        Role::findOrCreate(\App\Enums\Role::MONITORING->value, 'web');
        $this->actingAs($this->admin())->post(route('users.store'), [
            'name' => 'Fiscal cadastrado',
            'email' => 'fiscal@example.test',
            'password' => 'Example!Test734',
            'password_confirmation' => 'Example!Test734',
            'role' => \App\Enums\Role::MONITORING->value,
            'cpf' => '111.444.777-35',
            'registration_number' => 'M-1',
        ])->assertSessionHasNoErrors();
        $fiscal = User::where('email', 'fiscal@example.test')->sole();

        $project = $this->importSupervisorRow(['CPF FISCAL' => '11144477735', 'MATRICULA DO FISCAL' => $registration]);

        $this->assertSame($fiscal->id, $this->supervisorIdOf($project));
        $this->assertSame(1, User::whereIn('cpf', ['111.444.777-35', '11144477735'])->count());
    }

    public static function supervisorRegistrations(): array
    {
        return [['M-1'], [null]];
    }

    #[DataProvider('partiallyFormattedCpfs')]
    public function test_partial_cpf_in_database_prevents_copying_it_to_another_registration(string $cpf): void
    {
        $owner = User::factory()->create(['cpf' => $cpf, 'registration_number' => 'M-1']);
        $other = User::factory()->create(['cpf' => null, 'registration_number' => 'M-2']);

        $project = $this->importSupervisorRow(['CPF FISCAL' => '11144477735', 'MATRICULA DO FISCAL' => 'M-2']);

        $this->assertNull($other->fresh()->cpf);
        $this->assertSame($owner->id, $this->supervisorIdOf($project));
        $this->assertSame($cpf, $owner->fresh()->cpf);
    }

    public function test_exact_cpf_match_wins_over_an_older_formatted_record(): void
    {
        User::factory()->create(['cpf' => '111.44477735']);
        $owner = User::factory()->create(['cpf' => '11144477735']);

        $project = $this->importSupervisorRow(['CPF FISCAL' => '11144477735']);

        $this->assertSame($owner->id, $this->supervisorIdOf($project));
    }

    public function test_supervisor_registered_without_cpf_is_reused_and_receives_cpf(): void
    {
        $fiscal = User::factory()->create(['cpf' => null, 'registration_number' => 'M-1']);
        $users = User::count();

        $project = $this->importSupervisorRow(['CPF FISCAL' => '111.444.777-35', 'MATRICULA DO FISCAL' => 'M-1']);

        $this->assertSame($fiscal->id, $this->supervisorIdOf($project));
        $this->assertSame('11144477735', $fiscal->fresh()->cpf);
        $this->assertSame($users + 1, User::count());
    }

    public function test_registration_owned_by_another_cpf_keeps_user_and_skips_link(): void
    {
        Queue::fake();
        Log::spy();
        $notice = Notice::factory()->create();
        $operator = User::factory()->create();
        $fiscal = User::factory()->create(['cpf' => '52998224725', 'registration_number' => 'M-1']);
        $nextFiscal = User::factory()->create(['cpf' => null, 'registration_number' => 'M-2']);
        $users = User::count();
        $row = [
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/123456',
            'CPF / CNPJ DO PROPONENTE' => '52998224725',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Agente de teste',
            'FISCAL' => 'Fiscal da Planilha',
            'CPF FISCAL' => '111.444.777-35',
            'MATRICULA DO FISCAL' => 'M-1',
        ];
        $next = [
            ...$row,
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/654321',
            'MATRICULA DO FISCAL' => 'M-2',
        ];
        Http::fake(['docs.google.com/*' => Http::response(['table' => [
            'cols' => array_map(fn ($label) => ['label' => $label], array_keys($row)),
            'rows' => array_map(fn ($data) => ['c' => array_map(fn ($value) => ['v' => $value], array_values($data))], [$row, $next]),
        ]])]);

        $count = app(GoogleSheetsService::class)->importSheet('sheet-id', 'Abertura', false, $operator->id, $notice->id);

        $this->assertSame(2, $count);
        $this->assertNull($this->supervisorIdOf(Project::where('registration_id', '123456')->sole()));
        $this->assertSame($nextFiscal->id, $this->supervisorIdOf(Project::where('registration_id', '654321')->sole()));
        $this->assertSame('11144477735', $nextFiscal->fresh()->cpf);
        $this->assertSame('52998224725', $fiscal->fresh()->cpf);
        $this->assertSame($users, User::count());
        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context) => $message === 'spreadsheet.import.supervisor_registration_conflict'
                && $context === ['registration_id' => '123456'])
            ->once();
    }

    public function test_numeric_filler_in_supervisor_cpf_is_ignored(): void
    {
        $fiscal = User::factory()->create(['name' => 'Fiscal da Planilha', 'cpf' => null, 'registration_number' => 'M-1']);

        $project = $this->importSupervisorRow(['CPF FISCAL' => 0, 'MATRICULA DO FISCAL' => 'M-1']);

        $this->assertSame($fiscal->id, $this->supervisorIdOf($project));
        $this->assertNull($fiscal->fresh()->cpf);
        $this->assertFalse(User::where('cpf', '00000000000')->exists());
    }

    public function test_supervisor_cnpj_is_ignored_before_lookup_and_cpf_assignment(): void
    {
        User::factory()->create(['cpf' => '01234567000189']);
        $fiscal = User::factory()->create(['cpf' => null, 'registration_number' => 'M-1']);

        foreach ([1234567000189.0, '12.345.678/0001-90'] as $document) {
            $project = $this->importSupervisorRow(['CPF FISCAL' => $document, 'MATRICULA DO FISCAL' => 'M-1']);

            $this->assertSame($fiscal->id, $this->supervisorIdOf($project));
            $this->assertNull($fiscal->fresh()->cpf);
        }
    }

    public function test_registration_conflict_preserves_already_linked_supervisor(): void
    {
        $current = User::factory()->create(['cpf' => '11144477735', 'registration_number' => 'M-0']);
        $project = $this->importSupervisorRow(['CPF FISCAL' => '11144477735', 'MATRICULA DO FISCAL' => 'M-0']);
        $this->assertSame($current->id, $this->supervisorIdOf($project));

        User::factory()->create(['cpf' => '52998224725', 'registration_number' => 'M-1']);
        $this->importSupervisorRow(['CPF FISCAL' => '39053344705', 'MATRICULA DO FISCAL' => 'M-1']);

        $this->assertSame($current->id, $this->supervisorIdOf($project));
    }

    public function test_supervisor_is_created_when_neither_cpf_nor_registration_exist(): void
    {
        Role::findOrCreate(\App\Enums\Role::MONITORING->value, 'web');
        User::factory()->create(['name' => 'Fiscal da Planilha', 'cpf' => null, 'registration_number' => null]);

        $project = $this->importSupervisorRow(['CPF FISCAL' => '111.444.777-35', 'MATRICULA DO FISCAL' => 'M-1']);

        $created = User::where('cpf', '11144477735')->first();
        $this->assertNotNull($created);
        $this->assertSame('M-1', $created->registration_number);
        $this->assertSame($created->id, $this->supervisorIdOf($project));
    }

    public function test_numeric_supervisor_cpf_keeps_leading_zeros(): void
    {
        $fiscal = User::factory()->create(['cpf' => null, 'registration_number' => '90000001']);

        $project = $this->importSupervisorRow(['CPF FISCAL' => 123456797.0, 'MATRICULA DO FISCAL' => 90000001.0]);

        $this->assertSame($fiscal->id, $this->supervisorIdOf($project));
        $this->assertSame('00123456797', $fiscal->fresh()->cpf);
    }

    public function test_numeric_cpf_with_three_leading_zeros_matches_existing_supervisor_without_registration(): void
    {
        $fiscal = User::factory()->create(['cpf' => '00012345601', 'registration_number' => null]);

        $project = $this->importSupervisorRow(['CPF FISCAL' => 12345601.0]);

        $this->assertSame($fiscal->id, $this->supervisorIdOf($project));
    }

    public function test_supervisor_without_cpf_is_resolved_by_registration_number(): void
    {
        $fiscal = User::factory()->create(['cpf' => '52998224725', 'registration_number' => 'M-1']);

        $project = $this->importSupervisorRow(['MATRICULA DO FISCAL' => 'M-1']);

        $this->assertSame($fiscal->id, $this->supervisorIdOf($project));
        $this->assertSame('52998224725', $fiscal->fresh()->cpf);
    }

    #[DataProvider('partiallyFormattedCpfs')]
    public function test_partial_cpf_mask_takes_precedence_over_name_and_registration(string $cpf): void
    {
        User::factory()->create(['name' => 'Fiscal da Planilha', 'cpf' => '52998224725', 'registration_number' => 'M-2']);
        $fiscal = User::factory()->create(['name' => 'Fiscal cadastrado', 'cpf' => '11144477735']);

        foreach ([null, 'M-2'] as $registration) {
            $project = $this->importSupervisorRow(['CPF FISCAL' => $cpf, 'MATRICULA DO FISCAL' => $registration]);
            $this->assertSame($fiscal->id, $this->supervisorIdOf($project));
        }
    }

    public static function partiallyFormattedCpfs(): array
    {
        return [['111444777-35'], ['111.444.77735'], ['111 444 777 35'], ['111.44477735'], ['111444.777-35']];
    }

    public function test_invalid_cpf_without_registration_never_links_by_name_or_replaces_a_supervisor(): void
    {
        User::factory()->create(['name' => 'Fiscal da Planilha', 'cpf' => '52998224725']);
        $current = User::factory()->create(['cpf' => '11144477735']);
        $project = $this->importSupervisorRow(['CPF FISCAL' => $current->cpf]);

        $this->importSupervisorRow(['CPF FISCAL' => '-52998224725']);
        $newProject = $this->importSupervisorRow(['CPF FISCAL' => '5299822472.5'], '654321');

        $this->assertSame($current->id, $this->supervisorIdOf($project));
        $this->assertNull($this->supervisorIdOf($newProject));
    }

    public function test_name_only_never_links_a_matching_user_or_replaces_the_current_supervisor(): void
    {
        User::factory()->create(['name' => 'Fiscal da Planilha', 'cpf' => null, 'registration_number' => null]);
        $current = User::factory()->create(['cpf' => '11144477735']);
        $project = $this->importSupervisorRow(['CPF FISCAL' => $current->cpf]);

        $this->importSupervisorRow([]);
        $newProject = $this->importSupervisorRow([], '654321');

        $this->assertSame($current->id, $this->supervisorIdOf($project));
        $this->assertNull($this->supervisorIdOf($newProject));
    }

    public function test_name_only_does_not_create_a_supervisor_on_repeated_imports(): void
    {
        Role::findOrCreate(\App\Enums\Role::MONITORING->value, 'web');
        $project = $this->importSupervisorRow([]);
        $this->importSupervisorRow([]);

        $this->assertNull($this->supervisorIdOf($project));
        $this->assertDatabaseMissing('users', ['name' => 'Fiscal da Planilha']);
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

    #[DataProvider('inaccessibleSpreadsheets')]
    public function test_inaccessible_spreadsheet_is_rejected_before_queueing(array $responses, string $message): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(array_map(fn (array $response) => Http::response(...$response), $responses));
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'sheet-id',
            'user_id' => $admin->id,
        ])->assertSessionHasErrors(['spreadsheet_url' => $message]);

        Queue::assertNothingPushed();
    }

    public static function inaccessibleSpreadsheets(): array
    {
        $private = 'A planilha não está pública. No Google Sheets, compartilhe-a como "Qualquer pessoa com o link" e tente novamente.';
        $unverified = 'Não foi possível verificar o acesso à planilha. Tente novamente em instantes.';
        $loginPage = ['<html>Fazer login - Contas do Google</html>', 200, ['Content-Type' => 'text/html']];

        return [
            'privada' => [['docs.google.com/*' => ['', 401]], $private],
            'acesso negado' => [['docs.google.com/*' => ['', 403]], $private],
            'redireciona para login' => [[
                'docs.google.com/*' => ['', 302, ['Location' => 'https://accounts.google.com/ServiceLogin']],
                'accounts.google.com/*' => $loginPage,
            ], $private],
            'página html com status 200' => [['docs.google.com/*' => $loginPage], $private],
            'erro do gviz com status 200' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"error","errors":[{"reason":"access_denied"}]});',
            ]], $private],
            'consulta inválida' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"error","errors":[{"reason":"invalid_query"}]});',
            ]], $unverified],
            'html sem login' => [['docs.google.com/*' => ['<html>Maintenance</html>', 200, ['Content-Type' => 'text/html']]], $unverified],
            'colunas inválidas' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"ok","table":{"cols":"bad","rows":[]}});',
            ]], $unverified],
            'linhas inválidas' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"ok","table":{"cols":[],"rows":{}}});',
            ]], $unverified],
            'coluna nula' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"ok","table":{"cols":[null],"rows":[]}});',
            ]], $unverified],
            'rótulo inválido' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"ok","table":{"cols":[{"label":[]}],"rows":[]}});',
            ]], $unverified],
            'linha nula' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"ok","table":{"cols":[],"rows":[null]}});',
            ]], $unverified],
            'células inválidas' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"ok","table":{"cols":[{"id":"A"}],"rows":[{"c":["bad"]}]}});',
            ]], $unverified],
            'tabela incompleta' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"ok","table":{"cols":[]}});',
            ]], $unverified],
            'erro com espaços e tabela' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status": "error", "table":{"cols":[],"rows":[]}});',
            ]], $unverified],
            'resposta truncada' => [['docs.google.com/*' => ['google.visualization.Query.setResponse({']], $unverified],
            'chamada incompleta com JSON válido' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"status":"ok","table":{"cols":[],"rows":[]}}',
            ]], $unverified],
            'sem status' => [['docs.google.com/*' => [
                'google.visualization.Query.setResponse({"table":{"cols":[],"rows":[]}});',
            ]], $unverified],
            'sem tabela' => [['docs.google.com/*' => ['google.visualization.Query.setResponse({"status":"ok"});']], $unverified],
            'inexistente' => [['docs.google.com/*' => ['', 404]], 'Planilha não encontrada. Confira o link ou o ID informado.'],
        ];
    }

    public function test_public_spreadsheet_with_empty_cells_is_accepted(): void
    {
        Queue::fake();
        Http::fake(['docs.google.com/*' => Http::response(
            'google.visualization.Query.setResponse({"status":"ok","table":{"cols":[{"id":"A"},{"label":"B"}],"rows":[{"c":[null,{"v":null}]}]}});'
        )]);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'sheet-id',
            'user_id' => $admin->id,
        ])->assertSessionHasNoErrors();

        Queue::assertPushed(ImportGoogleSheetsJob::class, 1);
    }

    public function test_public_spreadsheet_behind_redirect_is_accepted(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake([
            'docs.google.com/spreadsheets/d/sheet-id/*' => Http::response('', 307, ['Location' => 'https://docs.google.com/u/0/spreadsheets/d/sheet-id/gviz/tq']),
            'docs.google.com/u/0/*' => Http::response(self::PUBLIC_SHEET),
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'sheet-id',
            'user_id' => $admin->id,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        Queue::assertPushed(ImportGoogleSheetsJob::class, 1);
    }

    public function test_redirect_loop_during_access_check_stops_and_does_not_queue(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['docs.google.com/*' => Http::response('', 302, ['Location' => 'https://docs.google.com/loop'])]);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'sheet-id',
            'user_id' => $admin->id,
        ])->assertSessionHasErrors(['message' => 'Não foi possível se comunicar com Google Sheets. Tente novamente em instantes.']);

        Queue::assertNothingPushed();
        $this->assertLessThanOrEqual(5, Http::recorded()->count());
    }

    public function test_google_unavailable_during_access_check_does_not_queue_an_import(): void
    {
        Queue::fake();
        Http::fake(['docs.google.com/*' => Http::failedConnection()]);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('spreadsheets.sync'), [
            'spreadsheet_url' => 'sheet-id',
            'user_id' => $admin->id,
        ])->assertSessionHasErrors(['message' => 'Não foi possível se comunicar com Google Sheets. Tente novamente em instantes.']);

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
        Http::fake(['docs.google.com/*' => Http::response(self::PUBLIC_SHEET)]);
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

    private function cnpjRow(string $registrationId, array $overrides = []): array
    {
        return [
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/'.$registrationId,
            'CPF / CNPJ DO PROPONENTE' => '11.222.333/0001-81',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Instituto Exemplo Ltda',
            'E-MAIL PRINCIPAL DO PROPONENTE' => 'contato@instituto.test',
            'GÊNERO DA PESSOA FÍSICA' => 'Feminino',
            ...$overrides,
        ];
    }

    public function test_cnpj_row_creates_collective_linked_to_project_agent(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $project = Project::factory()->create(['registration_id' => '555001']);
        $agentsBefore = Agent::count();

        $result = app(SpreadsheetImportService::class)->processRow($this->cnpjRow('555001'), false, $user->id);

        $this->assertNotNull($result);
        $this->assertTrue($result->is($project));
        $this->assertSame(1, Collective::count());
        $collective = Collective::first();
        $this->assertSame('Instituto Exemplo Ltda', $collective->name);
        $this->assertSame($collective->id, $project->fresh()->collective_id);
        $this->assertSame([$project->agent_id], $collective->agents()->pluck('agents.id')->all());
        $this->assertSame($agentsBefore, Agent::count());
        $this->assertDatabaseMissing('profile_snapshots', ['object_type' => 'agent', 'cpf_cnpj' => '11222333000181']);

        $snapshot = $collective->profileSnapshots()->where('source', ProfileSnapshotSource::AGENT_UPDATE->value)->latest('id')->first();
        $this->assertSame('11222333000181', $snapshot->cpf_cnpj);
        $this->assertSame('contato@instituto.test', $snapshot->email);
        $this->assertNull($snapshot->gender);
        Queue::assertPushed(SyncProjectPhasesProjectJob::class, 1);
    }

    public function test_cnpj_row_is_idempotent(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        Project::factory()->create(['registration_id' => '555002']);
        $service = app(SpreadsheetImportService::class);

        $service->processRow($this->cnpjRow('555002'), false, $user->id);
        $service->processRow($this->cnpjRow('555002'), false, $user->id);

        $this->assertSame(1, Collective::count());
        $this->assertSame(1, DB::table('agent_collective')->count());
    }

    public function test_cnpj_row_without_existing_project_is_skipped(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        Notice::factory()->create();
        $agentsBefore = Agent::count();

        $result = app(SpreadsheetImportService::class)->processRow($this->cnpjRow('555003'), false, $user->id);

        $this->assertNull($result);
        $this->assertSame(0, Collective::count());
        $this->assertSame($agentsBefore, Agent::count());
        $this->assertSame(0, Project::count());
        Queue::assertNothingPushed();
    }

    public function test_cnpj_row_reuses_collective_already_linked_to_project_and_updates_name(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $collective = Collective::factory()->create(['name' => 'Nome do Mapas']);
        $project = Project::factory()->create(['registration_id' => '555004', 'collective_id' => $collective->id]);

        app(SpreadsheetImportService::class)->processRow($this->cnpjRow('555004'), false, $user->id);

        $this->assertSame(1, Collective::count());
        $this->assertSame('Instituto Exemplo Ltda', $collective->fresh()->name);
        $this->assertSame($collective->id, $project->fresh()->collective_id);
        $this->assertTrue($collective->agents()->whereKey($project->agent_id)->exists());
        $this->assertSame('11222333000181', $collective->profileSnapshots()->latest('id')->first()->cpf_cnpj);
    }

    public function test_cnpj_row_does_not_attach_cnpj_agent_to_collective(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $cnpjAgent = Agent::factory()->create();
        app(ProfileSnapshotService::class)->record(
            $cnpjAgent,
            ['cpf_cnpj' => '11222333000181'],
            ProfileSnapshotSource::AGENT_UPDATE,
        );
        $project = Project::factory()->create(['registration_id' => '555005', 'agent_id' => $cnpjAgent->id]);

        app(SpreadsheetImportService::class)->processRow($this->cnpjRow('555005'), false, $user->id);

        $this->assertSame(1, Collective::count());
        $this->assertSame(0, DB::table('agent_collective')->count());
        $this->assertSame(Collective::first()->id, $project->fresh()->collective_id);
        $this->assertSame($cnpjAgent->id, $project->fresh()->agent_id);
    }

    public function test_cpf_row_still_creates_agent_and_project_without_collective(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $notice = Notice::factory()->create();

        $project = app(SpreadsheetImportService::class)->processRow([
            'LINK FICHA DE INSCRIÇÃO' => 'https://mapacultural.secult.ce.gov.br/inscricao/555005',
            'CPF / CNPJ DO PROPONENTE' => '52998224725',
            'NOME COMPLETO / RAZÃO SOCIAL DO PROPONENTE' => 'Pessoa Física',
        ], false, $user->id, $notice->id);

        $this->assertNotNull($project);
        $this->assertNull($project->collective_id);
        $this->assertSame(0, Collective::count());
    }

    public function test_cnpj_row_with_different_cnpj_keeps_the_known_collective_cnpj(): void
    {
        Queue::fake();
        Log::spy();
        $user = User::factory()->create();
        $collective = Collective::factory()->create();
        app(ProfileSnapshotService::class)->record($collective, ['cpf_cnpj' => '99888777000166'], ProfileSnapshotSource::AGENT_UPDATE);
        $project = Project::factory()->create(['registration_id' => '555006', 'collective_id' => $collective->id]);

        app(SpreadsheetImportService::class)->processRow($this->cnpjRow('555006'), false, $user->id);

        $this->assertSame($collective->id, $project->fresh()->collective_id);
        $this->assertSame('99888777000166', $collective->fresh()->latestSnapshot->cpf_cnpj);
        $this->assertSame('contato@instituto.test', $collective->fresh()->latestSnapshot->email);
        Log::shouldHaveReceived('warning')->with('spreadsheet.import.collective_cnpj_mismatch', \Mockery::any())->once();
    }
}
