<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SpreadsheetSupervisorResolver
{
    public function __construct(private readonly UserService $userService) {}

    /**
     * Identifica o fiscal por CPF ou matrícula. O nome serve apenas para o cadastro.
     * Retorna false para preservar o vínculo atual e null quando a coluna FISCAL está vazia.
     */
    public function resolve(array $row, string $registrationId): User|false|null
    {
        $name = trim((string) ($row['FISCAL'] ?? ''));

        if ($name === '') {
            return null;
        }

        $cpf = DocumentNumber::fromSpreadsheet($row['CPF FISCAL'] ?? null);
        if ($cpf !== null && strlen($cpf) !== 11) {
            $cpf = null;
        }

        $registrationNumber = trim((string) ($row['MATRICULA DO FISCAL'] ?? '')) ?: null;

        if ($cpf === null && $registrationNumber === null) {
            return false;
        }

        $user = $cpf !== null ? $this->findByCpf($cpf) : null;
        if ($user) {
            return $user;
        }

        if ($registrationNumber !== null) {
            $user = User::where('registration_number', $registrationNumber)->lockForUpdate()->first();
            if ($user) {
                return $this->reconcileCpf($user, $cpf, $registrationId);
            }
        }

        return $this->userService->create([
            'name' => $name,
            'email' => Str::slug($name, '.').'.'.Str::random(6).'@fiscal.invalid',
            'password' => Str::password(32),
            'cpf' => $cpf,
            'registration_number' => $registrationNumber,
            'role' => Role::MONITORING->value,
        ]);
    }

    private function findByCpf(string $cpf): ?User
    {
        // Consulte as máscaras possíveis sem aplicar funções à coluna indexada.
        [$first, $second, $third, $checkDigits] = str_split($cpf, 3);
        $bases = [
            $first.$second.$third,
            "$first.$second.$third",
            "$first $second $third",
            "$first.$second $third",
            "$first $second.$third",
        ];
        $variants = [];
        foreach ($bases as $base) {
            $variants[] = $base.$checkDigits;
            $variants[] = $base.'-'.$checkDigits;
            $variants[] = $base.' '.$checkDigits;
        }

        return User::whereIn('cpf', $variants)
            ->orderByRaw('CASE WHEN cpf = ? THEN 0 ELSE 1 END', [$cpf])
            ->orderBy('id')
            ->first();
    }

    private function reconcileCpf(User $user, ?string $cpf, string $registrationId): User|false
    {
        if ($cpf === null || DocumentNumber::normalize($user->cpf) === $cpf) {
            return $user;
        }

        if ($user->cpf !== null) {
            Log::warning('spreadsheet.import.supervisor_registration_conflict', [
                'registration_id' => $registrationId,
            ]);

            return false;
        }

        $user->cpf = $cpf;
        $user->save();

        return $user;
    }
}
