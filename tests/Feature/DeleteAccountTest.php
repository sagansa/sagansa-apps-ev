<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserSubscription;
use App\Services\AccountDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Jetstream\Features;
use Laravel\Jetstream\Http\Livewire\DeleteUserForm;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_accounts_can_be_deleted(): void
    {
        if (! Features::hasAccountDeletionFeatures()) {
            $this->markTestSkipped('Account deletion is not enabled.');
        }

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'google_id' => 'google-subject',
            'apple_id' => 'apple-subject',
            'avatar' => 'https://example.test/avatar.jpg',
        ]);
        $userId = $user->id;
        $user->createToken('jetstream');

        UserSubscription::create([
            'user_id' => $userId,
            'provider' => 'apple',
            'product_id' => 'remove_ads_monthly',
            'original_transaction_id' => 'txn-jetstream-account-deletion',
            'status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);

        $this->actingAs($user);

        Livewire::test(DeleteUserForm::class)
            ->set('password', 'password')
            ->call('deleteUser');

        $this->assertDatabaseHas('users', ['id' => $userId]);

        $deletedUser = User::withTrashed()->findOrFail($userId);
        $this->assertSame('Pengguna Terhapus', $deletedUser->name);
        $this->assertStringStartsWith("deleted+{$userId}_", $deletedUser->email);
        $this->assertStringEndsWith('@invalid.local', $deletedUser->email);
        $this->assertFalse(Hash::check('password', $deletedUser->password));
        $this->assertNull($deletedUser->google_id);
        $this->assertNull($deletedUser->apple_id);
        $this->assertNull($deletedUser->avatar);
        $this->assertNull($deletedUser->email_verified_at);
        $this->assertNotNull($deletedUser->deleted_at);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $userId]);
        $this->assertDatabaseMissing('user_subscriptions', ['user_id' => $userId]);
    }

    public function test_api_account_deletion_returns_success_and_soft_deletes_the_account(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'google_id' => 'google-subject',
            'apple_id' => 'apple-subject',
            'avatar' => 'https://example.test/avatar.jpg',
        ]);
        $userId = $user->id;
        $user->createToken('mobile');

        UserSubscription::create([
            'user_id' => $userId,
            'provider' => 'apple',
            'product_id' => 'remove_ads_monthly',
            'original_transaction_id' => 'txn-api-account-deletion',
            'status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);

        Sanctum::actingAs($user, abilities: ['*']);

        $this->deleteJson('/api/v1/account')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Akun berhasil dihapus',
            ]);

        $deletedUser = User::withTrashed()->findOrFail($userId);
        $this->assertSame('Pengguna Terhapus', $deletedUser->name);
        $this->assertStringStartsWith("deleted+{$userId}_", $deletedUser->email);
        $this->assertNull($deletedUser->google_id);
        $this->assertNull($deletedUser->apple_id);
        $this->assertNull($deletedUser->avatar);
        $this->assertNull($deletedUser->email_verified_at);
        $this->assertNotNull($deletedUser->deleted_at);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $userId]);
        $this->assertDatabaseMissing('user_subscriptions', ['user_id' => $userId]);
    }

    public function test_account_deletion_service_revokes_tokens_deletes_subscriptions_and_anonymizes_user(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'google_id' => 'google-subject',
            'apple_id' => 'apple-subject',
            'avatar' => 'https://example.test/avatar.jpg',
        ]);
        $userId = $user->id;
        $user->createToken('mobile');

        UserSubscription::create([
            'user_id' => $userId,
            'provider' => 'apple',
            'product_id' => 'remove_ads_monthly',
            'original_transaction_id' => 'txn-account-deletion',
            'status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);

        app(AccountDeletionService::class)->delete($user);

        $deletedUser = User::withTrashed()->findOrFail($userId);
        $this->assertSame('Pengguna Terhapus', $deletedUser->name);
        $this->assertStringStartsWith("deleted+{$userId}_", $deletedUser->email);
        $this->assertStringEndsWith('@invalid.local', $deletedUser->email);
        $this->assertFalse(Hash::check('password', $deletedUser->password));
        $this->assertNull($deletedUser->google_id);
        $this->assertNull($deletedUser->apple_id);
        $this->assertNull($deletedUser->avatar);
        $this->assertNull($deletedUser->email_verified_at);
        $this->assertNotNull($deletedUser->deleted_at);

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $userId]);
        $this->assertDatabaseMissing('user_subscriptions', ['user_id' => $userId]);
    }

    public function test_correct_password_must_be_provided_before_account_can_be_deleted(): void
    {
        if (! Features::hasAccountDeletionFeatures()) {
            $this->markTestSkipped('Account deletion is not enabled.');
        }

        $this->actingAs($user = User::factory()->create());

        Livewire::test(DeleteUserForm::class)
            ->set('password', 'wrong-password')
            ->call('deleteUser')
            ->assertHasErrors(['password']);

        $this->assertNotNull($user->fresh());
    }
}
