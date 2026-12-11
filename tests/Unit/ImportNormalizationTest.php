<?php

namespace Tests\Unit;

use App\Support\Import;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ImportNormalizationTest extends TestCase
{
    #[DataProvider('sheetColumns')]
    public function test_sheet_column_normalizes_case_and_spaces_keeping_accents(string $input, string $expected): void
    {
        $this->assertSame($expected, Import::sheetColumn($input));
    }

    public static function sheetColumns(): array
    {
        return [
            'espaços nas pontas' => ['  Status ', 'STATUS'],
            'espaço não separável' => ["STATUS\u{00A0}", 'STATUS'],
            'espaços internos' => ['POSSUI DEFICIENCIA  (PESSOA FÍSICA)', 'POSSUI DEFICIENCIA (PESSOA FÍSICA)'],
            'mantém acentos' => ['Link ficha de inscrição', 'LINK FICHA DE INSCRIÇÃO'],
            'ordinais' => ['valor de repasse (1ª parcela)', 'VALOR DE REPASSE (1ª PARCELA)'],
            'já canônico' => ['Nº PARCELA', 'Nº PARCELA'],
        ];
    }

    #[DataProvider('texts')]
    public function test_text_normalizes_case_accents_and_spaces(string $input, string $expected): void
    {
        $this->assertSame($expected, Import::text($input));
    }

    public static function texts(): array
    {
        return [
            ['  em  análise ', 'EM ANALISE'],
            ['Física', 'FISICA'],
            ['Ativo (suplente)', 'ATIVO (SUPLENTE)'],
            ['', ''],
        ];
    }

    public function test_spreadsheet_mapping_columns_are_canonical(): void
    {
        $config = require __DIR__.'/../../config/spreadsheet_mappings.php';
        $columns = [];

        foreach ($config as $tab) {
            foreach ($tab as $key => $value) {
                $columns = match (true) {
                    $key === 'column_map' => [...$columns, ...array_keys($value)],
                    is_array($value) => [...$columns, ...array_values($value)],
                    default => [...$columns, $value],
                };
            }
        }

        $this->assertNotEmpty($columns);

        foreach ($columns as $column) {
            $this->assertSame(Import::sheetColumn($column), $column, "Coluna fora da forma canônica: {$column}");
        }
    }
}
