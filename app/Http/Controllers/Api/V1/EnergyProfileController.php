<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\UserEnergyProfile;
use App\Services\PlnTariffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Golongan PLN + PPJ user. Diisi sekali; dipakai server untuk menghitung biaya
 * sesi home yang struknya hanya memuat kWh (tanpa nominal).
 */
class EnergyProfileController extends Controller
{
    /** 503 (bukan 500) bila migrasi belum dijalankan — deploy-before-migrate aman. */
    private function migrationRequired(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Profil energi belum tersedia. Jalankan migrasi database.',
        ], 503);
    }

    public function __construct(private readonly PlnTariffService $tariffs) {}

    public function show(): JsonResponse
    {
        if (! UserEnergyProfile::tableExists()) {
            return $this->migrationRequired();
        }

        $profile = UserEnergyProfile::forUser(Auth::id());

        return response()->json([
            'success' => true,
            'data' => [
                'default_tariff_id' => $profile?->default_tariff_id,
                'ppj_rate' => $profile?->ppj_rate,
                // `users` tidak menyimpan kota; saran PPJ default 8% sampai
                // kota lokasi rumah user diketahui dari charger_location.
                'ppj_suggested' => $this->tariffs->suggestPpj(null),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        if (! UserEnergyProfile::tableExists()) {
            return $this->migrationRequired();
        }

        $validated = $request->validate([
            'default_tariff_id' => 'required|string|max:100',
            'ppj_rate' => 'nullable|numeric|min:0|max:0.5',
        ]);

        if ($this->tariffs->find($validated['default_tariff_id']) === null) {
            return response()->json([
                'success' => false,
                'message' => 'Golongan PLN tidak dikenal.',
            ], 422);
        }

        $profile = UserEnergyProfile::updateOrCreate(
            ['user_id' => Auth::id()],
            [
                'default_tariff_id' => $validated['default_tariff_id'],
                'ppj_rate' => $validated['ppj_rate'] ?? $this->tariffs->suggestPpj(null),
            ]
        );

        return response()->json([
            'success' => true,
            'data' => [
                'default_tariff_id' => $profile->default_tariff_id,
                'ppj_rate' => $profile->ppj_rate,
                'ppj_suggested' => $this->tariffs->suggestPpj(null),
            ],
        ]);
    }
}
