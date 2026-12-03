<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Joining a Google sign-in to an account that already uses the same email.
 */
class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token']),
            'openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'g-1', 'email' => 'owner@example.test', 'email_verified' => true, 'name' => 'Owner']),
        ]);
    }

    public function test_google_sign_in_locks_out_whoever_made_an_unverified_account_with_that_email(): void
    {
        $planted = User::factory()->unverified()->create(['email' => 'owner@example.test', 'password' => 'attackers-passphrase']);
        $planted->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now(), 'remember_token' => 'attackers-token'])->save();
        DB::table('sessions')->insert(['id' => 'attackers-session', 'user_id' => $planted->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->comeBackFromGoogle();

        $this->assertAuthenticatedAs($planted);
        $account = $planted->fresh();
        $this->assertNotNull($account->email_verified_at);
        $this->assertFalse(password_verify('attackers-passphrase', $account->password));
        $this->assertNull($account->two_factor_secret);
        $this->assertNull($account->two_factor_confirmed_at);
        $this->assertNotSame('attackers-token', $account->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'attackers-session']);
    }

    public function test_google_sign_in_keeps_the_password_and_two_step_check_of_a_verified_account(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.test', 'password' => 'owners-own-passphrase']);
        $owner->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        $this->comeBackFromGoogle();

        $this->assertGuest();
        $this->assertSame($owner->id, session('login.id'));
        $this->assertTrue(password_verify('owners-own-passphrase', $owner->fresh()->password));
        $this->assertNotNull($owner->fresh()->two_factor_secret);
    }

    private function comeBackFromGoogle(): void
    {
        $this->withSession(['google.oauth_state' => 'the-state', 'google.oauth_state_issued_at' => now()->timestamp])
            ->get('/auth/google/callback?code=abc&state=the-state')->assertRedirect();
    }
}
