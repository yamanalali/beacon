<?php

namespace Tests\Feature\Enterprises;

use App\Enums\UserRole;
use App\Models\Enterprise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EnterpriseIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_index_includes_contact_details_and_can_search_by_phone(): void
    {
        $admin = User::factory()->create(['role' => UserRole::BeaconAdmin]);
        $enterprise = Enterprise::query()->create([
            'business_name' => 'مخبز النور',
            'location' => 'damascus',
            'sector' => 'أغذية',
            'owner_name' => 'سامر',
            'contact_name' => 'ليان',
            'contact_phone' => '0999111222',
            'contact_email' => 'layan@example.test',
            'registration_status' => 'registered',
            'programme_stage' => 'registered',
        ]);
        Enterprise::query()->create([
            'business_name' => 'محل آخر',
            'location' => 'daraa',
            'contact_phone' => '0999000000',
        ]);

        $this->actingAs($admin)
            ->get('/enterprises?search=مخبز النور')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SMEs/Index')
                ->has('enterprises.data', 1)
                ->where('enterprises.data.0.business_name', 'مخبز النور')
                ->where('enterprises.data.0.contact_name', 'ليان')
                ->where('enterprises.data.0.contact_phone', '0999111222')
                ->where('enterprises.data.0.contact_email', 'layan@example.test')
                ->where('enterprises.data.0.owner_name', 'سامر'));

        $this->actingAs($admin)
            ->get('/enterprises?search=0999111222')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('enterprises.data', 1)
                ->where('enterprises.data.0.public_id', $enterprise->public_id));
    }

    public function test_index_uses_member_email_when_contact_email_is_missing(): void
    {
        $admin = User::factory()->create(['role' => UserRole::BeaconAdmin]);
        $member = User::factory()->create([
            'role' => UserRole::SmeUser,
            'email' => 'member@example.test',
        ]);
        $enterprise = Enterprise::query()->create([
            'business_name' => 'ورشة بلا بريد',
            'location' => 'damascus',
        ]);
        $enterprise->members()->attach($member->id);

        $this->actingAs($admin)
            ->get('/enterprises')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('enterprises.data.0.contact_email', 'member@example.test'));
    }

    public function test_advisor_index_does_not_include_unassigned_contact_details(): void
    {
        $advisor = User::factory()->create(['role' => UserRole::BeaconAdvisor]);
        $assigned = Enterprise::query()->create([
            'business_name' => 'منشأة معيّنة',
            'location' => 'damascus',
            'contact_phone' => '0999333444',
        ]);
        $assigned->advisors()->attach($advisor->id);
        Enterprise::query()->create([
            'business_name' => 'منشأة خارج التعيين',
            'location' => 'daraa',
            'contact_phone' => '0999555666',
            'contact_email' => 'secret@example.test',
        ]);

        $this->actingAs($advisor)
            ->get('/enterprises')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('enterprises.data', 1)
                ->where('enterprises.data.0.business_name', 'منشأة معيّنة')
                ->where('enterprises.data.0.contact_phone', '0999333444'));

        $csv = $this->actingAs($advisor)->get('/enterprises/export/csv')->streamedContent();
        $this->assertStringContainsString('0999333444', $csv);
        $this->assertStringNotContainsString('0999555666', $csv);
        $this->assertStringNotContainsString('secret@example.test', $csv);
    }
}
