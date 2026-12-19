<?php

namespace App\Inventory\Presentation\Http;

use App\Inventory\Application\Export\ExportInventory;
use App\Inventory\Application\Import\GetImportProgress;
use App\Inventory\Application\Import\ProcessInventoryChunk;
use App\Inventory\Application\Import\UploadInventory;
use App\Shared\Presentation\ApiError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class InventoryCsvController
{
    private const MAX_UPLOAD_BYTES = 64 * 1024 * 1024;

    public function __construct(private UploadInventory $upload, private GetImportProgress $progress, private ProcessInventoryChunk $processor, private ExportInventory $export) {}

    public function upload(Request $request): JsonResponse
    {
        $file = $request->files->get('file');
        if (! $file instanceof UploadedFile || ! $file->isValid() || strtolower($file->getClientOriginalExtension()) !== 'csv' || $file->getSize() > self::MAX_UPLOAD_BYTES) {
            return ApiError::ValidationError->response('Expected a CSV file up to 64 MiB.');
        }
        try {
            return new JsonResponse($this->upload->upload($file->getPathname(), $file->getClientOriginalName()), 202);
        } catch (\InvalidArgumentException $e) {
            return ApiError::ValidationError->response($e->getMessage());
        }
    }

    public function progress(string $batchId): JsonResponse
    {
        return $this->batch($batchId, false);
    }

    public function resume(string $batchId): JsonResponse
    {
        return $this->batch($batchId, true);
    }

    private function batch(string $batchId, bool $resume): JsonResponse
    {
        $id = filter_var($batchId, FILTER_VALIDATE_INT);
        $batch = $id ? ($resume ? $this->processor->processChunk($id) : $this->progress->progress($id)) : null;

        return $batch ? new JsonResponse($batch) : ApiError::NotFound->response('Import batch not found.');
    }

    public function export(): StreamedResponse
    {
        return new StreamedResponse(fn () => $this->export->export(fopen('php://output', 'wb')), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="inventory.csv"',
        ]);
    }
}
