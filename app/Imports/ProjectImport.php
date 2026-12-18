<?php

namespace App\Imports;

use App\Services\SpreadsheetImportService;
use App\Support\Import;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Row;

class ProjectImport implements OnEachRow, SkipsEmptyRows, WithChunkReading
{
    private array $headers = [];

    public function __construct(
        private readonly SpreadsheetImportService $service,
        private readonly int $userId,
        private readonly bool $withFiles = false,
    ) {}

    public function chunkSize(): int
    {
        return 100;
    }

    public function onRow(Row $row): void
    {
        $values = $row->toArray();

        if ($row->getIndex() === 1) {
            $this->headers = array_map(Import::sheetColumn(...), $values);

            return;
        }

        $this->service->processRow(
            row: $this->combine($values),
            withFiles: $this->withFiles,
            userId: $this->userId,
        );
    }

    private function combine(array $values): array
    {
        $combined = [];

        foreach ($this->headers as $index => $header) {
            if ($header === '' || array_key_exists($header, $combined)) {
                continue;
            }

            $combined[$header] = $values[$index] ?? null;
        }

        return $combined;
    }
}
