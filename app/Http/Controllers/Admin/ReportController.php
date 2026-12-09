<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavedReportFilter;
use App\Models\ServiceArea;
use App\Services\Reports\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reports): View
    {
        $tab = $request->string('tab')->toString() ?: 'financial';
        $filters = $request->only(['from', 'to', 'driver_type', 'service_area_id', 'status']);

        $financial = $reports->financialReport($filters);
        $operational = $reports->operationalReport($filters);
        $drivers = $reports->driversReport($filters);
        $areas = ServiceArea::query()->orderBy('name_ar')->get();
        $savedFilters = SavedReportFilter::query()
            ->where('admin_user_id', (int) auth('admin')->id())
            ->latest('id')
            ->get();

        return view('admin.reports.index', compact('tab', 'filters', 'financial', 'operational', 'drivers', 'areas', 'savedFilters'));
    }

    public function saveFilter(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'report_type' => ['required', 'in:financial,operational,drivers'],
            'filters_json' => ['required', 'array'],
        ]);

        SavedReportFilter::query()->create([
            'admin_user_id' => (int) auth('admin')->id(),
            'report_type' => $data['report_type'],
            'name' => $data['name'],
            'filters_json' => $data['filters_json'],
        ]);

        return back()->with('status', 'تم حفظ الفلتر المفضل بنجاح.');
    }

    public function export(Request $request, ReportService $reports): StreamedResponse
    {
        $type = $request->string('type')->toString() ?: 'financial';
        $format = $request->string('format')->toString() ?: 'csv';
        $filters = $request->only(['from', 'to', 'driver_type', 'service_area_id', 'status']);

        [$headers, $rows] = $this->buildExportDataset($type, $filters, $reports);
        $filename = "zahab-{$type}-report-".now()->format('Ymd-His').($format === 'excel' ? '.xls' : '.csv');

        if ($format === 'excel') {
            return response()->streamDownload(function () use ($headers, $rows) {
                echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
                echo "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\" xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">";
                echo '<Worksheet ss:Name="ZahabReport"><Table>';
                echo '<Row>';
                foreach ($headers as $h) {
                    echo '<Cell><Data ss:Type="String">'.htmlspecialchars((string) $h, ENT_XML1).'</Data></Cell>';
                }
                echo '</Row>';
                foreach ($rows as $row) {
                    echo '<Row>';
                    foreach ($row as $cell) {
                        echo '<Cell><Data ss:Type="String">'.htmlspecialchars((string) $cell, ENT_XML1).'</Data></Cell>';
                    }
                    echo '</Row>';
                }
                echo '</Table></Worksheet></Workbook>';
            }, $filename, [
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            ]);
        }

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Arabic Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0:list<string>,1:list<list<string>>}
     */
    private function buildExportDataset(string $type, array $filters, ReportService $reports): array
    {
        if ($type === 'drivers') {
            $data = $reports->driversReport($filters);
            $headers = ['ID', 'Driver', 'Type', 'Area', 'Trips', 'Cancelled', 'Completion %', 'Avg Rating', 'Rewards (SAR)', 'Deductions (SAR)', 'Paid (SAR)', 'Balance (SAR)'];
            $rows = $data['rows']->map(fn (array $r) => [
                (string) $r['user_id'],
                $r['full_name'],
                $r['driver_type'],
                $r['area'],
                (string) $r['trips_count'],
                (string) $r['cancelled_count'],
                $r['completion_rate'].'%',
                (string) $r['rating_avg'],
                $r['rewards_sar'],
                $r['deductions_sar'],
                $r['paid_sar'],
                $r['balance_sar'],
            ])->values()->all();

            return [$headers, $rows];
        }

        if ($type === 'operational') {
            $data = $reports->operationalReport($filters);
            $headers = ['Metric', 'Value'];
            $rows = [
                ['Total Orders', (string) $data['total_orders']],
                ['Completed Orders', (string) $data['completed_orders']],
                ['Cancelled Orders', (string) $data['cancelled_orders']],
                ['Disputed Orders', (string) $data['disputed_orders']],
                ['Delayed Orders (>60m)', (string) $data['delayed_orders']],
                ['Completion Rate %', (string) $data['completion_rate']],
                ['Avg Fulfillment (min)', (string) $data['avg_fulfillment_minutes']],
                ['Avg Delivery (min)', (string) $data['avg_delivery_minutes']],
            ];

            return [$headers, $rows];
        }

        $data = $reports->financialReport($filters);
        $headers = ['Financial Metric', 'Amount (SAR)'];
        $rows = [];
        foreach ($data['ledger'] as $metric => $val) {
            $rows[] = [$metric, (string) $val];
        }

        return [$headers, $rows];
    }
}
