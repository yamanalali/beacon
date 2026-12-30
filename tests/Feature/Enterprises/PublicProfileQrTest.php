<?php

namespace Tests\Feature\Enterprises;

use App\Enums\UserRole;
use App\Models\Enterprise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicProfileQrTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_enterprise_public_page_is_visible_by_default(): void
    {
        $enterprise = Enterprise::query()->create([
            'business_name' => 'ورشة ظاهرة',
            'location' => 'damascus',
            'contact_phone' => '0999111222',
        ]);

        $this->assertTrue((bool) $enterprise->fresh()->public_profile_enabled);
        $this->get('/p/'.$enterprise->public_id)->assertOk();
    }

    public function test_disabled_public_page_is_not_found(): void
    {
        $enterprise = Enterprise::query()->create([
            'business_name' => 'ورشة مخفية',
            'location' => 'damascus',
            'contact_phone' => '0999111222',
        ]);
        $enterprise->forceFill(['public_profile_enabled' => false])->save();

        $this->get('/p/'.$enterprise->public_id)->assertNotFound();
    }

    public function test_enabled_public_page_shows_only_allowed_fields(): void
    {
        $enterprise = Enterprise::query()->create([
            'business_name' => 'مخبز النور',
            'sector' => 'أغذية',
            'location' => 'damascus',
            'registration_status' => 'registered',
            'owner_name' => 'صاحب سري',
            'contact_phone' => '0999333444',
            'contact_email' => 'secret@example.com',
            'address_line' => 'شارع خاص',
        ]);
        $enterprise->forceFill([
            'public_profile_enabled' => true,
            'public_show_sector' => true,
            'public_show_location' => true,
            'public_show_registration' => false,
        ])->save();

        $this->get('/p/'.$enterprise->public_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicProfile/Show')
                ->where('profile.business_name', 'مخبز النور')
                ->where('profile.sector', 'أغذية')
                ->where('profile.location_label', 'دمشق')
                ->where('profile.registration_status_label', null)
                ->missing('profile.contact_phone')
                ->missing('profile.owner_name')
                ->missing('profile.contact_email'));

        $this->get('/p/'.$enterprise->public_id)
            ->assertDontSee('0999333444')
            ->assertDontSee('secret@example.com')
            ->assertDontSee('صاحب سري')
            ->assertDontSee('شارع خاص')
            ->assertSee('property="og:title"', false)
            ->assertSee('مخبز النور', false)
            ->assertSee('بطاقة منشأة على منصة بيكون', false);
    }

    public function test_sme_can_enable_own_public_profile_and_qr_appears(): void
    {
        $user = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise = Enterprise::query()->create([
            'business_name' => 'صالون التفعيل',
            'location' => 'daraa',
        ]);
        $enterprise->members()->attach($user->id);

        $this->actingAs($user)
            ->put('/enterprises/'.$enterprise->public_id.'/public-profile', [
                'enabled' => true,
                'show_sector' => true,
                'show_location' => true,
                'show_registration' => true,
            ])
            ->assertRedirect('/enterprises/'.$enterprise->public_id);

        $this->assertTrue($enterprise->fresh()->public_profile_enabled);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'enterprise.public_profile_updated',
            'target_id' => $enterprise->id,
        ]);

        $this->actingAs($user)
            ->get('/enterprises/'.$enterprise->public_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('public_profile.enabled', true)
                ->where('public_profile.can_manage', true)
                ->where('public_profile.qr_svg', fn ($svg) => is_string($svg) && str_contains($svg, '<svg')));

        $this->get('/p/'.$enterprise->public_id)->assertOk();
    }

    public function test_sme_cannot_publish_another_enterprise(): void
    {
        $owner = User::factory()->create(['role' => UserRole::SmeUser]);
        $stranger = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise = Enterprise::query()->create([
            'business_name' => 'منشأة الغير',
            'location' => 'homs',
        ]);
        $enterprise->members()->attach($owner->id);
        $enterprise->forceFill(['public_profile_enabled' => false])->save();

        $this->actingAs($stranger)
            ->put('/enterprises/'.$enterprise->public_id.'/public-profile', [
                'enabled' => true,
                'show_sector' => true,
                'show_location' => true,
                'show_registration' => true,
            ])
            ->assertForbidden();

        $this->assertFalse((bool) $enterprise->fresh()->public_profile_enabled);
    }

    public function test_advisor_cannot_change_public_profile(): void
    {
        $advisor = User::factory()->create(['role' => UserRole::BeaconAdvisor]);
        $enterprise = Enterprise::query()->create([
            'business_name' => 'منشأة المستشار',
            'location' => 'damascus',
        ]);
        $enterprise->advisors()->attach($advisor->id);

        $this->actingAs($advisor)
            ->put('/enterprises/'.$enterprise->public_id.'/public-profile', [
                'enabled' => true,
                'show_sector' => true,
                'show_location' => true,
                'show_registration' => true,
            ])
            ->assertForbidden();
    }

    public function test_admin_can_disable_public_profile(): void
    {
        $admin = User::factory()->create(['role' => UserRole::BeaconAdmin]);
        $enterprise = Enterprise::query()->create([
            'business_name' => 'منشأة الإدارة',
            'location' => 'damascus',
        ]);
        $enterprise->forceFill(['public_profile_enabled' => true])->save();

        $this->actingAs($admin)
            ->put('/enterprises/'.$enterprise->public_id.'/public-profile', [
                'enabled' => false,
                'show_sector' => true,
                'show_location' => true,
                'show_registration' => true,
            ])
            ->assertRedirect();

        $this->get('/p/'.$enterprise->public_id)->assertNotFound();
    }

    public function test_member_can_open_the_print_page(): void
    {
        $user = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise = Enterprise::query()->create([
            'business_name' => 'ورشة الطباعة',
            'location' => 'damascus',
        ]);
        $enterprise->members()->attach($user->id);

        $this->actingAs($user)
            ->get('/enterprises/'.$enterprise->public_id.'/public-profile/print')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicProfile/Print')
                ->where('business_name', 'ورشة الطباعة')
                ->where('qr_svg', fn ($svg) => is_string($svg) && str_contains($svg, '<svg')));
    }

    public function test_other_sme_cannot_open_the_print_page(): void
    {
        $owner = User::factory()->create(['role' => UserRole::SmeUser]);
        $stranger = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise = Enterprise::query()->create([
            'business_name' => 'منشأة الطباعة',
            'location' => 'homs',
        ]);
        $enterprise->members()->attach($owner->id);

        $this->actingAs($stranger)
            ->get('/enterprises/'.$enterprise->public_id.'/public-profile/print')
            ->assertForbidden();
    }

    public function test_archived_enterprise_public_page_is_hidden(): void
    {
        $enterprise = Enterprise::query()->create([
            'business_name' => 'منشأة مؤرشفة',
            'location' => 'damascus',
        ]);
        $enterprise->forceFill([
            'public_profile_enabled' => true,
            'archived_at' => now(),
        ])->save();

        $this->get('/p/'.$enterprise->public_id)->assertNotFound();
    }
}
