<?php

namespace Tests\Feature;

use App\Mail\AccountDeletionRequestMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountDeletionRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withExceptionHandling();
    }

    private function confirmationUrl(
        User $user,
        ?\DateTimeInterface $expiration = null,
        ?string $hash = null,
    ): string {
        return URL::temporarySignedRoute('account-deletion.confirm', $expiration ?? now()->addMinutes(30), [
            'id' => $user->getKey(),
            'hash' => $hash ?? sha1($user->email),
        ]);
    }

    public function test_public_request_page_discloses_soft_deletion_and_related_history(): void
    {
        $this->assertGuest();

        $this->get('/account-deletion')
            ->assertOk()
            ->assertSee('email')
            ->assertSee('soft delete')
            ->assertSee('tidak dihapus secara fisik')
            ->assertSee('riwayat terkait');
    }

    public function test_known_and_unknown_emails_receive_the_same_generic_response(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $knownResponse = $this->post('/account-deletion/request', ['email' => $user->email]);
        $unknownResponse = $this->post('/account-deletion/request', ['email' => 'unknown@example.com']);

        $knownResponse->assertOk()->assertSee('Jika alamat email tersebut terdaftar');
        $unknownResponse->assertOk()->assertSee('Jika alamat email tersebut terdaftar');
        $this->assertSame($knownResponse->getContent(), $unknownResponse->getContent());
        Mail::assertQueuedCount(1);
        Mail::assertQueued(AccountDeletionRequestMail::class);
    }

    public function test_request_validates_email(): void
    {
        $this->post('/account-deletion/request', ['email' => 'bukan-email'])
            ->assertSessionHasErrors('email');
    }

    public function test_queue_failure_keeps_the_generic_success_response(): void
    {
        $user = User::factory()->create();
        $pendingMail = \Mockery::mock(PendingMail::class);
        $pendingMail->shouldReceive('queue')
            ->once()
            ->with(\Mockery::type(AccountDeletionRequestMail::class))
            ->andThrow(new \RuntimeException('queue unavailable'));
        Mail::shouldReceive('to')->once()->with($user->email)->andReturn($pendingMail);
        Log::shouldReceive('error')->once();

        $this->post('/account-deletion/request', ['email' => $user->email])
            ->assertOk()
            ->assertSee('Jika alamat email tersebut terdaftar');
    }

    public function test_matching_user_receives_a_temporary_signed_confirmation_link(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $this->post('/account-deletion/request', ['email' => $user->email])->assertOk();

        Mail::assertQueued(AccountDeletionRequestMail::class, function (AccountDeletionRequestMail $mail) use ($user) {
            $this->assertSame('database', $mail->connection);
            $this->assertStringContainsString('/account-deletion/confirm/'.$user->id.'/'.sha1($user->email), $mail->confirmationUrl);
            $this->assertTrue(URL::hasValidSignature(request()->create($mail->confirmationUrl)));
            $this->assertStringContainsString(htmlspecialchars($mail->confirmationUrl), $mail->render());

            return true;
        });
    }

    public function test_getting_confirmation_page_does_not_delete_account(): void
    {
        $user = User::factory()->create();

        $this->get($this->confirmationUrl($user))
            ->assertOk()
            ->assertSee('Konfirmasi penghapusan akun');

        $this->assertNotNull(User::find($user->id));
    }

    public function test_posting_confirmation_soft_deletes_and_anonymizes_account(): void
    {
        $user = User::factory()->create();

        $this->post($this->confirmationUrl($user))
            ->assertOk()
            ->assertSee('Akun Anda telah dinonaktifkan');

        $deletedUser = User::withTrashed()->findOrFail($user->id);
        $this->assertNotNull($deletedUser->deleted_at);
        $this->assertNotSame($user->email, $deletedUser->email);
    }

    public function test_expired_confirmation_link_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->get($this->confirmationUrl($user, now()->subMinute()))->assertForbidden();
    }

    public function test_invalid_confirmation_signature_is_rejected(): void
    {
        $user = User::factory()->create();
        $url = $this->confirmationUrl($user);
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $signature = $query['signature'];
        $changedSignature = ($signature[0] === '0' ? '1' : '0').substr($signature, 1);
        $this->assertNotSame($signature, $changedSignature);
        $url = str_replace('signature='.$signature, 'signature='.$changedSignature, $url);

        $this->post($url)->assertForbidden();
    }

    public function test_confirmation_link_cannot_be_replayed_after_deletion(): void
    {
        $user = User::factory()->create();
        $url = $this->confirmationUrl($user);

        $this->post($url)->assertOk();
        $this->post($url)->assertForbidden();
    }

    public function test_confirmation_hash_must_match_the_users_current_email(): void
    {
        $user = User::factory()->create();
        $url = $this->confirmationUrl($user);
        $user->forceFill(['email' => 'changed@example.com'])->save();

        $this->post($url)->assertForbidden();
        $this->assertNotNull(User::find($user->id));
    }
}
