<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BruteForceProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_allows_up_to_five_failed_attempts_then_returns_429_on_sixth_and_seventh_attempts_even_with_valid_password(): void
    {
        $user = User::factory()->create();
        $ipAddress = '127.0.0.1';

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])
                ->from(route('login'))
                ->post(route('login.store'), [
                    'email' => $user->email,
                    'password' => 'wrong-password',
                ]);

            $this->assertNotEquals(
                429,
                $response->getStatusCode(),
                "Attempt {$attempt} should not be rate limited yet.",
            );
            $response->assertRedirect(route('login'));
            $response->assertSessionHasErrors('email');
            $this->assertGuest();
        }

        // Percobaan ke-6 dengan password salah harus langsung diblokir (HTTP 429)
        $sixthResponse = $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'wrong-password',
            ]);

        $sixthResponse->assertTooManyRequests();
        $this->assertGuest();

        // Percobaan ke-7 dengan password salah juga tetap diblokir (HTTP 429)
        $seventhResponse = $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'wrong-password',
            ]);

        $seventhResponse->assertTooManyRequests();
        $this->assertGuest();

        // Percobaan dengan password yang benar selama masa blokir aktif tetap harus ditolak (HTTP 429)
        $validPasswordDuringLockout = $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'password',
            ]);

        $validPasswordDuringLockout->assertTooManyRequests();
        $this->assertGuest();
    }
}
