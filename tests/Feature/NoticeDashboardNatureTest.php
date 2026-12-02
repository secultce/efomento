<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Services\NoticeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NoticeDashboardNatureTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('natureCases')]
    public function test_dashboard_exposes_cnpj_nature_from_agent_relation(?string $relation, bool $expectedIsCnpj): void
    {
        $notice = Notice::factory()->create(['use_agent_relation_institution' => $relation]);

        $item = app(NoticeService::class)
            ->getNoticesForDashboard()
            ->firstWhere('id', $notice->id);

        $this->assertSame($expectedIsCnpj, $item['is_cnpj']);
    }

    public static function natureCases(): array
    {
        return [
            'required é CNPJ' => ['required', true],
            'optional é CPF' => ['optional', false],
            'dontUse é CPF' => ['dontUse', false],
            'ausente é CPF' => [null, false],
        ];
    }
}
