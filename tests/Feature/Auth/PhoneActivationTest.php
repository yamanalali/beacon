<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Enterprise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhoneActivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_matching_phone_lets_owner_set_email_and_password(): void
    {
        $enterprise = Enterprise::query()->create([
            'business_name' => 'محل الاختبار',
            'location' => 'rural_damascus',
            'contact_phone' => '0944123456',
            'owner_name' => 'صاحب المحل',
        ]);

        $this->get('/activate')->assertOk();
        $this->post('/activate', ['phone' => '+963944123456'])->assertRedirect(route('activate.account'));
        $this->get('/activate/account')->assertOk();

        $this->post('/activate/account', [
            'email' => 'Owner@Example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ])->assertRedirect(route('login'));

        $user = User::query()->where('email', 'owner@example.com')->sole();
        $this->assertSame(UserRole::SmeUser, $user->role);
        $this->assertTrue(Hash::check('secret', $user->password));
        $this->assertTrue($enterprise->members()->whereKey($user->id)->exists());

        $this->post('/login', [
            'email' => 'owner@example.com',
            'password' => 'secret',
        ])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_unknown_phone_is_rejected(): void
    {
        $this->from('/activate')->post('/activate', ['phone' => '0999999999'])
            ->assertRedirect('/activate')
            ->assertSessionHasErrors('phone');
    }

    public function test_claimed_enterprise_cannot_be_activated_again(): void
    {
        $enterprise = Enterprise::query()->create([
            'business_name' => 'محل قائم',
            'location' => 'damascus',
            'contact_phone' => '0933000000',
        ]);
        $user = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise->members()->attach($user->id);

        $this->from('/activate')->post('/activate', ['phone' => '0933000000'])
            ->assertRedirect('/activate')
            ->assertSessionHasErrors('phone');
    }

    public function test_short_password_is_rejected(): void
    {
        Enterprise::query()->create([
            'business_name' => 'محل قصير',
            'location' => 'damascus',
            'contact_phone' => '0944000000',
        ]);

        $this->post('/activate', ['phone' => '0944000000'])->assertRedirect(route('activate.account'));
        $this->from('/activate/account')->post('/activate/account', [
            'email' => 'short@example.com',
            'password' => '12345',
            'password_confirmation' => '12345',
        ])->assertRedirect('/activate/account')->assertSessionHasErrors('password');

        $this->get('/activate/account')->assertOk();
        $this->get('/activate/account')->assertRedirect(route('activate'));
        $this->assertDatabaseMissing('users', ['email' => 'short@example.com']);
    }

    public function test_leaving_the_account_page_requires_the_phone_again(): void
    {
        Enterprise::query()->create([
            'business_name' => 'محل الخروج',
            'location' => 'damascus',
            'contact_phone' => '0944555666',
        ]);

        $this->post('/activate', ['phone' => '0944555666'])->assertRedirect(route('activate.account'));
        $this->get('/activate/account')->assertOk();

        $this->get('/login')->assertOk();
        $this->get('/activate/account')->assertRedirect(route('activate'));
        $this->assertDatabaseCount('users', 0);
    }
}
