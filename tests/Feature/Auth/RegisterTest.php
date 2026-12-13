<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_page_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
        $response->assertViewIs('auth.register');
    }

    public function test_register_validation_requires_name_email_and_password(): void
    {
        $response = $this->post('/register', []);

        $response->assertSessionHasErrors([
            'name'     => 'نام الزامی است.',
            'email'    => 'ایمیل الزامی است.',
            'password' => 'رمز عبور الزامی است.',
        ]);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_register_fails_when_email_is_already_taken(): void
    {
        User::factory()->create([
            'email' => 'taken@example.com',
        ]);

        $response = $this->post('/register', [
            'name'                  => 'کاربر جدید',
            'email'                 => 'taken@example.com',
            'password'              => 'Secret@1234',
            'password_confirmation' => 'Secret@1234',
        ]);

        $response->assertSessionHasErrors([
            'email' => 'این ایمیل قبلاً ثبت شده است.',
        ]);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_register_fails_when_password_is_too_short_or_unconfirmed(): void
    {
        $shortResponse = $this->post('/register', [
            'name'                  => 'کاربر جدید',
            'email'                 => 'short@example.com',
            'password'              => '1234567',
            'password_confirmation' => '1234567',
        ]);
        $shortResponse->assertSessionHasErrors([
            'password' => 'رمز عبور باید حداقل ۸ کاراکتر باشد.',
        ]);

        $mismatchResponse = $this->post('/register', [
            'name'                  => 'کاربر جدید',
            'email'                 => 'mismatch@example.com',
            'password'              => 'Secret@1234',
            'password_confirmation' => 'Different@1234',
        ]);
        $mismatchResponse->assertSessionHasErrors([
            'password' => 'تکرار رمز عبور مطابقت ندارد.',
        ]);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_can_register_and_is_redirected_to_login(): void
    {
        $password = 'Secret@1234';

        $response = $this->post('/register', [
            'name'                  => 'سارا رضایی',
            'email'                 => 'sara@example.com',
            'password'              => $password,
            'password_confirmation' => $password,
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas(
            'success',
            'شما با موفقیت ثبت نام کردید حالا می‌توانید وارد شوید.'
        );

        $this->assertDatabaseHas('users', [
            'name'  => 'سارا رضایی',
            'email' => 'sara@example.com',
            'level' => 'user',
        ]);

        $user = User::where('email', 'sara@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertGuest();
    }
}