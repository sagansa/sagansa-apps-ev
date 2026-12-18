<?php

namespace App\Http\Controllers;

use App\Mail\AccountDeletionRequestMail;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AccountDeletionController extends Controller
{
    public function showRequestForm(): View
    {
        return view('account-deletion.request', ['requestSent' => false]);
    }

    public function requestDeletion(Request $request): View
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [strtolower($validated['email'])])
            ->first();

        if ($user !== null) {
            $confirmationUrl = URL::temporarySignedRoute(
                'account-deletion.confirm',
                now()->addMinutes(30),
                [
                    'id' => $user->getKey(),
                    'hash' => sha1($user->getEmailForVerification()),
                ],
            );

            try {
                Mail::to($user->email)->queue(
                    (new AccountDeletionRequestMail(
                        $user->name,
                        $confirmationUrl,
                    ))->onConnection('database'),
                );
            } catch (Throwable $exception) {
                Log::error('Unable to queue account deletion confirmation email.', [
                    'user_id' => $user->getKey(),
                    'exception' => $exception,
                ]);
            }
        }

        return view('account-deletion.request', ['requestSent' => true]);
    }

    public function showConfirmation(int $id, string $hash): Response
    {
        $this->activeUserForConfirmation($id, $hash);

        return $this->privateView('account-deletion.confirm', [
            'id' => $id,
            'hash' => $hash,
        ]);
    }

    public function confirm(int $id, string $hash, AccountDeletionService $accountDeletion): Response
    {
        $user = $this->activeUserForConfirmation($id, $hash);
        $accountDeletion->delete($user);

        return $this->privateView('account-deletion.complete');
    }

    private function activeUserForConfirmation(int $id, string $hash): User
    {
        $user = User::query()->find($id);

        abort_unless(
            $user !== null && hash_equals(sha1($user->getEmailForVerification()), $hash),
            403,
            'Tautan konfirmasi tidak valid atau sudah digunakan.',
        );

        return $user;
    }

    private function privateView(string $view, array $data = []): Response
    {
        return response()->view($view, $data)
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
