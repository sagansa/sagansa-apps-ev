<?php

namespace App\Console\Commands;

use App\Services\PlnSpluOperatorMatchService;
use Illuminate\Console\Command;

class MatchPlnSpluOperator extends Command
{
    protected $signature = 'pln-splu:match-operator
                            {--radius-m=150 : Radius maksimum match (meter)}
                            {--sim-pct=85 : Ambang kemiripan nama (%)}';

    protected $description = 'Match kembaran baris operator fetch ↔ pln_splu (haversine + kemiripan nama)';

    public function handle(PlnSpluOperatorMatchService $service): int
    {
        $radius = (int) $this->option('radius-m');
        $sim = (int) $this->option('sim-pct');

        $stats = $service->match($radius, $sim);

        $this->table(['matched', 'operators'], [[$stats['matched'], $stats['operators']]]);

        return self::SUCCESS;
    }
}
