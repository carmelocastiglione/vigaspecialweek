<?php

namespace App\Http\Controllers;

use App\Services\CsvExportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function download(string $type, CsvExportService $exporter): StreamedResponse
    {
        abort_unless(in_array($type, $exporter->types(), true), 404);

        return $exporter->stream($type);
    }
}
