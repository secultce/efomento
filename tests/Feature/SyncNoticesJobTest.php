<?php

namespace Tests\Feature;

use App\Jobs\SyncNoticeRegistrationsJob;
use App\Jobs\SyncNoticesJob;
use App\Models\Notice;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SyncNoticesJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'efomento.mapas_domain' => 'https://mapas.test',
            'efomento.mapas_seal' => 39,
            'efomento.http_retries' => 1,
        ]);

        Bus::fake();
    }

    private function fakePublishedNotices(array $notices): void
    {
        Http::fake([
            'mapas.test/api/opportunity/find*' => Http::response($notices),
        ]);
    }

    private function runJob(): void
    {
        $this->app->call([new SyncNoticesJob, 'handle']);
    }

    public function test_it_requests_use_agent_relation_institution_field(): void
    {
        $this->fakePublishedNotices([]);

        $this->runJob();

        Http::assertSent(fn (Request $request) => str_contains(
            (string) data_get($request->data(), '@select'),
            'useAgentRelationInstituicao'
        ));
    }

    #[DataProvider('relationCases')]
    public function test_it_stores_relation_and_resolves_cnpj_flag(?string $relation, bool $expectedIsCnpj): void
    {
        $this->fakePublishedNotices([
            [
                'id' => 7784,
                'name' => 'Edital de teste',
                'singleUrl' => 'https://mapas.test/oportunidade/7784',
                'useAgentRelationInstituicao' => $relation,
            ],
        ]);

        $this->runJob();

        $notice = Notice::query()->where('external_id', '7784')->sole();

        $this->assertSame($relation, $notice->use_agent_relation_institution);
        $this->assertSame($expectedIsCnpj, $notice->is_cnpj);
        $this->assertSame($expectedIsCnpj, $notice->toArray()['is_cnpj']);

        Bus::assertBatched(fn (PendingBatch $batch) => $batch->jobs->count() === 1
            && $batch->jobs->first() instanceof SyncNoticeRegistrationsJob);
    }

    public static function relationCases(): array
    {
        return [
            'required é CNPJ' => ['required', true],
            'optional é CPF' => ['optional', false],
            'dontUse é CPF' => ['dontUse', false],
            'ausente é CPF' => [null, false],
        ];
    }

    public function test_it_updates_relation_of_existing_notice_without_overwriting_manual_fields(): void
    {
        $notice = Notice::factory()->create([
            'external_id' => '7784',
            'name' => 'Nome editado manualmente',
            'notice_url' => 'https://url-editada.test',
            'use_agent_relation_institution' => 'dontUse',
        ]);

        $this->fakePublishedNotices([
            [
                'id' => 7784,
                'name' => 'Nome vindo do Mapas',
                'singleUrl' => 'https://mapas.test/oportunidade/7784',
                'useAgentRelationInstituicao' => 'required',
            ],
        ]);

        $this->runJob();

        $notice->refresh();

        $this->assertSame('required', $notice->use_agent_relation_institution);
        $this->assertTrue($notice->is_cnpj);
        $this->assertSame('Nome editado manualmente', $notice->name);
        $this->assertSame('https://url-editada.test', $notice->notice_url);
        $this->assertSame(1, Notice::query()->count());
    }

    public function test_it_does_not_save_existing_notice_when_relation_is_unchanged(): void
    {
        $notice = Notice::factory()->create([
            'external_id' => '7784',
            'use_agent_relation_institution' => 'required',
        ]);
        $originalUpdatedAt = $notice->updated_at;
        $originalAudits = $notice->audits()->count();

        $this->travel(1)->hour();

        $this->fakePublishedNotices([
            [
                'id' => 7784,
                'name' => 'Nome vindo do Mapas',
                'singleUrl' => 'https://mapas.test/oportunidade/7784',
                'useAgentRelationInstituicao' => 'required',
            ],
        ]);

        $this->runJob();

        $notice->refresh();

        $this->assertTrue($notice->updated_at->equalTo($originalUpdatedAt));
        $this->assertSame($originalAudits, $notice->audits()->count());
    }

    public function test_sync_update_does_not_notify_users_but_is_audited(): void
    {
        Notification::fake();
        User::factory()->count(3)->create();

        $notice = Notice::factory()->create([
            'external_id' => '7784',
            'use_agent_relation_institution' => null,
        ]);
        $auditsBefore = $notice->audits()->count();

        $this->fakePublishedNotices([
            [
                'id' => 7784,
                'name' => 'Nome vindo do Mapas',
                'singleUrl' => 'https://mapas.test/oportunidade/7784',
                'useAgentRelationInstituicao' => 'required',
            ],
        ]);

        $this->runJob();

        $this->assertSame('required', $notice->refresh()->use_agent_relation_institution);
        Notification::assertNothingSent();
        $this->assertSame($auditsBefore + 1, $notice->audits()->count());
    }

    public function test_regular_notice_update_still_notifies_users(): void
    {
        Notification::fake();
        $users = User::factory()->count(2)->create();
        $notice = Notice::factory()->create();

        $notice->update(['name' => 'Nome alterado manualmente']);

        Notification::assertSentTo($users, AppNotification::class);
    }

    public function test_update_mixing_sync_and_regular_fields_still_notifies_users(): void
    {
        Notification::fake();
        $users = User::factory()->count(2)->create();
        $notice = Notice::factory()->create(['use_agent_relation_institution' => null]);

        $notice->update([
            'name' => 'Nome alterado manualmente',
            'use_agent_relation_institution' => 'required',
        ]);

        Notification::assertSentTo($users, AppNotification::class);
    }
}
