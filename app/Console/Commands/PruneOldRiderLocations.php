<?php

namespace App\Console\Commands;

use App\Models\RiderLocation;
use Illuminate\Console\Command;

class PruneOldRiderLocations extends Command
{
    protected $signature = 'dispatch:prune-locations {--days=30 : Delete GPS breadcrumbs older than this many days}';

    protected $description = 'Prune historical rider GPS coordinates older than the configured retention period';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = RiderLocation::query()
            ->where('recorded_at', '<', $cutoff)
            ->delete();

        $this->info("Pruned {$deleted} rider location record(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
