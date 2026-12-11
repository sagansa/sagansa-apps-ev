<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\UserEnergyProfile;
use Illuminate\Support\Carbon;

/**
 * Menghitung biaya sesi home charging dari kWh + golongan PLN.
 *
 * Syarat (semua harus terpenuhi):
 *  - `total_cost` dari user kosong — angka user tidak pernah ditimpa;
 *  - `kwh` tersedia;
 *  - sesi benar-benar home charging (`location_on = 2`), BUKAN sekadar
 *    "bukan SPKLU". Lokasi custom non-rumah (kantor/mal) sering gratis atau
 *    bertarif lain, jadi menghitungnya dengan tarif rumah tangga akan salah;
 *  - `tariff_id` resolvable dari request atau profil user.
 *
 * Diskon 22:00-05:00 ikut dihitung dan ditandai sebagai perkiraan
 * (`cost_source = computed`), karena prorata waktu mengasumsikan daya konstan.
 */
class HomeChargingCostService
{
    public function __construct(private readonly PlnTariffService $tariffs) {}

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $window  `start_at`/`end_at` mentah untuk hitung diskon (tidak disimpan)
     * @return array<string, mixed>
     */
    public function apply(array $validated, ?Charge $existing = null, array $window = []): array
    {
        // Angka user selalu menang. Bila user mengisi nominal, sumbernya struk.
        if (! empty($validated['total_cost'])) {
            $validated['cost_source'] = $validated['cost_source'] ?? 'receipt';

            return $validated;
        }

        // User menandai sesi gratis — jangan dihitung walau total_cost = 0.
        if (($validated['cost_source'] ?? null) === 'free') {
            return $validated;
        }

        // Biaya lama yang sudah tersimpan tidak dihitung ulang diam-diam.
        if ($existing !== null && ! empty($existing->total_cost)) {
            return $validated;
        }

        // Sesi lama yang ditandai gratis juga tidak boleh berubah jadi computed.
        if ($existing !== null && $existing->cost_source === 'free' && empty($validated['total_cost'])) {
            return $validated;
        }

        $kwh = $validated['kwh'] ?? $validated['kWh'] ?? null;
        if ($kwh === null || (float) $kwh <= 0) {
            return $validated;
        }

        $locationId = $validated['charger_location_id']
            ?? $existing?->charger_location_id;

        if (! $this->isHomeLocation($locationId)) {
            return $validated;
        }

        $userId = (int) ($validated['user_id'] ?? $existing?->user_id);

        // Sumber tarif HANYA profil user. `tariff_id` dari request sengaja
        // DIABAIKAN sebagai pemicu: profil yang terisi adalah sinyal opt-in
        // eksplisit, sedangkan request bisa datang dari client lama.
        $profile = UserEnergyProfile::forUser($userId);
        if ($profile === null || ! $profile->default_tariff_id) {
            return $validated;
        }

        $tariff = $this->tariffs->find((string) $profile->default_tariff_id);
        if ($tariff === null) {
            return $validated;
        }
        $start = $window['start_at'] ?? null;
        $end = $window['end_at'] ?? null;

        $discount = 0.0;
        if ($start && $end) {
            $discount = $this->tariffs->discountAmount(
                (float) $kwh,
                (float) $tariff['tariff_per_kwh'],
                Carbon::parse($start),
                Carbon::parse($end),
            );
        }

        $breakdown = $this->tariffs->computeHomeCost(
            (float) $kwh,
            (float) $tariff['tariff_per_kwh'],
            (float) ($profile?->ppj_rate ?? 0.0),
            (float) $tariff['ppn_rate'],
            0.0,
            $discount,
        );

        return array_merge($validated, [
            'tariff_id' => $tariff['id'],
            'street_lighting_tax' => round($breakdown['street_lighting_tax'], 2),
            'value_added_tax' => round($breakdown['value_added_tax'], 2),
            'admin_cost' => round($breakdown['admin_cost'], 2),
            'discount_amount' => round($breakdown['discount_amount'], 2),
            'total_cost' => (int) round($breakdown['total_cost']),
            'cost_source' => 'computed',
        ]);
    }

    private function isHomeLocation(?string $locationId): bool
    {
        if (! $locationId) {
            return false;
        }

        return \App\Models\ChargerLocation::whereKey($locationId)
            ->where('location_on', 2)
            ->exists();
    }
}
