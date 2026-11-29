<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PekerjaanExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportPekerjaanController extends Controller
{
    public function downloadZip(Request $request, PekerjaanExportService $exportService): BinaryFileResponse
    {
        $scope = (string) $request->query('scope', 'semua');
        if (! in_array($scope, ['semua', 'sr', 'pipa'], true)) {
            $scope = 'semua';
        }

        $zipPath = $exportService->buildZipArchive($scope);
        $filename = "ekspor-pekerjaan-hamp-{$scope}-" . now()->format('Y-m-d') . '.zip';

        return response()
            ->download($zipPath, $filename, [
                'Content-Type' => 'application/zip',
            ])
            ->deleteFileAfterSend(true);
    }
}
