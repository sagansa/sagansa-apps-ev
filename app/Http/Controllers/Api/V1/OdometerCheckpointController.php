<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\OdometerCheckpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Checkpoint odometer — boleh dicatat kapan saja, terpisah dari sesi charging.
 *
 * Km pada saat charging tidak berhubungan dengan chargenya dan tidak tersedia
 * otomatis di semua kondisi. Memisahkannya membuat form sesi bisa disimpan
 * tanpa odometer, sementara analitik jarak tetap punya sumber data.
 */
class OdometerCheckpointController extends Controller
{
    /** 503 (bukan 500) bila migrasi belum dijalankan — deploy-before-migrate aman. */
    private function migrationRequired(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Checkpoint odometer belum tersedia. Jalankan migrasi database.',
        ], 503);
    }

    public function index(Request $request): JsonResponse
    {
        if (! OdometerCheckpoint::tableExists()) {
            return $this->migrationRequired();
        }

        $request->validate(['vehicle_id' => 'required|uuid']);

        $rows = OdometerCheckpoint::where('user_id', Auth::id())
            ->where('vehicle_id', $request->string('vehicle_id')->toString())
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn (OdometerCheckpoint $row) => [
                'id' => $row->id,
                'vehicle_id' => $row->vehicle_id,
                'km' => $row->km,
                'captured_at' => $row->captured_at?->toIso8601String(),
                'source' => $row->source,
                'note' => $row->note,
            ])->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! OdometerCheckpoint::tableExists()) {
            return $this->migrationRequired();
        }

        $validated = $request->validate([
            'vehicle_id' => 'required|uuid',
            'km' => 'required|numeric|min:0',
            'captured_at' => 'nullable|date',
            'source' => 'nullable|in:manual,photo,obd',
            'note' => 'nullable|string|max:255',
        ]);

        $owns = Auth::user()?->vehicles()->where('vehicles.id', $validated['vehicle_id'])->exists();
        if (! $owns) {
            return response()->json([
                'success' => false,
                'message' => 'Kendaraan tidak ditemukan.',
            ], 422);
        }

        $checkpoint = OdometerCheckpoint::create([
            'user_id' => Auth::id(),
            'vehicle_id' => $validated['vehicle_id'],
            'km' => $validated['km'],
            'captured_at' => $validated['captured_at'] ?? now(),
            'source' => $validated['source'] ?? 'manual',
            'note' => $validated['note'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $checkpoint->id,
                'vehicle_id' => $checkpoint->vehicle_id,
                'km' => $checkpoint->km,
                'captured_at' => $checkpoint->captured_at?->toIso8601String(),
                'source' => $checkpoint->source,
                'note' => $checkpoint->note,
            ],
        ], 201);
    }
}
