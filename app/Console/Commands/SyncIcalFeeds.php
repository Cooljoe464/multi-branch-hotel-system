<?php

namespace App\Console\Commands;

use App\Models\IcalFeed;
use App\Services\IcalSyncService;
use Illuminate\Console\Command;

class SyncIcalFeeds extends Command
{
    /**
     * @var string
     */
    protected $signature = 'ical:sync {--feed= : Only sync the feed with this ID}';

    /**
     * @var string
     */
    protected $description = 'Import external OTA iCal feeds and block the booked dates on each room';

    public function handle(IcalSyncService $sync): int
    {
        $feeds = IcalFeed::query()
            ->with('room.roomType')
            ->whereNotNull('url')
            ->where('is_active', true)
            ->when($this->option('feed'), fn ($query, $id) => $query->whereKey($id))
            ->orderBy('name')
            ->get();

        if ($feeds->isEmpty()) {
            $this->info('No active iCal feed URLs to sync.');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($feeds as $feed) {
            $label = sprintf('%s → %s', $feed->name, $feed->room?->roomType?->name ?? $feed->room_id);

            if ($sync->syncFeed($feed)) {
                $this->line("<info>✓</info> {$label}: {$feed->events_count} event(s)");
            } else {
                $failed++;
                $this->line("<error>✗</error> {$label}: {$feed->last_error}");
            }
        }

        $this->info(sprintf('Synced %d feed(s), %d failed.', $feeds->count() - $failed, $failed));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
