<?php

namespace App\Console\Commands;

use App\Models\Charger;
use App\Models\ChargerLocation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Gabungkan charger ganda pada satu charging location (2026-12-15 —
 * feedback owner: "Medit 1" menampilkan "AC - Type 2 - 22kW" dua kali di
 * pemilih charger sesi). Duplikat lahir dari konversi station → location
 * yang berjalan lebih dari sekali dengan resolusi spesifikasi berbeda
 * (hasil firstOrCreate identik namun baris terpisah).
 *
 *   php artisan ev:dedupe-location-chargers --dry-run
 *   php artisan ev:dedupe-location-chargers --location=<uuid> --dry-run
 *   php artisan ev:dedupe-location-chargers                      # terapkan (backup otomatis)
 *
 * Sebelum mengubah data, semua baris charger yang tersentuh dicadangkan ke
 * storage/app/location-chargers-backup-<waktu>.json.
 */
class DedupeLocationChargers extends Command
{
    protected $signature = 'ev:dedupe-location-chargers
        {--dry-run : Tampilkan rencana tanpa mengubah data}
        {--location=* : Batasi ke charger_location id tertentu (uuid)}
        {--no-backup : Jangan menulis cadangan JSON kondisi awal}';

    protected $description = 'Gabungkan charger dengan spesifikasi identik per charging location (sesi dipindah ke charger yang dipertahankan)';

    public function handle(): int
    {
        $query = ChargerLocation::query()->with('chargers');
        $ids = array_values(array_filter((array) $this->option('location'), fn ($v) => $v !== null && $v !== ''));
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $plans = [];
        $rows = [];
        $removedTotal = 0;
        foreach ($query->get() as $location) {
            $actions = $this->planFor($location);
            if ($actions === []) {
                continue;
            }
            $plans[] = ['location' => $location, 'actions' => $actions];
            foreach ($actions as $action) {
                $removedTotal += count($action['remove_ids']);
                $rows[] = [
                    $location->name,
                    $location->id,
                    $action['keep_id'],
                    implode(', ', $action['remove_ids']),
                    $action['unit'],
                ];
            }
        }

        if ($plans === []) {
            $this->info('Tidak ada charger ganda.');
            return self::SUCCESS;
        }

        $this->table(['Nama', 'Location', 'Keep', 'Hapus', 'Unit baru'], $rows);

        if ($this->option('dry-run')) {
            $this->warn('DRY-RUN — tidak ada data yang diubah. Jalankan tanpa --dry-run untuk menerapkan.');

            return self::SUCCESS;
        }

        if (! $this->option('no-backup')) {
            $this->line('Cadangan kondisi awal: '.$this->writeBackup($plans));
        }

        $connection = (new Charger)->getConnectionName();
        DB::connection($connection)->transaction(function () use ($plans) {
            foreach ($plans as $plan) {
                foreach ($plan['actions'] as $action) {
                    // Sesi yang menunjuk charger duplikat dipindah ke charger
                    // yang dipertahankan sebelum baris duplikat dihapus.
                    DB::connection($connection)
                        ->table('charges')
                        ->whereIn('charger_id', $action['remove_ids'])
                        ->update(['charger_id' => $action['keep_id']]);
                    Charger::whereIn('id', $action['remove_ids'])->delete();
                }
            }
        });

        $this->info("Selesai — {$removedTotal} charger ganda digabungkan.");

        return self::SUCCESS;
    }

    /** Rencana merge utk satu lokasi: grup spesifikasi identik > 1 baris. */
    private function planFor(ChargerLocation $location): array
    {
        $actions = [];
        $groups = $location->chargers->groupBy(fn (Charger $c) => implode('|', [
            $c->current_charger_id,
            $c->type_charger_id,
            $c->power_charger_id,
        ]));

        foreach ($groups as $group) {
            if ($group->count() < 2) {
                continue;
            }
            // Prioritas keep: yg sudah terikat chargerbox station (identitas
            // box), lalu id terkecil (paling awal dibuat).
            $keep = $group->sort(fn (Charger $a, Charger $b) => [
                filled($a->station_chargerbox_id) ? 0 : 1,
                (string) $a->id,
            ] <=> [
                filled($b->station_chargerbox_id) ? 0 : 1,
                (string) $b->id,
            ])->first();

            $removed = $group->reject(fn (Charger $c) => $c->id === $keep->id)->values();

            $actions[] = [
                'keep_id' => $keep->id,
                'remove_ids' => $removed->pluck('id')->all(),
                'unit' => (int) $group->sum('unit'),
                'keep_raw' => $keep->getAttributes(),
                'remove_raw' => $removed->map(fn (Charger $c) => $c->getAttributes())->all(),
            ];
        }

        return $actions;
    }

    /** Cadangkan kondisi awal sebelum perubahan (destructive). */
    private function writeBackup(array $plans): string
    {
        $payload = [];
        foreach ($plans as $plan) {
            foreach ($plan['actions'] as $action) {
                $payload[] = [
                    'location_id' => $plan['location']->id,
                    'location_name' => $plan['location']->name,
                    'keep' => $action['keep_raw'],
                    'removed' => $action['remove_raw'],
                ];
            }
        }

        $path = 'location-chargers-backup-'.now()->format('Y-m-d-His').'.json';
        Storage::disk('local')->put($path, json_encode([
            'kind' => 'location-chargers-backup',
            'created_at' => now()->toIso8601String(),
            'groups' => $payload,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return Storage::disk('local')->path($path);
    }
}
