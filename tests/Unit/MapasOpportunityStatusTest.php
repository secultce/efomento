<?php

namespace Tests\Unit;

use App\Enums\MapasOpportunityStatus;
use PHPUnit\Framework\TestCase;

class MapasOpportunityStatusTest extends TestCase
{
    public function test_phase_status_has_the_expected_api_value_and_label(): void
    {
        $this->assertSame(-1, MapasOpportunityStatus::FASE->value);
        $this->assertSame('Fase', MapasOpportunityStatus::FASE->label());
    }

    public function test_opportunity_status_options_and_values(): void
    {
        $this->assertSame([-1], MapasOpportunityStatus::values());
        $this->assertSame([
            ['value' => -1, 'label' => 'Fase'],
        ], MapasOpportunityStatus::options());
    }
}
