<?php

namespace App\Inventory\Infrastructure;

use App\Inventory\Application\Contract\ImportBatchRepositoryInterface;
use App\Inventory\Application\Contract\InventoryExportSource;
use App\Inventory\Application\Contract\InventoryReader;
use App\Inventory\Application\Contract\InventoryWriter;
use App\Inventory\Application\Contract\SparePartRepositoryInterface;
use App\Inventory\Application\Contract\StockQueryInterface;
use App\Inventory\Application\Contract\StockRepositoryInterface;
use App\Inventory\Infrastructure\Csv\CsvReader;
use App\Inventory\Infrastructure\Csv\CsvWriter;
use App\Inventory\Infrastructure\Persistence\ImportBatchRepository;
use App\Inventory\Infrastructure\Persistence\SparePartRepository;
use App\Inventory\Infrastructure\Persistence\StockQuery;
use App\Inventory\Infrastructure\Persistence\StockRepository;
use Illuminate\Support\ServiceProvider;

final class InventoryProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SparePartRepositoryInterface::class, SparePartRepository::class);
        $this->app->bind(StockRepositoryInterface::class, StockRepository::class);
        $this->app->bind(StockQueryInterface::class, StockQuery::class);
        $this->app->scoped(ImportBatchRepository::class);
        $this->app->bind(ImportBatchRepositoryInterface::class, ImportBatchRepository::class);
        $this->app->bind(InventoryExportSource::class, ImportBatchRepository::class);
        $this->app->bind(InventoryReader::class, CsvReader::class);
        $this->app->bind(InventoryWriter::class, CsvWriter::class);
    }
}
