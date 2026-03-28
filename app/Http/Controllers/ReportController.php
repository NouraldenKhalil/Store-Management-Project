<?php

namespace App\Http\Controllers;

use App\Http\Requests\GetReportRequest;
use App\Services\ReportService;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public ReportService $reportService;

    public function __construct(ReportService $reportService) {
        $this->reportService = $reportService;
    }

    public function getReport(GetReportRequest $request) {
        return $this->reportService->getReport($request->validated());
    }
}
