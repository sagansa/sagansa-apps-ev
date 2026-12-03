<?php

namespace App\Console\Commands;

use App\Support\TripPlanner;
use Illuminate\Console\Command;

/**
 * Panaskan plan koridor populer (tingkat B) — dijalankan terjadwal atau manual.
 * Plan koridor tersimpan 7 hari di cache + permanen di trip_plans (tingkat C),
 * menjadi bahan failover saat planner mati.
 */
class WarmTripCorridors extends Command
{
    protected $signature = 'planner:warm-corridors
        {--vehicle=hyundai-ioniq5-lr : typecode kendaraan}
        {--pairs= : pasangan anchor, dipisah koma (mis. "JAKARTA>BANDUNG,JAKARTA>SEMARANG")}';

    protected $description = 'Panaskan plan koridor trip planner populer (cache 7 hari + trip_plans)';

    /** Koridor default — urut prioritas trafik harian. */
    private const DEFAULT_PAIRS = [
        ['JAKARTA', 'BANDUNG'], ['BANDUNG', 'JAKARTA'],
        ['JAKARTA', 'SEMARANG'], ['SEMARANG', 'JAKARTA'],
        ['JAKARTA', 'SURABAYA'], ['SURABAYA', 'JAKARTA'],
        ['JAKARTA', 'PALEMBANG'], ['PALEMBANG', 'JAKARTA'],
        ['JAKARTA', 'PEKANBARU'], ['JAKARTA', 'BANDAR_LAMPUNG'],
        ['JAKARTA', 'YOGYAKARTA'], ['YOGYAKARTA', 'JAKARTA'],
        ['BANDUNG', 'SEMARANG'], ['SEMARANG', 'SURABAYA'],
        ['SURABAYA', 'DENPASAR'], ['JAKARTA', 'PONTIANAK'],
    ];

    public function handle(): int
    {
        $vehicle = (string) $this->option('vehicle');
        $pairsOpt = (string) $this->option('pairs');

        if ($pairsOpt !== '') {
            $pairs = [];
            foreach (explode(',', $pairsOpt) as $p) {
                $p = trim($p);
                if ($p === '') {
                    continue;
                }
                [$a, $b] = array_pad(explode('>', strtoupper($p)), 2, null);
                if ($a && $b) {
                    $pairs[] = [$a, $b];
                }
            }
        } else {
            $pairs = self::DEFAULT_PAIRS;
        }

        $ok = 0;
        foreach ($pairs as [$from, $to]) {
            $done = TripPlanner::computeCorridor($from, $to, $vehicle);
            $ok += (int) $done;
            $this->line(sprintf('%s>%s : %s', $from, $to, $done ? 'OK' : 'GAGAL'));
        }

        $this->info("Selesai: {$ok}/".count($pairs).' koridor terpanaskan (kendaraan: '.$vehicle.')');

        return $ok > 0 ? self::SUCCESS : self::FAILURE;
    }
}
