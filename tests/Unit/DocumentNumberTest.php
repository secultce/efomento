<?php

namespace Tests\Unit;

use App\Support\DocumentNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentNumberTest extends TestCase
{
    #[DataProvider('spreadsheetValues')]
    public function test_from_spreadsheet_restores_leading_zeros_of_numeric_cells(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, DocumentNumber::fromSpreadsheet($value));
    }

    public static function spreadsheetValues(): array
    {
        return [
            'cpf numérico sem zeros à esquerda' => [123456797.0, '00123456797'],
            'cpf numérico inteiro' => [52998224725, '52998224725'],
            'cnpj numérico sem zero à esquerda' => [1234567000189.0, '01234567000189'],
            'cpf formatado em texto' => ['001.234.567-97', '00123456797'],
            'texto curto demais' => ['123', null],
            'vazio' => ['', null],
            'nulo' => [null, null],
            'número fracionário' => [1234.5, null],
            'zero de preenchimento' => [0, null],
            'número pequeno' => [12345.0, null],
            'número de 11 dígitos' => [52998224725.0, '52998224725'],
        ];
    }
}
