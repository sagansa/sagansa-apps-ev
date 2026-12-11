<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Port server-side dari `ChargingCostCalculator.computeHomeCost` (KMP).
 *
 * Kenapa diduplikasi: client memakai kalkulator untuk pratinjau langsung di
 * form, sementara server menyimpan angka final. Keduanya dijaga sepadan oleh
 * fixture bersama `docs/fixtures/pln_cost_cases.json` yang dibaca dua test
 * suite — tanpa itu form bisa menampilkan Rp63.000 sementara server menyimpan
 * Rp61.500.
 *
 * Urutan pajak mengikuti kalkulator client: PPJ atas dasar energi, PPN atas
 * (energi + PPJ), diskon dipotong SETELAH pajak. Asumsi urutan pajak PLN
 * didokumentasikan di rincian UI.
 */
class PlnTariffService
{
    public function tariffs(): array
    {
        return config('pln_tariff.golongan', []);
    }

    public function find(string $id): ?array
    {
        foreach ($this->tariffs() as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    public function suggestPpj(?string $city): float
    {
        $needle = strtolower($city ?? '');
        foreach (config('pln_tariff.ppj.jakarta_keywords', []) as $keyword) {
            if (str_contains($needle, $keyword)) {
                return (float) config('pln_tariff.ppj.jakarta_rate', 0.024);
            }
        }

        return (float) config('pln_tariff.ppj.default_rate', 0.08);
    }

    /**
     * @return array{base_cost: float, street_lighting_tax: float, value_added_tax: float, admin_cost: float, discount_amount: float, total_cost: float}
     */
    public function computeHomeCost(
        float $kwh,
        float $tariffPerKwh,
        float $ppjRate,
        float $ppnRate,
        float $adminCost,
        float $discountAmount = 0.0
    ): array {
        $kwh = max(0.0, $kwh);
        $tariff = max(0.0, $tariffPerKwh);
        $ppjRate = max(0.0, $ppjRate);
        $ppnRate = max(0.0, $ppnRate);
        $admin = max(0.0, $adminCost);
        $discount = max(0.0, $discountAmount);

        $base = $kwh * $tariff;
        $ppj = $base * $ppjRate;
        $ppn = ($base + $ppj) * $ppnRate;
        $total = max($base + $ppj + $ppn + $admin - $discount, 0.0);

        return [
            'base_cost' => $base,
            'street_lighting_tax' => $ppj,
            'value_added_tax' => $ppn,
            'admin_cost' => $admin,
            'discount_amount' => $discount,
            'total_cost' => $total,
        ];
    }

    /**
     * Perkiraan diskon home charging untuk satu sesi.
     *
     * Prorata menurut waktu mengasumsikan daya konstan; charging AC melambat di
     * akhir (taper). Karena itu hasilnya dilaporkan sebagai perkiraan
     * (`cost_source = computed`) dan tidak boleh disajikan sebagai angka pasti.
     */
    public function discountAmount(float $kwh, float $tariffPerKwh, ?Carbon $start, ?Carbon $end): float
    {
        if ($kwh <= 0 || $start === null || $end === null) {
            return 0.0;
        }

        $tz = config('pln_tariff.discount.timezone', 'Asia/Jakarta');
        $s = $start->copy()->setTimezone($tz);
        $e = $end->copy()->setTimezone($tz);

        if ($e->lessThanOrEqualTo($s)) {
            return 0.0;
        }

        $totalSeconds = $e->getTimestamp() - $s->getTimestamp();
        if ($totalSeconds <= 0) {
            return 0.0;
        }

        $windowSeconds = $this->secondsInDiscountWindow($s, $e);
        $fraction = min(1.0, $windowSeconds / $totalSeconds);
        $discountedKwh = $kwh * $fraction;
        $rate = (float) config('pln_tariff.discount.rate', 0.30);

        return round($discountedKwh * max(0.0, $tariffPerKwh) * $rate, 2);
    }

    /** Detik irisan sesi dengan jendela diskon (jendela melewati tengah malam). */
    private function secondsInDiscountWindow(Carbon $s, Carbon $e): int
    {
        [$startH, $startM] = array_map('intval', explode(':', (string) config('pln_tariff.discount.window_start', '22:00')));
        [$endH, $endM] = array_map('intval', explode(':', (string) config('pln_tariff.discount.window_end', '05:00')));

        $cursor = $s->copy()->startOfDay();
        $lastDay = $e->copy()->startOfDay();
        $seconds = 0;

        while ($cursor->lessThanOrEqualTo($lastDay)) {
            $windowStart = $cursor->copy()->setTime($startH, $startM, 0);
            $windowEnd = $cursor->copy()->addDay()->setTime($endH, $endM, 0);

            $from = max($s->getTimestamp(), $windowStart->getTimestamp());
            $to = min($e->getTimestamp(), $windowEnd->getTimestamp());

            if ($to > $from) {
                $seconds += $to - $from;
            }

            $cursor->addDay();
        }

        return $seconds;
    }
}
