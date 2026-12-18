<?php

namespace Tests\Unit;

use App\Enums\MapasRegistrationStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MapasRegistrationStatusTest extends TestCase
{
    #[DataProvider('registrationStatuses')]
    public function test_registration_status_has_the_expected_api_value_and_label(
        MapasRegistrationStatus $status,
        int $value,
        string $label
    ): void {
        $this->assertSame($value, $status->value);
        $this->assertSame($label, $status->label());
    }

    public static function registrationStatuses(): array
    {
        return [
            'pendente' => [MapasRegistrationStatus::PENDENTE, 1, 'Pendente'],
            'suplente' => [MapasRegistrationStatus::SUPLENTE, 8, 'Suplente'],
            'selecionada' => [MapasRegistrationStatus::SELECIONADA, 10, 'Selecionada'],
        ];
    }

    public function test_registration_status_options_and_values(): void
    {
        $this->assertSame([1, 8, 10], MapasRegistrationStatus::values());
        $this->assertSame([
            ['value' => 1, 'label' => 'Pendente'],
            ['value' => 8, 'label' => 'Suplente'],
            ['value' => 10, 'label' => 'Selecionada'],
        ], MapasRegistrationStatus::options());
    }
}
