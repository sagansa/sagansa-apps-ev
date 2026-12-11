<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\PlnTariffService;
use Illuminate\Http\JsonResponse;

/**
 * Tarif PLN untuk client: menggantikan tabel hardcoded di KMP agar tarif bisa
 * diperbarui tanpa rilis aplikasi. Client menyimpan versi dan menampilkan
 * peringatan bila memakai fallback offline yang lebih tua.
 */
class PlnTariffController extends Controller
{
    public function __construct(private readonly PlnTariffService $tariffs) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'version' => config('pln_tariff.version'),
                'tariffs' => $this->tariffs->tariffs(),
                'discount' => [
                    'window_start' => config('pln_tariff.discount.window_start'),
                    'window_end' => config('pln_tariff.discount.window_end'),
                    'rate' => config('pln_tariff.discount.rate'),
                ],
            ],
        ]);
    }
}
