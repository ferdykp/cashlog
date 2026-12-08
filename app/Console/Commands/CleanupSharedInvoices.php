<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupSharedInvoices extends Command
{
    protected $signature = 'share-target:cleanup';

    protected $description = 'Delete shared invoices that were never opened';

    public function handle(): int
    {
        $disk = Storage::disk('private');
        $cutoff = now()->subDay()->timestamp;
        $deleted = 0;

        foreach ($disk->files('share-target') as $path) {
            if ($disk->lastModified($path) <= $cutoff) {
                $disk->delete($path);
                $deleted++;
            }
        }

        $this->info("Deleted {$deleted} stale shared invoice(s).");

        return self::SUCCESS;
    }
}
