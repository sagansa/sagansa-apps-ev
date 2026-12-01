<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChargingStation;
use App\Models\OperatorDataDisetujui;
use App\Models\PlnSpluOperatorMatch;
use App\Models\PlnSpluPoint;
use App\Services\CanonicalStationHydrateService;
use App\Services\PlnSpluSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Kurasi titik pln_splu (spec 2026-12-01): approve/reject bulk, perbaikan
 * manual operator UNKNOWN, dan daftar pending untuk panel Mission Control.
 * Auth = bearer SPKLU_INGEST_TOKEN (pola InternalSpkluIngestController).
 */
class InternalSpkluCurationController extends Controller
{
    private function autorisasi(Request $request): ?JsonResponse
    {
        $expected = (string) config('spklu.ingest_token');
        $given = (string) $request->bearerToken();

        if ($expected === '' || ! hash_equals($expected, $given)) {
            return response()->json(['status' => 'error', 'message' => 'token ingest tidak valid'], 401);
        }

        return null;
    }

    public function pendingList(Request $request): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        $query = PlnSpluPoint::query()
            ->when($request->filled('status'), fn ($qq) => $qq->where('status_persetujuan', (string) $request->string('status')))
            ->when($request->filled('operator'), fn ($qq) => $qq->where(function ($w) use ($request) {
                $operator = (string) $request->string('operator');
                $w->where('operator', $operator)->orWhere('operator_manual', $operator);
            }))
            ->when($request->filled('q'), fn ($qq) => $qq->where(function ($w) use ($request) {
                $kata = '%'.(string) $request->string('q').'%';
                $w->where('nama', 'like', $kata)->orWhere('alamat', 'like', $kata);
            }))
            ->orderBy('external_id');

        $halaman = $query->paginate(15);
        $data = collect($halaman->items())->map(fn (PlnSpluPoint $p) => [
            'external_id' => $p->external_id,
            'nama' => $p->nama,
            'alamat' => $p->alamat,
            'operator' => $p->operator,
            'operator_efektif' => $p->operator_efektif,
            'latitude' => $p->latitude,
            'longitude' => $p->longitude,
            'status' => $p->status,
            'status_persetujuan' => $p->status_persetujuan,
            'catatan' => $p->catatan,
        ])->values();

        return response()->json([
            'status' => 'ok',
            'ringkas' => [
                'pending' => PlnSpluPoint::where('status_persetujuan', PlnSpluPoint::STATUS_PENDING)->count(),
                'approved' => PlnSpluPoint::where('status_persetujuan', PlnSpluPoint::STATUS_APPROVED)->count(),
                'rejected' => PlnSpluPoint::where('status_persetujuan', PlnSpluPoint::STATUS_REJECTED)->count(),
                'unknown' => PlnSpluPoint::where('status_persetujuan', PlnSpluPoint::STATUS_PENDING)
                    ->where(function ($q) {
                        $q->where(function ($manual) {
                            $manual->whereNull('operator_manual')->orWhere('operator_manual', '');
                        })->where(function ($raw) {
                            $raw->whereNull('operator')->orWhere('operator', '')->orWhere('operator', 'UNKNOWN');
                        });
                    })->count(),
            ],
            'data' => $data,
            'current_page' => $halaman->currentPage(),
            'last_page' => $halaman->lastPage(),
            'total' => $halaman->total(),
        ]);
    }

    public function approve(Request $request, PlnSpluSyncService $sync): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        $ids = (array) $request->input('ids', []);
        if ($ids === []) {
            throw ValidationException::withMessages(['ids' => 'ids wajib diisi.']);
        }

        PlnSpluPoint::query()->whereIn('external_id', $ids)->update([
            'status_persetujuan' => PlnSpluPoint::STATUS_APPROVED,
            'disetujui_pada' => now(),
            'disetujui_oleh' => (string) $request->input('oleh', 'mission-control'),
            'catatan' => $request->input('catatan'),
        ]);
        $hydrate = $sync->hydrateApproved();

        return response()->json(['status' => 'ok', 'approved' => count($ids), 'hydrate' => $hydrate]);
    }

    public function reject(Request $request, PlnSpluSyncService $sync): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        $ids = (array) $request->input('ids', []);
        $catatan = trim((string) $request->input('catatan'));
        if ($ids === [] || $catatan === '') {
            throw ValidationException::withMessages([
                'ids' => 'ids wajib diisi.', 'catatan' => 'catatan wajib saat reject.',
            ]);
        }

        PlnSpluPoint::query()->whereIn('external_id', $ids)->update([
            'status_persetujuan' => PlnSpluPoint::STATUS_REJECTED,
            'catatan' => $catatan,
        ]);
        $hydrate = $sync->hydrateApproved();

        return response()->json(['status' => 'ok', 'rejected' => count($ids), 'hydrate' => $hydrate]);
    }

    public function setOperator(Request $request): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        $ids = (array) $request->input('ids', []);
        $operator = trim((string) $request->input('operator'));
        if ($ids === [] || $operator === '') {
            throw ValidationException::withMessages([
                'ids' => 'ids wajib diisi.', 'operator' => 'operator wajib diisi.',
            ]);
        }

        PlnSpluPoint::query()->whereIn('external_id', $ids)->update(['operator_manual' => $operator]);

        return response()->json(['status' => 'ok', 'set_operator' => count($ids)]);
    }

    public function operatorList(Request $request): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        $ekspresi = "COALESCE(NULLIF(nama_badan_usaha,''), provider_name, 'UNKNOWN')";
        $native = ChargingStation::query()
            ->whereIn('source', CanonicalStationHydrateService::SOURCES_FETCH)
            ->selectRaw("$ekspresi AS operator, COUNT(*) AS jumlah")
            ->groupByRaw($ekspresi)
            ->pluck('jumlah', 'operator');

        $match = PlnSpluOperatorMatch::query()
            ->selectRaw('operator, COUNT(*) AS jumlah')->groupBy('operator')->pluck('jumlah', 'operator');

        $operator = collect($native->keys())->merge($match->keys())->unique()->sort()->values();
        $disetujui = OperatorDataDisetujui::query()->pluck('operator_name')->all();

        return response()->json([
            'status' => 'ok',
            'data' => $operator->map(fn ($op) => [
                'operator' => $op,
                'titik_native' => (int) ($native[$op] ?? 0),
                'match_pln_splu' => (int) ($match[$op] ?? 0),
                'disetujui' => in_array($op, $disetujui, true),
            ])->values(),
        ]);
    }

    public function operatorApprove(Request $request): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        $operator = trim((string) $request->input('operator'));
        if ($operator === '') {
            throw ValidationException::withMessages(['operator' => 'operator wajib diisi.']);
        }

        OperatorDataDisetujui::updateOrCreate(
            ['operator_name' => $operator],
            ['disetujui_pada' => now()],
        );

        return response()->json(['status' => 'ok', 'operator' => $operator, 'disetujui' => true]);
    }

    public function operatorRevoke(Request $request): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        $operator = trim((string) $request->input('operator'));
        if ($operator === '') {
            throw ValidationException::withMessages(['operator' => 'operator wajib diisi.']);
        }

        OperatorDataDisetujui::where('operator_name', $operator)->delete();

        return response()->json(['status' => 'ok', 'operator' => $operator, 'disetujui' => false]);
    }
}
