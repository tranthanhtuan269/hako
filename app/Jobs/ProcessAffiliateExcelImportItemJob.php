<?php

namespace App\Jobs;

use App\Models\AffiliateExcelImportItem;
use App\Support\AffiliateExcelImportProcessor;
use App\Support\AffiliateExcelImportQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessAffiliateExcelImportItemJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(
        public int $itemId,
        public bool $includeDetectedCoupons = false,
    ) {}

    public function handle(AffiliateExcelImportProcessor $processor): void
    {
        $item = AffiliateExcelImportItem::query()->find($this->itemId);

        if (! $item) {
            return;
        }

        if (! in_array($item->status, [
            AffiliateExcelImportItem::STATUS_PENDING,
            AffiliateExcelImportItem::STATUS_FAILED,
            AffiliateExcelImportItem::STATUS_PROCESSING,
        ], true)) {
            return;
        }

        $processor->processItem($item->fresh(), [
            'include_detected_coupons' => $this->includeDetectedCoupons,
        ]);
    }
}