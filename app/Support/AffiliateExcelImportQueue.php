<?php

namespace App\Support;

use App\Jobs\DrainAffiliateExcelImportQueueJob;
use App\Jobs\ProcessAffiliateExcelImportItemJob;
use App\Models\AffiliateExcelImportItem;
use Illuminate\Support\Facades\Cache;

final class AffiliateExcelImportQueue
{
    public const QUEUE = 'affiliate-excel';

    public const OPTIONS_CACHE_KEY = 'affiliate_excel_import:options';

    public const DRAIN_FLAG_KEY = 'affiliate_excel_import:drain_active';

    /**
     * @param  array{include_detected_coupons?: bool}  $options
     */
    public static function rememberOptions(array $options): void
    {
        Cache::put(self::OPTIONS_CACHE_KEY, $options, now()->addDay());
    }

    /**
     * @return array{include_detected_coupons?: bool}
     */
    public static function options(): array
    {
        return Cache::get(self::OPTIONS_CACHE_KEY, ['include_detected_coupons' => false]);
    }

    public static function startDrain(array $options): void
    {
        self::rememberOptions($options);

        if (! AffiliateExcelImportItem::query()->pending()->exists()) {
            return;
        }

        Cache::put(self::DRAIN_FLAG_KEY, true, now()->addHours(6));

        DrainAffiliateExcelImportQueueJob::dispatch()->onQueue(self::QUEUE);
    }

    public static function queueSingleItem(int $itemId, array $options): void
    {
        self::rememberOptions($options);

        ProcessAffiliateExcelImportItemJob::dispatch(
            $itemId,
            (bool) ($options['include_detected_coupons'] ?? false)
        )->onQueue(self::QUEUE);
    }

    public static function isDrainActive(): bool
    {
        if (AffiliateExcelImportItem::query()->where('status', AffiliateExcelImportItem::STATUS_PROCESSING)->exists()) {
            return true;
        }

        return (bool) Cache::get(self::DRAIN_FLAG_KEY);
    }

    public static function markDrainIdle(): void
    {
        Cache::forget(self::DRAIN_FLAG_KEY);
    }

    public static function pendingJobCount(): int
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('jobs')) {
            return 0;
        }

        return (int) \Illuminate\Support\Facades\DB::table('jobs')
            ->where('queue', self::QUEUE)
            ->count();
    }
}