<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChargingStation;
use App\Models\OperatorDataDisetujui;
use App\Models\PlnSpluOperatorMatch;
use App\Models\PlnSpluPoint;
use App\Services\CanonicalStationHydrateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Kurasi pln_splu PER PROVIDER (REVISI spec 2026-12-01): perbaikan manual
 * operator UNKNOWN, daftar titik untuk panel Mission Control, dan toggle
 * approval per operator (menentukan serving via SpkluServing). Endpoint
 * approve/reject per titik DIHAPUS — status_persetujuan bukan lagi syarat
 * serving. Auth = bearer SPKLU_INGEST_TOKEN (pola InternalSpkluIngestController).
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

        // REVISI per-provider: jumlah titik pln_splu per operator — dari
        // canonical (provider_name = kolom yang di-gate serving) supaya
        // angka panel = efek serving aktual. Tanpa provider → 'UNKNOWN'.
        $ekspresiSplu = "COALESCE(NULLIF(provider_name,''), 'UNKNOWN')";
        $plnSplu = ChargingStation::query()
            ->where('source', CanonicalStationHydrateService::SOURCE_PLN_SPLU)
            ->selectRaw("$ekspresiSplu AS operator, COUNT(*) AS jumlah")
            ->groupByRaw($ekspresiSplu)
            ->pluck('jumlah', 'operator');

        $operator = collect($native->keys())
            ->merge($match->keys())
            ->merge($plnSplu->keys())
            ->unique()->sort()->values();
        $disetujui = OperatorDataDisetujui::query()->pluck('operator_name')->all();

        return response()->json([
            'status' => 'ok',
            'data' => $operator->map(fn ($op) => [
                'operator' => $op,
                'titik_native' => (int) ($native[$op] ?? 0),
                'match_pln_splu' => (int) ($match[$op] ?? 0),
                'titik_pln_splu' => (int) ($plnSplu[$op] ?? 0),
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
        if (mb_strtoupper($operator) === 'UNKNOWN') {
            throw ValidationException::withMessages([
                'operator' => 'provider UNKNOWN tidak dapat disetujui — perbaiki titiknya via set-operator dahulu.',
            ]);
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
