<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Toggle koneksi persisten (REVISI 2026-12-29) — insiden EPERM hosting:
 * tiap worker FPM memakai ulang satu koneksi MySQL agar tidak menumbuk
 * limit koneksi/detik hosting. env() dievaluasi saat file config direquire,
 * jadi test memuat ulang file dengan env yang diset/unset.
 */
class DatabasePersistentToggleTest extends TestCase
{
    private function requireDatabaseConfig(): array
    {
        // Helpers Laravel (config_path dll.) butuh container — pakai TestCase.
        return require config_path('database.php');
    }

    private function setEnv(bool $on): void
    {
        putenv('DB_PERSISTENT='.($on ? 'true' : ''));
        $_ENV['DB_PERSISTENT'] = $on ? 'true' : '';
        $_SERVER['DB_PERSISTENT'] = $on ? 'true' : '';
    }

    protected function tearDown(): void
    {
        putenv('DB_PERSISTENT');
        unset($_ENV['DB_PERSISTENT'], $_SERVER['DB_PERSISTENT']);
        parent::tearDown();
    }

    public function test_flag_aktif_menambah_attr_persistent(): void
    {
        $this->setEnv(true);
        $options = $this->requireDatabaseConfig()['connections']['mysql']['options'];

        $this->assertArrayHasKey(\PDO::ATTR_PERSISTENT, $options);
        $this->assertTrue($options[\PDO::ATTR_PERSISTENT]);
    }

    public function test_flag_kosong_tanpa_attr_persistent_perilaku_lama(): void
    {
        $this->setEnv(false);
        $options = $this->requireDatabaseConfig()['connections']['mysql']['options'];

        $this->assertArrayNotHasKey(\PDO::ATTR_PERSISTENT, $options);
    }
}
