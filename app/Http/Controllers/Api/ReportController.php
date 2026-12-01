<?php

namespace App\Http\Controllers\Api;

use App\Actions\Report\GetReportAction;
use App\Exports\ReportSummaryExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Report\ReportRequest;
use App\Http\Resources\ReportResource;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    public function index(ReportRequest $request, GetReportAction $action): ReportResource
    {
        abort_unless($request->user()->can('reports.view'), 403);

        return new ReportResource(
            $action->execute($request->string('from')->toString(), $request->string('to')->toString())
        );
    }

    public function export(ReportRequest $request, GetReportAction $action)
    {
        abort_unless($request->user()->can('reports.view'), 403);

        $report = $action->execute(
            $request->string('from')->toString(),
            $request->string('to')->toString()
        );

        $filename = 'report-summary-' . $report['period']['from'] . '-to-' . $report['period']['to'] . '.xlsx';

        return Excel::download(new ReportSummaryExport($report), $filename);
    }
}
