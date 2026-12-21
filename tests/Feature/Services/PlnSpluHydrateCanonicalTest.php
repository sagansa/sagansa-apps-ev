<?php

namespace Tests\Feature\Services;

use App\Models\ChargingStation;
use App\Models\PlnSpluPoint;
use App\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * REVISI 2026-12-01 (kurasi per provider): hydration pln_splu mengabaikan
 * status_persetujuan — SEMUA titik valid (koordinat ada) masuk canonical.
 * Filter serving terjadi per provider di SpkluServing (gate
 * operator_data_disetujui), bukan di hydration.
 */
class PlnSpluHydrateCanonicalTest extends TestCase
{
    use RefreshDatabase;

    private function buatTitik(string $id, string $status, string $operator = 'PLN'): PlnSpluPoint
    {
        return PlnSpluPoint::create([
            'external_id' => $id, 'nama' => "Titik $id",
            'alamat' => 'Jl. Hydrate No. 1', 'latitude' => -6.2 + strlen($id) * 0.001,
            'longitude' => 106.8, 'operator' => $operator, 'status' => 'Dalam Layanan',
            'status_persetujuan' => $status, 'jumlah_poin' => 1,
            'konektor' => [['nama' => 'DC CCS2', 'daya_kw' => 50, 'jumlah' => 2, 'status' => 'available']],
            'raw_payload' => ['external_id' => $id], 'diambil_pada' => now(),
        ]);
    }

    public function test_semua_status_masuk_canonical(): void
    {
        $this->buatTitik('90001', 'approved');
        $this->buatTitik('90002', 'pending');
        $this->buatTitik('90003', 'rejected');

        $stats = app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $this->assertSame(3, $stats['created']);
        $this->assertSame(3, ChargingStation::where('source', 'pln_splu')->count());
        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '90001')->first();
        $this->assertNull($st->provider_id);             // approval-gated (Task B): tanpa auto-create
        $this->assertSame('PLN', $st->provider_name);
        $this->assertSame(2, $st->total_konektor);        // dari baris konektor
    }

    public function test_operator_manual_menang_atas_raw(): void
    {
        $p = $this->buatTitik('90004', 'approved', 'UNKNOWN');
        $p->update(['operator_manual' => 'Starvo']);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '90004')->first();
        $this->assertSame('Starvo', $st->provider_name);
        $this->assertSame('Starvo', $st->nama_badan_usaha);
    }

    public function test_hydration_mengabaikan_status_persetujuan(): void
    {
        // Titik rejected pun tetap canonical — status kurasi bukan syarat
        // hydration lagi; reject/pending hanya jejak staging (provider gate
        // yang memutus serving).
        $p = $this->buatTitik('90005', 'rejected');
        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();
        $this->assertSame(1, ChargingStation::where('source', 'pln_splu')->count());

        $p->update(['status_persetujuan' => 'pending']);
        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $this->assertSame(1, ChargingStation::where('source', 'pln_splu')->count()); // tetap, tidak di-prune
    }

    /**
     * Titik dgn konektor tanpa daya (bentuk snapshot pln_splu asli: API PLN
     * hanya memberi daya di level lokasi via DAYA_SPKLU).
     */
    private function buatTitikTanpaDayaKonektor(string $id, ?int $dayaLokasi, array $konektor = [['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'available']]): PlnSpluPoint
    {
        return PlnSpluPoint::create([
            'external_id' => $id, 'nama' => "Titik $id",
            'alamat' => 'Jl. Hydrate No. 1', 'latitude' => -6.2 + strlen($id) * 0.001,
            'longitude' => 106.8, 'operator' => 'PLN', 'status' => 'Dalam Layanan',
            'status_persetujuan' => 'approved', 'jumlah_poin' => 1,
            'konektor' => $konektor,
            'raw_payload' => array_filter([
                'external_id' => $id,
                'pln_splu' => $dayaLokasi === null ? null : ['daya_kw' => $dayaLokasi],
            ]), 'diambil_pada' => now(),
        ]);
    }

    public function test_type_charge_diturunkan_dari_daya_lokasi_bila_daya_konektor_kosong(): void
    {
        // BUG filter kecepatan (2026-12-04): konektor pln_splu tanpa daya →
        // type_charge canonical NULL → SPKLU PLN lenyap dari filter mobile.
        // Daya level lokasi (raw_payload.pln_splu.daya_kw) harus jadi fallback.
        $this->buatTitikTanpaDayaKonektor('91001', 22);
        $this->buatTitikTanpaDayaKonektor('91002', 120);
        $this->buatTitikTanpaDayaKonektor('91003', 7);
        $this->buatTitikTanpaDayaKonektor('91004', 50);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $typeOf = fn (string $id) => ChargingStation::where('source', 'pln_splu')
            ->where('source_station_id', $id)->value('type_charge');

        $this->assertSame('Medium Charging', $typeOf('91001'));
        $this->assertSame('Ultra Fast Charging', $typeOf('91002'));
        $this->assertSame('Slow Charging', $typeOf('91003'));
        $this->assertSame('Fast Charging', $typeOf('91004'));
    }

    public function test_type_charge_dari_daya_lokasi_bila_tanpa_konektor(): void
    {
        $this->buatTitikTanpaDayaKonektor('91005', 50, []);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '91005')->first();
        $this->assertSame('Fast Charging', $st->type_charge);
    }

    public function test_charger_box_ikut_pakai_daya_lokasi(): void
    {
        $this->buatTitikTanpaDayaKonektor('91006', 50);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '91006')->first();
        $charger = $st->chargers()->first();
        $this->assertNotNull($charger);
        $this->assertSame('Fast Charging', $charger->type_charge);
        $this->assertSame('50 kW', $charger->watt);
    }

    public function test_type_charge_dari_kelas_nama_konektor_bila_tanpa_daya_sama_sekali(): void
    {
        // REVISI 2026-12-07 (perbaikan "tanpa-id"): tanpa daya konektor &
        // tanpa daya lokasi → tier kelas konservatif dari NAMA konektor.
        // CCS2 = DC → 'Fast Charging' (lantai kelas 25–50 kW DC), bukan NULL
        // lagi — station tidak boleh lenyap dari chip kecepatan.
        $this->buatTitikTanpaDayaKonektor('91007', null);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '91007')->first();
        $this->assertSame('Fast Charging', $st->type_charge);
    }

    public function test_type_charge_tetap_null_bila_nama_konektor_juga_tak_dikenal(): void
    {
        // Tanpa daya & nama konektor tak dikenali → tetap NULL (tidak tahu);
        // tidak ada data apa pun yang bisa menandai tier.
        $this->buatTitikTanpaDayaKonektor('91009', null, [
            ['nama' => 'Konektor Misterius', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'available'],
        ]);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '91009')->first();
        $this->assertNull($st->type_charge);
    }

    public function test_daya_konektor_aktual_menang_atas_daya_lokasi(): void
    {
        // Bila suatu saat API memberi daya per konektor, nilai aktual tetap
        // menang — fallback hanya untuk konektor tanpa daya.
        $this->buatTitikTanpaDayaKonektor('91008', 120, [
            ['nama' => 'CCS2', 'daya_kw' => 50, 'jumlah' => 1, 'status' => 'available'],
        ]);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '91008')->first();
        $this->assertSame('Fast Charging', $st->type_charge);
        $this->assertSame('50 kW', $st->chargers()->first()->watt);
    }

    public function test_ac_type_2_tidak_mewarisi_daya_dc_lokasi_tinggi(): void
    {
        // Kasus Starvo Electronic City SCBD: station punya daya lokasi 120 kW
        // dengan konektor campuran AC TYPE 2 + CCS2 (tanpa daya per plug).
        // AC TYPE 2 tidak boleh ikut terlabel Ultra Fast 120 kW.
        $this->buatTitikTanpaDayaKonektor('91010', 120, [
            ['nama' => 'AC TYPE 2', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'available'],
            ['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 2, 'status' => 'available'],
        ]);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '91010')->first();
        $this->assertSame('Ultra Fast Charging', $st->type_charge);

        $ac = $st->chargers()->where('nama', 'AC TYPE 2')->first();
        $dc = $st->chargers()->where('nama', 'CCS2')->first();
        $this->assertNotNull($ac);
        $this->assertNotNull($dc);
        $this->assertSame('Medium Charging', $ac->type_charge);
        $this->assertSame('≤22 kW AC', $ac->watt);
        $this->assertSame('Ultra Fast Charging', $dc->type_charge);
        $this->assertSame('120 kW', $dc->watt);
    }

    public function test_ac_type_2_tetap_mewarisi_daya_lokasi_ac_22kw(): void
    {
        $this->buatTitikTanpaDayaKonektor('91011', 22, [
            ['nama' => 'AC TYPE 2', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'available'],
        ]);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '91011')->first();
        $ac = $st->chargers()->first();
        $this->assertSame('Medium Charging', $ac->type_charge);
        $this->assertSame('22 kW', $ac->watt);
    }

    public function test_konektor_dc_stasiun_mixed_tidak_mewarisi_daya_ac_lokasi(): void
    {
        // Kasus SPKLU Mahkamah Konstitusi (2026-12-21): stasiun mixed AC+DC
        // dengan daya lokasi ≤22 kW (hampir pasti milik sisi AC — Charge.IN
        // tidak memberi daya per konektor, unit DC besar tak terwakili).
        // CCS2/CHAdeMO tidak boleh mewarisi daya AC lokasi → terlabel
        // "Medium (22 kW)". Tier jatuh ke kelas konservatif nama konektor:
        // DC → lantai 'Fast Charging' (25–50 kW DC), AC TYPE 2 tetap
        // mewarisi 22 kW.
        $this->buatTitikTanpaDayaKonektor('91012', 22, [
            ['nama' => 'AC TYPE 2', 'daya_kw' => null, 'jumlah' => 2, 'status' => 'charging'],
            ['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 2, 'status' => 'available'],
        ]);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '91012')->first();
        $ac = $st->chargers()->where('nama', 'AC TYPE 2')->first();
        $dc = $st->chargers()->where('nama', 'CCS2')->first();
        $this->assertNotNull($ac);
        $this->assertNotNull($dc);
        $this->assertSame('Medium Charging', $ac->type_charge);
        $this->assertSame('22 kW', $ac->watt);
        $this->assertSame('Fast Charging', $dc->type_charge);
        $this->assertSame('25–50 kW DC', $dc->watt);
        // Primary station = tier tertinggi lintas baris (konvensi existing).
        $this->assertSame('Fast Charging', $st->type_charge);
    }

    public function test_konektor_dc_stasiun_dc_only_tetap_mewarisi_daya_lokasi(): void
    {
        // Stasiun DC-only: DAYA_SPKLU merujuk satu-satunya tipe konektor —
        // warisan tetap sah (20 baris existing ter-label Medium 22 kW dgn
        // dasar ini; PLN sendiri mendaftarkan SPKLU DC 22 kW).
        $this->buatTitikTanpaDayaKonektor('91013', 22, [
            ['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 2, 'status' => 'available'],
        ]);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '91013')->first();
        $dc = $st->chargers()->first();
        $this->assertNotNull($dc);
        $this->assertSame('Medium Charging', $dc->type_charge);
        $this->assertSame('22 kW', $dc->watt);
    }

    public function test_provider_tidak_duplikat_antar_titik(): void
    {
        // Approval-gated (Task B): hydration TIDAK membuat Provider — dua
        // titik sesama 'HVT' tetap mengarah ke nama yang sama (provider_id
        // null sampai provider 'HVT' di-approve lewat operator-approve).
        $this->buatTitik('90006', 'approved', 'HVT');
        $this->buatTitik('90007', 'approved', 'HVT');

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $this->assertSame(0, Provider::count());
        $names = ChargingStation::where('source', 'pln_splu')->pluck('provider_name')->unique()->all();
        $this->assertSame(['HVT'], $names);

        // Setelah approve + re-hydrate: satu baris Provider, dua-duanya menunjuk provider_id itu.
        \App\Models\Provider::firstOrCreate(['name' => 'HVT'], ['status' => 1]);
        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $this->assertSame(1, Provider::where('name', 'HVT')->count());
        $ids = ChargingStation::where('source', 'pln_splu')->pluck('provider_id')->unique()->all();
        $this->assertSame(1, count($ids));
        $this->assertNotNull($ids[0]);
    }
}
