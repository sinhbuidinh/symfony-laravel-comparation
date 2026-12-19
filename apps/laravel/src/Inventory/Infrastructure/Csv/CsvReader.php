<?php

namespace App\Inventory\Infrastructure\Csv;

use App\Inventory\Application\Contract\InventoryReader;
use App\Inventory\Domain\Service\InventoryRowValidator;
use InvalidArgumentException;

final class CsvReader implements InventoryReader
{
    private const MAX_BYTES = 8192;

    public function __construct(private InventoryRowValidator $validator) {}

    public function rows(string $path): iterable
    {
        $file = fopen($path, 'rb');
        $header = preg_replace('/^\xEF\xBB\xBF/', '', fgets($file, self::MAX_BYTES + 2) ?: '');
        $columns = str_getcsv(rtrim($header, "\r\n"), ',', '"', '');
        if ($columns !== ['sku', 'name', 'unit'] && $columns !== ['sku', 'name', 'unit', 'active']) {
            fclose($file);
            throw new InvalidArgumentException('Expected sku,name,unit with optional active.');
        }

        return $this->records($file, count($columns));
    }

    private function records($file, int $width): iterable
    {
        try {
            $total = 0;
            while (($line = fgets($file, self::MAX_BYTES + 2)) !== false) {
                if (strlen($line) > self::MAX_BYTES) {
                    throw new InvalidArgumentException('CSV record exceeds 8192 bytes.');
                }

                yield $this->parse($line, ++$total, $width);
            }
            if (! $total) {
                throw new InvalidArgumentException('No data rows.');
            }
        } finally {
            fclose($file);
        }
    }

    private function parse(string $line, int $number, int $width): array
    {
        $row = ['row_number' => $number, 'source_hash' => hash('sha256', $line)];
        $line = rtrim($line, "\r\n");
        if (! preg_match('/^(?:"(?:[^"]++|"")*"|[^",]*)(?:,(?:"(?:[^"]++|"")*"|[^",]*))*$/uD', $line) || str_contains($line, "\0")) {
            return $row + ['error' => 'malformed_csv'];
        }

        return $row + $this->validator->validate($line === '' ? [] : str_getcsv($line, ',', '"', ''), $width);
    }
}
