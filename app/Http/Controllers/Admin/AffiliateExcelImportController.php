<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AffiliateExcelImport;
use App\Models\AffiliateExcelImportItem;
use App\Support\AffiliateExcelImportProcessor;
use App\Support\AffiliateExcelImportQueue;
use App\Support\AffiliateExcelParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AffiliateExcelImportController extends Controller
{
    public function index(): View
    {
        $pendingItems = AffiliateExcelImportItem::query()
            ->with('import')
            ->pending()
            ->orderBy('id')
            ->paginate(30, ['*'], 'pending_page');

        $recentItems = AffiliateExcelImportItem::query()
            ->with(['import', 'store'])
            ->whereIn('status', [
                AffiliateExcelImportItem::STATUS_DONE,
                AffiliateExcelImportItem::STATUS_FAILED,
            ])
            ->orderByDesc('processed_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $pendingCount = AffiliateExcelImportItem::query()->pending()->count();

        return view('admin.affiliate-excel-import.index', [
            'pendingItems' => $pendingItems,
            'recentItems' => $recentItems,
            'pendingCount' => $pendingCount,
            'queueActive' => AffiliateExcelImportQueue::isDrainActive(),
        ]);
    }

    public function upload(Request $request, AffiliateExcelParser $parser): RedirectResponse
    {
        $data = $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        /** @var \Illuminate\Http\UploadedFile $file */
        $file = $data['excel_file'];
        $userId = (int) auth()->id();
        $storedPath = $file->store('affiliate-excel-imports/'.$userId, 'local');

        try {
            $parsed = $parser->parseFile(Storage::disk('local')->path($storedPath));
        } catch (\Throwable $e) {
            report($e);
            Storage::disk('local')->delete($storedPath);

            return redirect()
                ->route('admin.affiliate-excel-import.index')
                ->with('error', 'Could not read Excel file: '.$e->getMessage());
        }

        if ($parsed === []) {
            Storage::disk('local')->delete($storedPath);

            return redirect()
                ->route('admin.affiliate-excel-import.index')
                ->with('error', 'No valid stores found. Need columns like Tên Store + Link affiliate.');
        }

        $import = AffiliateExcelImport::create([
            'user_id' => $userId,
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'status' => 'parsed',
            'total_items' => count($parsed),
            'processed_items' => 0,
            'failed_items' => 0,
        ]);

        foreach ($parsed as $row) {
            AffiliateExcelImportItem::create([
                'affiliate_excel_import_id' => $import->id,
                'user_id' => $userId,
                'sheet_name' => $row['sheet_name'] ?? null,
                'source_row' => $row['source_row'] ?? null,
                'stt' => $row['stt'] ?? null,
                'category_name' => $row['category_name'] ?? null,
                'store_name' => $row['store_name'],
                'website' => $row['website'] ?? null,
                'affiliate_url' => $row['affiliate_url'],
                'offers' => $row['offers'] ?? [],
                'status' => AffiliateExcelImportItem::STATUS_PENDING,
            ]);
        }

        $import->refreshCounters();

        return redirect()
            ->route('admin.affiliate-excel-import.index')
            ->with('success', 'Uploaded “'.$import->original_filename.'” — '.$import->total_items.' store record(s) queued as pending.');
    }

    public function processNext(Request $request): JsonResponse
    {
        $options = $this->couponSourceOptions($request);
        $pendingRemaining = AffiliateExcelImportItem::query()->pending()->count();

        if ($pendingRemaining === 0) {
            return response()->json([
                'ok' => true,
                'done' => true,
                'queued' => false,
                'pending_remaining' => 0,
                'message' => 'No pending records left.',
            ]);
        }

        AffiliateExcelImportQueue::startDrain($options);

        return response()->json([
            'ok' => true,
            'done' => false,
            'queued' => true,
            'pending_remaining' => $pendingRemaining,
            'message' => 'Queued background import — one store at a time.',
        ]);
    }

    public function processItem(Request $request, AffiliateExcelImportItem $item): JsonResponse
    {
        if ($item->status !== AffiliateExcelImportItem::STATUS_PENDING
            && $item->status !== AffiliateExcelImportItem::STATUS_FAILED) {
            return response()->json([
                'ok' => false,
                'message' => 'Only pending/failed records can be processed.',
            ], 422);
        }

        $options = $this->couponSourceOptions($request);
        AffiliateExcelImportQueue::queueSingleItem($item->id, $options);

        return response()->json([
            'ok' => true,
            'queued' => true,
            'message' => 'Queued store “'.$item->store_name.'” for background import.',
            'pending_remaining' => AffiliateExcelImportItem::query()->pending()->count(),
        ]);
    }

    public function queueStatus(): JsonResponse
    {
        $pending = AffiliateExcelImportItem::query()->pending()->count();
        $processing = AffiliateExcelImportItem::query()
            ->where('status', AffiliateExcelImportItem::STATUS_PROCESSING)
            ->count();

        return response()->json([
            'ok' => true,
            'pending_remaining' => $pending,
            'processing' => $processing,
            'queue_jobs' => AffiliateExcelImportQueue::pendingJobCount(),
            'drain_active' => AffiliateExcelImportQueue::isDrainActive(),
            'done' => $pending === 0 && $processing === 0 && ! AffiliateExcelImportQueue::isDrainActive(),
        ]);
    }

    /**
     * @return array{include_detected_coupons: bool}
     */
    private function couponSourceOptions(Request $request): array
    {
        $validated = $request->validate([
            'include_detected_coupons' => ['nullable', 'boolean'],
            'coupon_source' => ['nullable', 'in:excel_only,excel_and_detected'],
        ]);

        if (array_key_exists('include_detected_coupons', $validated)) {
            return ['include_detected_coupons' => (bool) $validated['include_detected_coupons']];
        }

        return [
            'include_detected_coupons' => ($validated['coupon_source'] ?? 'excel_only') === 'excel_and_detected',
        ];
    }

    public function processStep(Request $request, AffiliateExcelImportItem $item): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'message' => 'Step-by-step HTTP processing is disabled. Use queue import instead.',
        ], 410);
    }

    public function destroyItem(AffiliateExcelImportItem $item): RedirectResponse
    {
        if ($item->status === AffiliateExcelImportItem::STATUS_PROCESSING) {
            return redirect()
                ->route('admin.affiliate-excel-import.index')
                ->with('error', 'Cannot delete an item that is currently processing.');
        }

        $import = $item->import;
        $item->delete();
        $import?->refreshCounters();

        return redirect()
            ->route('admin.affiliate-excel-import.index')
            ->with('success', 'Pending record removed.');
    }

    public function clearPending(): RedirectResponse
    {
        $imports = AffiliateExcelImport::query()
            ->whereHas('items', fn ($q) => $q->pending())
            ->get();

        AffiliateExcelImportItem::query()->pending()->delete();

        foreach ($imports as $import) {
            $import->refreshCounters();
        }

        return redirect()
            ->route('admin.affiliate-excel-import.index')
            ->with('success', 'All pending records cleared.');
    }

    public function template(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Kickbooster');
        $headers = [
            'STT', 'Danh Mục', 'Tên Store', 'Link Web', 'Link Login', 'User', 'Pass',
            'Link affiliate', 'Mã Coupon', 'Ofer', 'Mô Tả Coupons',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray([
            '1', '', 'example-store', 'https://example.com', '', '', '',
            'https://example.com/?ref=YOURID', 'SAVE10', '10% OFF', 'Get 10% Off Entire Order',
        ], null, 'A2');
        $sheet->fromArray([
            '1', '', 'example-store', 'https://example.com', '', '', '',
            'https://example.com/?ref=YOURID', 'No Need Code', 'Free Ship', 'Free shipping on orders over $50',
        ], null, 'A3');

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'affiliate-import-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
