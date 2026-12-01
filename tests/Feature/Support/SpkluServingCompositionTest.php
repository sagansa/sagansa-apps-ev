<?php

namespace Tests\Feature\Support;

use App\Models\ChargingStation;
use App\Models\OperatorDataDisetujui;
use App\Models\PlnSpluOperatorMatch;
use App\Support\SpkluServing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Komposisi serving + GATE PER PROVIDER (REVISI 2026-12-01): baris source
 * pln_splu + fetch hanya dilayani bila provider_name-nya ada di
 * operator_data_disetujui. Master legacy source='pln' exempt dari gate.
 * Belum ada provider disetujui → pln_splu + fetch disembunyikan seluruhnya
 * (curation-first). Kembaran pln_splu ter-match ke operator ter-approve
 * tetap di-exclude (dedup, baris fetch menang).
 */
class SpkluServingCompositionTest extends TestCase
{
    use RefreshDatabase;

    private function station(string $source, string $nama, array $overrides = []): ChargingStation
    {
        return ChargingStation::create(array_merge([
            'source' => $source,
            'source_station_id' => uniqid(),
            'nama_lokasi' => $nama,
            'latitude' => -6.2,
            'longitude' => 106.8,
            'availability_level' => 'unknown',
        ], $overrides));
    }

    private function setujui(string $operator): void
    {
        OperatorDataDisetujui::create(['operator_name' => $operator, 'disetujui_pada' => now()]);
    }

    public function test_slice_voltron_disembunyikan_dan_titik_fetch_tampil(): void
    {
        $this->setujui('Voltron');
        $this->station('pln', '(VOLTRON) Suvarna Golf Club');
        $this->station('pln', '(VOLTRON) Sequis Tower');
        $plnLain = $this->station('pln', 'SPKLU PLN UID Jakarta');
        $voltron = $this->station('voltron', 'BYD Haka Auto Balikpapan', [
            'source_station_id' => 500138, 'provider_name' => 'Voltron',
        ]);
        $this->station('voltron', 'Tanpa koordinat', [
            'source_station_id' => 500139, 'provider_name' => 'Voltron',
            'latitude' => null, 'longitude' => null,
        ]);

        $baris = SpkluServing::baseQuery()->get();

        $this->assertEqualsCanonicalizing(
            [$plnLain->id, $voltron->id],
            $baris->pluck('id')->all()
        );
    }

    public function test_marker_count_sama_dengan_baris_tersaji(): void
    {
        $this->setujui('Voltron');
        $this->station('pln', '(VOLTRON) Sequis Tower');
        $this->station('pln', 'SPKLU PLN UID Jakarta');
        $this->station('voltron', 'BYD Haka Auto', [
            'source_station_id' => 500138, 'provider_name' => 'Voltron',
        ]);

        $markers = SpkluServing::computeSyncMarkers();

        $this->assertSame(2, $markers['count']);
        $this->assertSame(SpkluServing::baseQuery()->count(), $markers['count']);
    }

    public function test_data_version_mengabaikan_prefix_slice_sebelum_ada_data_fetch(): void
    {
        // Sebelum adaptor aktif: slice tetap terhitung di data_version? TIDAK —
        // komposisi sama persis di semua tiga helper, jadi slice di-exclude
        // juga di data_version (identity probe menyertai serving).
        $this->setujui('Voltron');
        $this->station('pln', '(VOLTRON) Sequis Tower');
        $v1 = SpkluServing::computeSyncMarkers()['data_version'];

        // Titik voltron masuk → data_version berubah (full fetch klien).
        $this->station('voltron', 'BYD Haka Auto', [
            'source_station_id' => 500138, 'provider_name' => 'Voltron',
        ]);
        $v2 = SpkluServing::computeSyncMarkers()['data_version'];

        $this->assertNotSame($v1, $v2);
    }

    public function test_prefix_config_kosong_perilaku_lama(): void
    {
        config(['spklu.pln_slice_prefixes' => []]);
        $this->station('pln', '(VOLTRON) Sequis Tower');

        $this->assertSame(1, SpkluServing::baseQuery()->count());
    }

    public function test_esdm_keluar_dari_serving_secara_default(): void
    {
        $this->setujui('Voltron');
        foreach (['esdm', 'pln'] as $sumber) {
            $this->station($sumber, "Stasiun $sumber");
        }
        $this->station('voltron', 'Stasiun Voltron', ['provider_name' => 'Voltron']);

        $sumber = SpkluServing::baseQuery()->pluck('source')->all();

        $this->assertContains('pln', $sumber);
        $this->assertContains('voltron', $sumber);
        $this->assertNotContains('esdm', $sumber); // default: esdm didrop
    }

    public function test_esdm_tetap_keluar_saat_serving_source_esdm_dan_gate_tertutup(): void
    {
        config(['spklu.serving_source' => 'esdm']);
        $this->setujui('Voltron');
        $this->station('esdm', 'Stasiun ESDM');
        $this->station('voltron', 'Stasiun Voltron', ['provider_name' => 'Voltron']);

        $sumber = SpkluServing::baseQuery()->pluck('source')->all();

        $this->assertNotContains('esdm', $sumber);
        $this->assertContains('voltron', $sumber);
    }

    public function test_esdm_kembali_bila_gate_dibuka(): void
    {
        config(['spklu.serving_source' => 'esdm', 'spklu.esdm_in_serving' => true]);
        $this->station('esdm', 'Stasiun ESDM');

        $this->assertContains('esdm', SpkluServing::baseQuery()->pluck('source')->all());
    }

    // ─── Gate per provider (REVISI 2026-12-01) ──────────────────────────────

    public function test_provider_belum_disetujui_pln_splu_dan_fetch_disembunyikan(): void
    {
        // Belum ada operator disetujui → curation-first: pln_splu + fetch
        // hilang seluruhnya, hanya master legacy yang tersisa (mode 'pln').
        $pln = $this->station('pln', 'SPKLU PLN UID Jakarta');
        $this->station('pln_splu', 'Titik SPLU', ['source_station_id' => '55100', 'provider_name' => 'Starvo']);
        $this->station('voltron', 'BYD Haka Auto', ['source_station_id' => '500138', 'provider_name' => 'Voltron']);

        $baris = SpkluServing::baseQuery()->get();

        $this->assertEqualsCanonicalizing([$pln->id], $baris->pluck('id')->all());
    }

    public function test_mode_flip_belum_disetujui_titik_pln_splu_juga_disembunyikan(): void
    {
        // Setelah flip serving_source='pln_splu': tanpa provider disetujui,
        // titik pln_splu disembunyikan SELURUHNYA — serving kosong sesngit
        // adalah kondisi transisi yang disepakati (curation-first).
        config(['spklu.serving_source' => 'pln_splu']);
        $this->station('pln', 'SPKLU PLN UID Jakarta'); // master keluar saat flip (komposisi lama)
        $this->station('pln_splu', 'Titik SPLU', ['source_station_id' => '55101', 'provider_name' => 'Starvo']);

        $this->assertSame(0, SpkluServing::baseQuery()->count());
    }

    public function test_provider_disetujui_kedua_sumbernya_dilayani(): void
    {
        // HVT approved (mode flip serving_source='pln_splu') → titik
        // pln_splu-nya DAN baris fetch native-nya tampil; provider lain tetap
        // disembunyikan. Master 'pln' keluar komposisi saat flip.
        config(['spklu.serving_source' => 'pln_splu']);
        $this->setujui('HVT');
        $this->station('pln', 'SPKLU PLN UID Jakarta');
        $spluHvt = $this->station('pln_splu', 'HVT Sudirman', [
            'source_station_id' => '55200', 'provider_name' => 'HVT',
        ]);
        $fetchHvt = $this->station('voltron', 'HVT Annex', [
            'source_station_id' => '500200', 'provider_name' => 'HVT',
        ]);
        $this->station('pln_splu', 'Starvo Melawai', [
            'source_station_id' => '55201', 'provider_name' => 'Starvo',
        ]);
        $this->station('terra_charge', 'Terra Pondok Indah', [
            'source_station_id' => 'terra-201', 'provider_name' => 'Terra Charge',
        ]);

        $baris = SpkluServing::baseQuery()->get();

        $this->assertEqualsCanonicalizing([$spluHvt->id, $fetchHvt->id], $baris->pluck('id')->all());
    }

    public function test_kembaran_pln_splu_operator_terapprove_tetap_di_exclude_match(): void
    {
        // Dedup di antara provider ter-approve: pln_splu yang ter-match ke
        // baris fetch operator yang sama di-exclude — baris fetch menang.
        config(['spklu.serving_source' => 'pln_splu']);
        $this->setujui('HVT');
        $fetch = $this->station('voltron', 'HVT Sudirman', [
            'source_station_id' => 'v-hvt', 'provider_name' => 'HVT',
        ]);
        $kembaran = $this->station('pln_splu', 'HVT Sudirman Plaza', [
            'source_station_id' => '55300', 'provider_name' => 'HVT',
        ]);
        PlnSpluOperatorMatch::create([
            'pln_splu_external_id' => '55300', 'charging_station_id' => $kembaran->id,
            'operator' => 'HVT', 'distance_m' => 11, 'similarity_pct' => 92,
        ]);

        $ids = SpkluServing::baseQuery()->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$fetch->id], $ids);
    }

    public function test_baris_pln_exempt_gate_bahkan_tanpa_operator_disetujui(): void
    {
        // Master legacy 'pln' tidak kena gate — view transisi tetap terlihat
        // sampai flip serving_source, walau belum ada provider di-approve.
        $pln1 = $this->station('pln', 'SPKLU PLN UID Jakarta');
        $pln2 = $this->station('pln', 'SPKLU PLN Depok');

        $this->assertEqualsCanonicalizing(
            [$pln1->id, $pln2->id],
            SpkluServing::baseQuery()->pluck('id')->all()
        );
    }
}
