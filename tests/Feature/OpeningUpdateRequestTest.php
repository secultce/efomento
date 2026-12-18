<?php

namespace Tests\Feature;

use App\Enums\ExpenseNature;
use App\Enums\Role;
use App\Models\Opening;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class OpeningUpdateRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_scalar_expense_nature_returns_422_for_fomento_user(): void
    {
        SpatieRole::firstOrCreate(['name' => Role::FOMENTATION->value]);

        $user = User::factory()->create();
        $user->assignRole(Role::FOMENTATION);

        $opening = Opening::factory()->create([
            'expense_nature' => ExpenseNature::CONTRIBUICOES_SEM_FINS_LUCRATIVOS,
        ]);

        $response = $this->actingAs($user)->patchJson(
            route('projects.openings.update', [$opening->project_id, $opening]),
            [
                'opening' => [
                    'expense_nature' => ['x'],
                ],
            ]
        );

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['opening.expense_nature']);
    }

    public function test_non_scalar_expense_nature_returns_403_for_non_fomento_user(): void
    {
        $user = User::factory()->create();

        $opening = Opening::factory()->create([
            'expense_nature' => ExpenseNature::CONTRIBUICOES_SEM_FINS_LUCRATIVOS,
        ]);

        $response = $this->actingAs($user)->patchJson(
            route('projects.openings.update', [$opening->project_id, $opening]),
            [
                'opening' => [
                    'expense_nature' => ['x'],
                ],
            ]
        );

        $response->assertStatus(403);
    }
}
