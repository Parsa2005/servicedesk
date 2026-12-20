<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name'                  => 'سارا رضایی',
            'email'                 => 'sara@example.com',
            'password'              => 'Secret@1234',
            'password_confirmation' => 'Secret@1234',
        ], $overrides);
    }

    public function test_register_page_can_be_rendered(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertViewIs('auth.register');
    }

    public function test_register_requires_mandatory_fields(): void
    {
        $this->post('/register', [])
            ->assertSessionHasErrors([
                'name'     => 'نام الزامی است.',
                'email'    => 'ایمیل الزامی است.',
                'password' => 'رمز عبور الزامی است.',
            ]);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_register_fails_when_email_is_already_taken(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->post('/register', $this->validPayload([
            'email' => 'taken@example.com',
        ]))->assertSessionHasErrors([
            'email' => 'این ایمیل قبلاً ثبت شده است.',
        ]);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_register_fails_when_password_is_too_short(): void
    {
        $this->post('/register', $this->validPayload([
            'password'              => '1234567',
            'password_confirmation' => '1234567',
        ]))->assertSessionHasErrors([
            'password' => 'رمز عبور باید حداقل ۸ کاراکتر باشد.',
        ]);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_register_fails_when_password_is_unconfirmed(): void
    {
        $this->post('/register', $this->validPayload([
            'password'              => 'Secret@1234',
            'password_confirmation' => 'Different@1234',
        ]))->assertSessionHasErrors([
            'password' => 'تکرار رمز عبور مطابقت ندارد.',
        ]);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_can_register_successfully(): void
    {
        $payload = $this->validPayload();

        $this->post('/register', $payload)
            ->assertRedirect(route('login'))
            ->assertSessionHas(
                'success',
                'شما با موفقیت ثبت نام کردید حالا می‌توانید وارد شوید.'
            );

        $this->assertDatabaseHas('users', [
            'name'  => $payload['name'],
            'email' => $payload['email'],
            'level' => 'user',
        ]);

        $user = User::where('email', $payload['email'])->firstOrFail();

        $this->assertTrue(Hash::check($payload['password'], $user->password));
        $this->assertGuest();
    }
}