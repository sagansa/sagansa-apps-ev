<?php

namespace Tests\Feature\Services;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlnSpluPointSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_kolom_kurasi_lengkap(): void
    {
        $this->assertTrue(Schema::hasTable('pln_splu_points'));
        foreach ([
            'external_id', 'nama', 'alamat', 'latitude', 'longitude',
            'operator', 'status_persetujuan', 'disetujui_pada',
            'disetujui_oleh', 'catatan', 'operator_manual',
            'konektor', 'raw_payload', 'diambil_pada',
        ] as $kolom) {
            $this->assertTrue(Schema::hasColumn('pln_splu_points', $kolom), $kolom);
        }
    }
}
