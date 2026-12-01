<?php

namespace App\Console\Commands;

use App\Services\PlnSpluMasterMatchService;
use Illuminate\Console\Command;

class MatchPlnSpluMaster extends Command
{
    protected $signature = 'pln-splu:match-master
                            {--radius-m=150 : Radius maksimum match (meter)}
                            {--sim-pct=85 : Ambang kemiripan nama (%)}';

    protected $description = 'Match canonical pln (master) ↔ pln_splu (haversine + kemiripan nama) untuk warisan label kategori/provinsi';

    public function handle(PlnSpluMasterMatchService $service): int
    {
        $radius = (int) $this->option('radius-m');
        $sim = (int) $this->option('sim-pct');

        $stats = $service->match($radius, $sim);

        $this->table(['matched', 'masters'], [[$stats['matched'], $stats['masters']]]);

        return self::SUCCESS;
    }
}
