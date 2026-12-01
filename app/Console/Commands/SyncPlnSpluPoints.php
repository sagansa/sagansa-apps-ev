<?php

namespace App\Console\Commands;

use App\Services\PlnSpluSyncService;
use Illuminate\Console\Command;

class SyncPlnSpluPoints extends Command
{
    protected $signature = 'spklu:sync-pln-splu {file? : Path snapshot JSON (default ../data/spklu_points_pln_splu.json)}';

    protected $description = 'Import snapshot pln_splu ke staging ber-approval (tanpa prune)';

    public function handle(PlnSpluSyncService $service): int
    {
        $path = $this->argument('file') ?: base_path('../data/spklu_points_pln_splu.json');

        if (! is_file($path)) {
            $this->error("snapshot tidak ditemukan: $path");

            return self::FAILURE;
        }

        $snapshot = json_decode((string) file_get_contents($path), true);
        if (! is_array($snapshot)) {
            $this->error('snapshot bukan JSON valid');

            return self::FAILURE;
        }

        $stats = $service->sync($snapshot);
        $this->table(['imported', 'updated', 'jumlah', 'baseline'], [
            [$stats['import']['imported'], $stats['import']['updated'], $stats['import']['jumlah'], $stats['import']['baseline']],
        ]);

        return self::SUCCESS;
    }
}
