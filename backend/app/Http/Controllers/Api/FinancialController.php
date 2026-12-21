<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\FinancialMetric;
use App\Models\Report;
use App\Services\FinancialDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FinancialController extends Controller
{
    public function __construct(private readonly FinancialDataService $data) {}

    /** Everything the dashboard needs in one call: figures with sources, ratios, growth. */
    public function dashboard(): JsonResponse
    {
        return response()->json($this->data->dataset());
    }

    public function banks(): JsonResponse
    {
        return response()->json(Bank::withCount('reports')->orderBy('id')->get());
    }

    public function reports(): JsonResponse
    {
        return response()->json($this->data->dataset()['reports']);
    }

    /** Filterable list of raw figures, each with its source report and page. */
    public function metrics(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bank' => ['nullable', 'string', Rule::exists('banks', 'code')],
            'metric' => ['nullable', 'string', Rule::in(array_keys(FinancialMetric::LABELS))],
            'fiscal_year' => ['nullable', 'string', 'regex:/^\d{4}\/\d{2}$/'],
        ]);

        $rows = FinancialMetric::with(['bank:id,code,name', 'sourceReport:id,file_name,source_url'])
            ->when($validated['bank'] ?? null, fn ($q, $code) => $q->whereHas('bank', fn ($b) => $b->where('code', $code)))
            ->when($validated['metric'] ?? null, fn ($q, $m) => $q->where('metric_key', $m))
            ->when($validated['fiscal_year'] ?? null, fn ($q, $fy) => $q->where('fiscal_year', $fy))
            ->orderBy('bank_id')->orderBy('fiscal_year')->orderBy('metric_key')
            ->get()
            ->map(fn (FinancialMetric $m) => [
                'bank' => $m->bank->code,
                'fiscal_year' => $m->fiscal_year,
                'period_end' => $m->period_end->format('Y-m-d'),
                'metric' => $m->metric_key,
                'label' => FinancialMetric::LABELS[$m->metric_key],
                'value' => (float) $m->value,
                'currency' => $m->currency,
                'reported_value' => (int) $m->reported_value,
                'reported_unit' => (int) $m->reported_unit,
                'scope' => $m->scope,
                'source' => [
                    'file_name' => $m->sourceReport->file_name,
                    'page' => $m->source_page,
                    'column' => $m->source_column,
                    'pdf_url' => $m->sourceReport->pdfUrl($m->source_page),
                    'original_url' => $m->sourceReport->source_url,
                ],
                'note' => $m->note,
            ]);

        return response()->json(['data' => $rows, 'count' => $rows->count()]);
    }

    /** Serves the original PDF so every figure can be checked at its page (#page=N). */
    public function pdf(Report $report): BinaryFileResponse
    {
        $path = realpath(config('financial.reports_path').DIRECTORY_SEPARATOR.basename($report->file_name));
        abort_unless($path && is_file($path), 404, 'Report file not found');

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
        ]);
    }
}
