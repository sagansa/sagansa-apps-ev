<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    /**
     * Soft-delete the authenticated user's account.
     *
     * Security/privacy: data relasional (charges, vehicles, battery, dsb.) tetap
     * tersimpan untuk keutuhan data, tetapi kolom identitas PII di-anonimkan dan
     * semua token Sanctum direvoke sehingga akun tidak dapat dipakai/di-recover.
     * Email sengaja dibuat unik-per-soft-delete agar tidak menabrak unique index.
     */
    public function destroy(Request $request, AccountDeletionService $accountDeletionService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $accountDeletionService->delete($user);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dihapus',
        ]);
    }
}
