<?php

namespace App\Http\Controllers;

use App\Models\SolutionReport;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Reportes de soluciones en el portal del cliente. */
class ReporteClienteController extends Controller
{
    public function index(): View
    {
        return view('client.reports', [
            'reports' => auth()->user()->client->solutionReports()->with('project')->whereNotNull('sent_at')->latest('period_to')->get(),
        ]);
    }

    public function download(SolutionReport $report): Response
    {
        abort_unless($report->client_id === auth()->user()->client_id && $report->sent_at, 403);

        return Storage::disk('local')->response($report->pdf_path, basename($report->pdf_path));
    }
}
