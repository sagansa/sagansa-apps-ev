<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Versi Bahasa Inggris kebijakan privasi (spec
 * docs/superpowers/specs/2026-12-20-privacy-policy-en-design.md):
 * /en/privacy tampil penuh dalam Bahasa Inggris dan bertautan dua arah
 * dengan halaman Indonesia di /privacy.
 */
class PrivacyPolicyEnglishTest extends TestCase
{
    public function test_halaman_privasi_inggris_tampil_penuh_dalam_bahasa_inggris(): void
    {
        $this->get('/en/privacy')
            ->assertStatus(200)
            ->assertSee('Privacy Policy')
            ->assertSee('Information We Collect')
            ->assertSee('Your Rights')
            ->assertSee('admin@sagansa.id')
            ->assertSee(route('privacy.short'))
            ->assertDontSee('Kebijakan Privasi')
            ->assertDontSee('Data yang Kami Kumpulkan');
    }

    public function test_halaman_privasi_indonesia_memuat_tautan_versi_inggris(): void
    {
        $this->get('/privacy')
            ->assertStatus(200)
            ->assertSee('Kebijakan Privasi')
            ->assertSee(route('privacy.en'))
            ->assertSee('English version');
    }
}
