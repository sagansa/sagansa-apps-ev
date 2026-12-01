<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChargingStation;
use App\Models\OperatorDataDisetujui;
use App\Models\PlnSpluOperatorMatch;
use App\Models\PlnSpluPoint;
use App\Models\Provider;
use App\Models\ProviderAlias;
use App\Services\CanonicalStationHydrateService;
use App\Services\PlnSpluMasterMatchService;
use App\Services\PlnSpluOperatorMatchService;
use App\Services\PlnSpluSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Kurasi pln_splu PER PROVIDER (REVISI spec 2026-12-01): perbaikan manual
 * operator UNKNOWN, daftar titik untuk panel Mission Control, dan toggle
 * approval per operator (menentukan serving via SpkluServing). Endpoint
 * approve/reject per titik DIHAPUS — status_persetujuan bukan lagi syarat
 * serving. Auth = bearer SPKLU_INGEST_TOKEN (pola InternalSpkluIngestController).
 *
 * Task B (approval-gated + alias): operator-approve = SATU PINTU lahirnya
 * Provider baru (hydration pln_splu tidak lagi auto-create); alias
 * penyamaan ejaan dipakai grouping operator-data, approve (approve alias =
 * approve provider kanonik), dan endpoint operator-alias (upsert alias +
 * pemicu re-hydrate canonical).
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
            ->when($request->boolean('unknown'), fn ($qq) => $qq->where(function ($w) {
                // Operator efektif = UNKNOWN: operator raw kosong/UNKNOWN dan
                // tidak ada perbaikan manual (antrean perbaikan kurasi).
                $w->where(function ($manual) {
                    $manual->whereNull('operator_manual')->orWhere('operator_manual', '');
                })->where(function ($raw) {
                    $raw->whereNull('operator')->orWhere('operator', '')->orWhere('operator', 'UNKNOWN');
                });
            }))
            ->when($request->filled('q'), fn ($qq) => $qq->where(function ($w) use ($request) {
                $kata = '%'.(string) $request->string('q').'%';
                $w->where('nama', 'like', $kata)->orWhere('alamat', 'like', $kata);
            }))
            ->orderBy('external_id');

        // per_page bisa diminta panel (maks 100) — antrean UNKNOWN diambil
        // utuh dalam satu halaman tanpa kontrol paginasi di UI.
        $perPage = min(100, max(1, (int) $request->input('per_page', 15)));
        $halaman = $query->paginate($perPage);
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
            'per_page' => $perPage,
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

        // Task B: alias penyamaan ejaan — varian ter-grouping ke nama resmi
        // WALAU canonical belum re-hydrate (angka panel = tampilan akhir).
        $petaAlias = ProviderAlias::petaAlias();
        $native = $this->terapkanAliasKeJumlah($native, $petaAlias);
        $match = $this->terapkanAliasKeJumlah($match, $petaAlias);
        $plnSplu = $this->terapkanAliasKeJumlah($plnSplu, $petaAlias);

        // Jejak penggabungan (alias visibility): daftar nama alias yang
        // menunjuk ke tiap provider — HANYA field tambahan di tiap baris,
        // tidak mengubah hitungan apa pun di atas. Provider yang baru
        // di-approve tapi canonical-nya masih menyebut alias tetap muncul:
        // kunci daftar operator = union operator counting ∪ provider_name
        // dari provider_aliases (baris alias-only → semua titik 0).
        // Kunci lowercase-trim agar lookup konsisten dengan petaAlias.
        $aliasPerProvider = [];
        $providerDariAlias = collect();
        if (Schema::connection('ev')->hasTable('provider_aliases')) {
            foreach (ProviderAlias::query()->get(['alias', 'provider_name']) as $barisAlias) {
                $kunci = mb_strtolower(trim((string) $barisAlias->provider_name));
                $alias = trim((string) $barisAlias->alias);
                if ($kunci === '' || $alias === '') {
                    continue;
                }
                $aliasPerProvider[$kunci][] = $alias;
                $providerDariAlias->push(trim((string) $barisAlias->provider_name));
            }
            // Urut abjad per provider supaya tampilan chip stabil.
            $aliasPerProvider = array_map(
                fn (array $daftar) => array_values(array_unique($daftar)),
                $aliasPerProvider,
            );
            foreach ($aliasPerProvider as &$daftar) {
                sort($daftar, SORT_STRING | SORT_FLAG_CASE);
            }
            unset($daftar);
        }

        $operator = collect($native->keys())
            ->merge($match->keys())
            ->merge($plnSplu->keys())
            ->merge($providerDariAlias)
            ->map(fn ($op) => trim((string) $op))
            ->filter(fn ($op) => $op !== '')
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
                'alias' => $aliasPerProvider[mb_strtolower($op)] ?? [],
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

        // Task B: operator yang dikirim bisa jadi ALIAS — approve menunjuk
        // provider KANONIK (nama resmi), bukan ejaan variannya.
        $operator = ProviderAlias::resolveName(ProviderAlias::petaAlias(), $operator);
        if (mb_strtoupper($operator) === 'UNKNOWN') {
            throw ValidationException::withMessages([
                'operator' => 'provider UNKNOWN tidak dapat disetujui — perbaiki titiknya via set-operator dahulu.',
            ]);
        }

        // Approval-gated (Task B): provider baru HANYA lahir di sini —
        // hydration pln_splu tidak lagi auto-create. Tanpa ini /providers
        // tidak pernah menampilkan provider baru (count via provider_id).
        Provider::firstOrCreate(['name' => $operator], ['status' => 1]);

        OperatorDataDisetujui::updateOrCreate(
            ['operator_name' => $operator],
            ['disetujui_pada' => now()],
        );

        // Follow-up Task B: provider baru saja lahir — hydrate ulang canonical
        // agar baris pln_splu providernya LANGSUNG dapat provider_id (sama
        // seperti pemicu re-hydrate di operator-alias); /providers konsisten
        // tanpa menunggu siklus hydration berikutnya.
        $hydrate = app(PlnSpluSyncService::class)->hydrateCanonical();

        return response()->json([
            'status' => 'ok', 'operator' => $operator, 'disetujui' => true, 'hydrate' => $hydrate,
        ]);
    }

    /**
     * Task B: daftarkan/perbarui alias penyamaan ejaan provider
     * (`alias` = ejaan varian → `operator` = nama resmi), lalu re-hydrate
     * canonical pln_splu agar baris terlanjur bernama lama ikut pindah ke
     * nama resmi (provider_name = kolom gate serving).
     */
    public function operatorAlias(Request $request): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        $alias = trim((string) $request->input('alias'));
        $operator = trim((string) $request->input('operator'));
        if ($alias === '' || $operator === '') {
            throw ValidationException::withMessages([
                'alias' => 'alias wajib diisi.', 'operator' => 'operator wajib diisi.',
            ]);
        }

        // Guard UNKNOWN (presedensi 800ba2c): alias dari/ke UNKNOWN akan
        // mass-rename semua titik tanpa operator ke satu provider saat
        // approve — larang di pintu alias.
        foreach ([$alias, $operator] as $nilai) {
            if (mb_strtoupper($nilai) === 'UNKNOWN') {
                throw ValidationException::withMessages([
                    'alias' => 'UNKNOWN tidak boleh dipakai sebagai alias/operator — perbaiki titiknya via set-operator dahulu.',
                    'operator' => 'UNKNOWN tidak boleh dipakai sebagai alias/operator — perbaiki titiknya via set-operator dahulu.',
                ]);
            }
        }

        ProviderAlias::updateOrCreate(
            ['alias' => $alias],
            ['provider_name' => $operator],
        );

        $hydrate = app(PlnSpluSyncService::class)->hydrateCanonical();

        return response()->json([
            'status' => 'ok', 'alias' => $alias, 'operator' => $operator, 'hydrate' => $hydrate,
        ]);
    }

    /**
     * Gabungkan jumlah per operator ejaan varian ke nama resminya (peta
     * alias lowercase-trim — lookup case-insensitive).
     *
     * @param  Collection<string, int|string>  $jumlahPerOperator
     * @param  array<string, string>  $petaAlias
     * @return Collection<string, int>
     */
    private function terapkanAliasKeJumlah(Collection $jumlahPerOperator, array $petaAlias): Collection
    {
        $gabungan = [];

        foreach ($jumlahPerOperator as $operator => $jumlah) {
            $resmi = ProviderAlias::resolveName($petaAlias, (string) $operator);
            $gabungan[$resmi] = ($gabungan[$resmi] ?? 0) + (int) $jumlah;
        }

        return collect($gabungan);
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

    /**
     * Task E (Revisi 2): pemicu internal match-master — rebuild penuh
     * PlnSpluMasterMatch (pln ↔ pln_splu) tanpa SSH. Parameter radius_m /
     * sim_pct opsional, default mengikuti default service.
     */
    public function matchMaster(Request $request): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        [$radius, $sim] = $this->validasiParamMatch($request);

        $stats = app(PlnSpluMasterMatchService::class)->match($radius, $sim);

        return response()->json(['status' => 'ok', 'match_master' => $stats]);
    }

    /**
     * Task E (Revisi 2): pemicu internal match-operator — rebuild penuh
     * PlnSpluOperatorMatch (fetch ↔ pln_splu) tanpa SSH.
     */
    public function matchOperator(Request $request): JsonResponse
    {
        if (($gagal = $this->autorisasi($request)) !== null) {
            return $gagal;
        }

        [$radius, $sim] = $this->validasiParamMatch($request);

        $stats = app(PlnSpluOperatorMatchService::class)->match($radius, $sim);

        return response()->json(['status' => 'ok', 'match_operator' => $stats]);
    }

    /**
     * Validasi rentang radius_m / sim_pct untuk endpoint match: cast (int)
     * tanpa guard membuat input garbage diam-diam jadi 0 (radius 0 = tak
     * ada yang match, sim 0 = SEMUA dalam radius match) — ditolak di pintu
     * (422, pola ValidationException method lain).
     *
     * @return array{0: int, 1: int} [radiusM, simPct]
     */
    private function validasiParamMatch(Request $request): array
    {
        $radius = (int) $request->input('radius_m', 150);
        $sim = (int) $request->input('sim_pct', 85);

        if ($radius < 1 || $radius > 5000 || $sim < 1 || $sim > 100) {
            throw ValidationException::withMessages([
                'radius_m' => 'radius_m harus 1–5000.',
                'sim_pct' => 'sim_pct harus 1–100.',
            ]);
        }

        return [$radius, $sim];
    }
}
