<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithCredentials(string $email, string $password): User
    {
        return User::factory()->create([
            'email'    => $email,
            'password' => $password,
        ]);
    }

    public function test_login_page_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertViewIs('auth.login');
    }

    public function test_login_validation_requires_email_and_password(): void
    {
        $response = $this->post('/login', []);

        $response->assertSessionHasErrors([
            'email'    => 'ایمیل الزامی است.',
            'password' => 'رمز عبور الزامی است.',
        ]);
        $this->assertGuest();
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $password = 'Secret@1234';
        $user = $this->createUserWithCredentials('ali@example.com', $password);

        $response = $this->post('/login', [
            'email'    => 'ali@example.com',
            'password' => $password,
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_user_cannot_login_with_invalid_password(): void
    {
        $this->createUserWithCredentials('ali@example.com', 'CorrectPass@123');

        $response = $this->post('/login', [
            'email'    => 'ali@example.com',
            'password' => 'WrongPass@123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'email' => 'اطلاعات ورود اشتباه است.',
        ]);
        $this->assertGuest();
    }

    public function test_user_cannot_login_with_non_existent_email(): void
    {
        $response = $this->post('/login', [
            'email'    => 'unknown@example.com',
            'password' => 'AnyPassword@123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'email' => 'اطلاعات ورود اشتباه است.',
        ]);
        $this->assertGuest();
    }
}