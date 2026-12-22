<?php

namespace Tests\Feature;

use App\Filament\Widgets\AdminOverview;
use App\Models\Enquiry;
use App\Models\Project;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_includes_the_overview_widget(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']))
            ->get('/admin')
            ->assertOk()
            ->assertSeeLivewire(AdminOverview::class);
    }

    public function test_profile_page_opens_inside_the_dashboard_with_a_sidebar_link(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        $this->get('/admin')->assertSee('My profile');
        $this->get('/admin/profile')
            ->assertOk()
            ->assertSee('fi-sidebar', false);
    }

    public function test_modal_centering_styles_load_after_filament_styles(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']))
            ->get('/admin')
            ->assertOk()
            ->assertSeeInOrder(['filament/filament/app.css', 'grid-template-rows: 1fr auto 1fr'], false);
    }

    public function test_overview_shows_work_waiting_and_content_counts(): void
    {
        Enquiry::factory()->count(2)->create();
        SupportTicket::factory()->create();
        Project::factory()->published()->create();
        Project::factory()->create();

        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(AdminOverview::class)
            ->assertSeeInOrder(['New enquiries', '2', 'Waiting for a response'])
            ->assertSee('Tickets waiting on you')
            ->assertSeeInOrder(['Published projects', '1', '2 in total, including drafts'])
            ->assertSee('Published articles');
    }
}
