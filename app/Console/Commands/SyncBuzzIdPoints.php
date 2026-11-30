<?php

namespace App\Console\Commands;

use App\Services\BuzzIdSyncService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Ingest snapshot fetch Buzz ID → buzz_id_points + hydrate kanonik
 * (source='buzz_id'). Jalur CLI manual — jalur otomatis memakai endpoint
 * /api/v1/internal/spklu/buzz-id-import (storeBuzzId) yang memanggil
 * BuzzIdSyncService yang sama.
 *
 * Replace-semantics: titik yang hilang dari snapshot dihapus; sanity gate
 * 80% menolak penurunan drastis (lihat spec ingest Voltron).
 */
class SyncBuzzIdPoints extends Command
{
    protected $signature = 'spklu:sync-buzz-id
                            {file? : Path snapshot (default: ../data/spklu_points_buzz_id.json)}';

    protected $description = 'Import snapshot fetch Buzz ID ke buzz_id_points + hydrate charging_stations (source=buzz_id)';

    public function handle(BuzzIdSyncService $service): int
    {
        $filePath = $this->argument('file')
            ?? base_path('../data/spklu_points_buzz_id.json');

        if (! file_exists($filePath)) {
            $this->error("File tidak ditemukan: {$filePath}");

            return Command::FAILURE;
        }

        $snapshot = json_decode((string) file_get_contents($filePath), true);
        if (! is_array($snapshot)) {
            $this->error('JSON tidak valid.');

            return Command::FAILURE;
        }

        $this->info("Meng-ingest snapshot Buzz ID: {$filePath}");

        try {
            $summary = $service->sync($snapshot);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->error("{$field}: ".implode('; ', $messages));
            }

            return Command::FAILURE;
        }

        $this->newLine();
        $this->info('Sync Buzz ID selesai!');
        $this->table(
            ['Keterangan', 'Nilai'],
            [
                ['Import — baru', $summary['import']['imported']],
                ['Import — update', $summary['import']['updated']],
                ['Import — dihapus (hilang dari snapshot)', $summary['import']['pruned']],
                ['Hydrate — dibuat', $summary['hydrate']['created']],
                ['Hydrate — diupdate', $summary['hydrate']['updated']],
                ['Hydrate — tidak berubah', $summary['hydrate']['unchanged']],
                ['Hydrate — di-prune (stale)', $summary['hydrate']['pruned']],
            ]
        );

        return Command::SUCCESS;
    }
}
