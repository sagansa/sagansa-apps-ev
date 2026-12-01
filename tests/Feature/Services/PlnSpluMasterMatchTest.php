<?php

namespace Tests\Feature\Services;

use App\Models\ChargingStation;
use App\Models\PlnSpluMasterMatch;
use App\Models\PlnSpluPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Warisan label master (Task A, kurasi 2026-12-01): canonical pln (master
 * CSV — kategori_tol/kategori_lokasi/provinsi terisi) di-match ke canonical
 * pln_splu (haversine + similar_text), lalu hydration mewariskan label itu.
 * Tanpa match → heuristik rest-area dari nama/alamat.
 */
class PlnSpluMasterMatchTest extends TestCase
{
    use RefreshDatabase;

    private function master(string $sid, string $nama, float $lat = -6.2): ChargingStation
    {
        return ChargingStation::create([
            'source' => 'pln', 'source_station_id' => $sid, 'nama_lokasi' => $nama,
            'latitude' => $lat, 'longitude' => 106.8, 'country_code' => 'ID',
            'kategori_tol' => 'TOL', 'kategori_lokasi' => 'Rest Area',
            'provinsi' => 'Jawa Barat', 'kabupaten_kota' => 'Kab. Bogor',
        ]);
    }

    private function splu(string $sid, string $nama, float $lat = -6.2): ChargingStation
    {
        return ChargingStation::create([
            'source' => 'pln_splu', 'source_station_id' => $sid, 'nama_lokasi' => $nama,
            'latitude' => $lat, 'longitude' => 106.8, 'country_code' => 'ID',
        ]);
    }

    private function titik(string $id, string $nama, float $lat = -6.2, string $alamat = 'Jl. Desa Sukaraja No. 1'): PlnSpluPoint
    {
        return PlnSpluPoint::create([
            'external_id' => $id, 'nama' => $nama,
            'alamat' => $alamat, 'latitude' => $lat,
            'longitude' => 106.8, 'operator' => 'PLN', 'status' => 'Dalam Layanan',
            'jumlah_poin' => 1,
            'konektor' => [['nama' => 'DC CCS2', 'daya_kw' => 50, 'jumlah' => 2, 'status' => 'available']],
            'raw_payload' => ['external_id' => $id], 'diambil_pada' => now(),
        ]);
    }

    // ─── Service match ──────────────────────────────────────────────────────

    public function test_match_master_dalam_radius_dan_nama_mirip(): void
    {
        $m = $this->master('M1', 'SPKLU Sukaraja Permai');
        $this->splu('70001', 'SPKLU Sukaraja Permai 2', -6.2001); // ~11 m

        $stats = app(\App\Services\PlnSpluMasterMatchService::class)->match();

        $this->assertSame(1, $stats['matched']);
        $this->assertSame(1, $stats['masters']);
        $row = PlnSpluMasterMatch::where('pln_splu_external_id', '70001')->first();
        $this->assertNotNull($row);
        $this->assertSame($m->id, $row->master_station_id);
        $this->assertTrue($row->distance_m <= 150);
    }

    public function test_tidak_match_bila_jarak_jauh(): void
    {
        $this->master('M2', 'SPKLU Jauh Sekali', -7.0);
        $this->splu('70002', 'SPKLU Jauh Sekali');

        $stats = app(\App\Services\PlnSpluMasterMatchService::class)->match();

        $this->assertSame(0, $stats['matched']);
        $this->assertSame(0, PlnSpluMasterMatch::count());
    }

    public function test_tidak_match_bila_nama_beda(): void
    {
        // Radius pas (±11 m) tapi nama mirip di bawah ambang.
        $this->master('M3', 'SPKLU Stasiun Gambir Utara');
        $this->splu('70003', 'SPKLU Minimart Melati Indah', -6.2001);

        $stats = app(\App\Services\PlnSpluMasterMatchService::class)->match();

        $this->assertSame(0, $stats['matched']);
        $this->assertSame(0, PlnSpluMasterMatch::count());
    }

    public function test_satu_splu_hanya_master_terbaik(): void
    {
        $this->master('M4', 'SPKLU Sukaraja Permai');                              // ~11 m
        $dekat = $this->master('M5', 'SPKLU Sukaraja Permai', -6.20005);           // ~5 m

        $this->splu('70004', 'SPKLU Sukaraja Permai', -6.2001);

        $stats = app(\App\Services\PlnSpluMasterMatchService::class)->match();

        $this->assertSame(1, $stats['matched']);
        $this->assertSame(1, $stats['masters']);
        $this->assertSame(
            $dekat->id,
            PlnSpluMasterMatch::where('pln_splu_external_id', '70004')->first()->master_station_id
        );
    }

    public function test_match_idempoten_setelah_rebuild(): void
    {
        $this->master('M6', 'SPKLU Sukaraja Permai');
        $this->splu('70005', 'SPKLU Sukaraja Permai', -6.2001);

        $service = app(\App\Services\PlnSpluMasterMatchService::class);
        $service->match();
        $stats = $service->match();

        $this->assertSame(1, $stats['matched']);
        $this->assertSame(1, PlnSpluMasterMatch::count());
    }

    // ─── Hydration warisan ──────────────────────────────────────────────────

    public function test_hydration_mewarisi_kategori_dan_provinsi_dari_master(): void
    {
        // Alur riil: hydrate dulu (buat canonical pln_splu) → match →
        // re-hydrate (warisan ditulis, change-aware upsert).
        // Nama tanpa pola rest-area agar TOL benar-benar hasil warisan.
        $this->master('M7', 'SPKLU Sukaraja Permai');
        $this->titik('70006', 'SPKLU Sukaraja Permai');

        $hydrate = fn () => app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $hydrate();
        app(\App\Services\PlnSpluMasterMatchService::class)->match();
        $hydrate();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '70006')->first();
        $this->assertSame('TOL', $st->kategori_tol);
        $this->assertSame('Rest Area', $st->kategori_lokasi);
        $this->assertSame('Jawa Barat', $st->provinsi);
        $this->assertSame('Kab. Bogor', $st->kabupaten_kota);
    }

    public function test_hydration_rehydrate_menulis_warisan_ke_canonical_yang_ada(): void
    {
        $this->titik('70007', 'SPKLU Sukaraja Permai');
        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();
        $sebelum = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '70007')->first();
        $this->assertNull($sebelum->kategori_tol);

        $this->master('M8', 'SPKLU Sukaraja Permai');
        app(\App\Services\PlnSpluMasterMatchService::class)->match();
        $stats = app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $this->assertSame(1, $stats['updated']);
        $st = $sebelum->refresh();
        $this->assertSame('TOL', $st->kategori_tol);
        $this->assertSame('Jawa Barat', $st->provinsi);
    }

    public function test_heuristik_tol_tanpa_match(): void
    {
        $this->titik('70008', 'SPKLU Rest Area KM 72', -6.25, 'Jl. Tol Cikampek');
        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '70008')->first();
        $this->assertSame('TOL', $st->kategori_tol);
        $this->assertNull($st->kategori_lokasi);
    }

    public function test_tanpa_match_tanpa_indikator_tetap_null(): void
    {
        $this->titik('70009', 'SPKLU Mall Kelapa Gading', -6.25, 'Jl. Boulevard Raya');
        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '70009')->first();
        $this->assertNull($st->kategori_tol);
        $this->assertNull($st->kategori_lokasi);
    }
}
