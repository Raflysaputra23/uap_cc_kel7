<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ReportExportService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reportService): View
    {
        $filters = array_merge($this->extractFilters($request), [
            'top_page' => $request->query('top_page'),
            'tx_page' => $request->query('tx_page'),
        ]);

        $report = $reportService->build($filters, true, 10);
        $cashiers = User::query()->orderBy('name')->get(['id', 'name', 'role']);

        return view('reports.index', [
            'report' => $report,
            'cashiers' => $cashiers,
        ]);
    }

    public function exportPdf(Request $request, ReportService $reportService, ReportExportService $exportService): Response
    {
        $report = $reportService->build($this->extractFilters($request));

        return $exportService->downloadPdf($report);
    }

    public function exportExcel(Request $request, ReportService $reportService, ReportExportService $exportService): BinaryFileResponse
    {
        $report = $reportService->build($this->extractFilters($request));

        return $exportService->downloadExcel($report);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractFilters(Request $request): array
    {
        return [
            'period' => $request->query('period'),
            'start_date' => $request->query('start_date'),
            'end_date' => $request->query('end_date'),
            'user_id' => $request->query('user_id'),
            'method' => $request->query('method'),
        ];
    }
}
