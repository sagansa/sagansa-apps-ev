<?php

namespace App\Console\Commands;

use App\Services\AristaSyncService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Ingest snapshot fetch Arista Power → arista_points + hydrate kanonik
 * (source='arista'). Jalur CLI manual — jalur otomatis memakai endpoint
 * /api/v1/internal/spklu/arista-import yang memanggil service yang sama.
 *
 * Replace-semantics: titik yang hilang dari snapshot dihapus; sanity gate
 * 80% menolak penurunan drastis.
 */
class SyncAristaPoints extends Command
{
    protected $signature = 'spklu:sync-arista
                            {file? : Path snapshot (default: ../data/spklu_points_arista.json)}';

    protected $description = 'Import snapshot fetch Arista Power ke arista_points + hydrate charging_stations (source=arista)';

    public function handle(AristaSyncService $service): int
    {
        $filePath = $this->argument('file')
            ?? base_path('../data/spklu_points_arista.json');

        if (! file_exists($filePath)) {
            $this->error("File tidak ditemukan: {$filePath}");

            return Command::FAILURE;
        }

        $snapshot = json_decode((string) file_get_contents($filePath), true);
        if (! is_array($snapshot)) {
            $this->error('JSON tidak valid.');

            return Command::FAILURE;
        }

        $this->info("Meng-ingest snapshot Arista Power (Astra): {$filePath}");

        try {
            $summary = $service->sync($snapshot);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->error("{$field}: ".implode('; ', $messages));
            }

            return Command::FAILURE;
        }

        $this->newLine();
        $this->info('Sync Arista Power selesai!');
        $this->table(
            ['Keterangan', 'Nilai'],
            [
                ['Import — baru', $summary['import']['imported']],
                ['Import — update', $summary['import']['updated']],
                ['Import — dihapus (hilang dari snapshot)', $summary['import']['pruned']],
                ['Hydrate — dibuat', $summary['hydrate']['created']],
                ['Hydrate — diupdate', $summary['hydrate']['updated']],
                ['Hydrate — tidak berubah', $summary['hydrate']['unchanged']],
                ['Hydrate — skipped', $summary['hydrate']['skipped']],
                ['Hydrate — di-prune (stale)', $summary['hydrate']['pruned']],
            ]
        );

        return Command::SUCCESS;
    }
}
