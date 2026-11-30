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
use Illuminate\Support\Facades\DB;

class DrainAffiliateExcelImportQueueJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 1;

    public function handle(AffiliateExcelImportProcessor $processor): void
    {
        if (AffiliateExcelImportItem::query()->where('status', AffiliateExcelImportItem::STATUS_PROCESSING)->exists()) {
            static::dispatch()->onQueue(AffiliateExcelImportQueue::QUEUE)->delay(now()->addSeconds(8));

            return;
        }

        $item = null;

        DB::transaction(function () use (&$item) {
            $item = AffiliateExcelImportItem::query()
                ->pending()
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

        });

        if (! $item) {
            AffiliateExcelImportQueue::markDrainIdle();

            return;
        }

        $processor->processItem($item->fresh(), AffiliateExcelImportQueue::options());

        if (AffiliateExcelImportItem::query()->pending()->exists()) {
            static::dispatch()->onQueue(AffiliateExcelImportQueue::QUEUE)->delay(now()->addSeconds(2));
        } else {
            AffiliateExcelImportQueue::markDrainIdle();
        }
    }
}