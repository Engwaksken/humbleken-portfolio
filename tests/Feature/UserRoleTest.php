<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\EnquiryResource\Pages\ManageEnquiries;
use App\Filament\Widgets\AdminOverview;
use App\Models\SupportTicket;
use App\Models\TicketReply;
use App\Models\User;
use App\Notifications\EnquiryReceived;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    private const CONTENT = ['article-categories', 'articles', 'projects', 'service-categories', 'services', 'tags'];

    private const REQUESTS = ['booking-requests', 'enquiries', 'notification-settings', 'support-tickets'];

    private const ADMIN_ONLY = ['backups', 'pages', 'settings', 'users'];

    private function user(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_each_role_opens_only_its_own_admin_pages(): void
    {
        $all = [...self::CONTENT, ...self::REQUESTS, ...self::ADMIN_ONLY];

        // A new resource or page must be added to one of the lists above.
        $panel = Filament::getPanel('admin');
        $registered = collect([...$panel->getResources(), ...$panel->getPages()])
            ->map(fn (string $class): string => trim(str_replace(url('/admin'), '', $class::getUrl(panel: 'admin')), '/'))
            ->filter()
            ->sort()
            ->values()
            ->all();
        $this->assertSame(collect($all)->sort()->values()->all(), $registered);

        $allowed = [
            'administrator' => $all,
            'editor' => self::CONTENT,
            'support' => self::REQUESTS,
            'customer' => [],
        ];

        foreach (UserRole::cases() as $role) {
            $this->actingAs($this->user($role));
            $this->assertSame($role->isStaff() ? 200 : 403, $this->get('/admin')->status(), $role->value);

            foreach ($all as $path) {
                $expected = in_array($path, $allowed[$role->value], true) ? 200 : 403;
                $this->assertSame($expected, $this->get("/admin/{$path}")->status(), "{$role->value} on {$path}");
            }
        }
    }

    public function test_open_page_stops_working_when_the_role_changes(): void
    {
        $user = $this->user(UserRole::Support);
        $this->actingAs($user);
        $page = Livewire::test(ManageEnquiries::class)->assertOk();

        $user->role = UserRole::Editor;
        $user->save();

        $page->call('$refresh')->assertForbidden();
    }

    public function test_dashboard_shows_only_figures_for_the_role(): void
    {
        $this->actingAs($this->user(UserRole::Editor));
        Livewire::test(AdminOverview::class)->assertSee('Published articles')->assertDontSee('New enquiries');

        $this->actingAs($this->user(UserRole::Support));
        Livewire::test(AdminOverview::class)->assertSee('New enquiries')->assertDontSee('Published articles');
    }

    public function test_enquiry_alerts_go_to_administrators_and_support_only(): void
    {
        Notification::fake();
        $users = collect(UserRole::cases())->mapWithKeys(fn (UserRole $role): array => [$role->value => $this->user($role)]);

        $this->post('/enquiries', [
            'name' => 'Visitor',
            'email' => 'visitor@example.com',
            'message' => 'I need help with my office network.',
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo([$users['administrator'], $users['support']], EnquiryReceived::class);
        Notification::assertNotSentTo([$users['editor'], $users['customer']], EnquiryReceived::class);
    }

    public function test_only_request_handlers_can_download_a_customers_attachment(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('tickets/file.txt', 'private');
        $ticket = SupportTicket::factory()->create();
        $reply = $ticket->addReply($ticket->user, 'See attached', attachments: [['path' => 'tickets/file.txt', 'name' => 'file.txt']]);
        $url = "/account/ticket-replies/{$reply->id}/attachments/0";

        $this->actingAs($this->user(UserRole::Editor))->get($url)->assertNotFound();
        $this->actingAs($this->user(UserRole::Support))->get($url)->assertOk();
        $this->assertFalse(TicketReply::findOrFail($reply->id)->isFromStaff());
    }

    public function test_limited_staff_cannot_get_a_password_only_mobile_token(): void
    {
        foreach ([UserRole::Editor, UserRole::Support] as $role) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $this->user($role)->email,
                'password' => 'password',
                'device_name' => 'Phone',
            ])->assertUnprocessable();
        }
    }

    public function test_migration_keeps_existing_administrators_in_both_directions(): void
    {
        $admin = $this->user(UserRole::Administrator);
        $editor = $this->user(UserRole::Editor);
        $migration = require database_path('migrations/2026_12_22_100000_replace_is_admin_with_role_on_users_table.php');

        $migration->down();
        $this->assertTrue((bool) DB::table('users')->find($admin->id)->is_admin);
        $this->assertFalse((bool) DB::table('users')->find($editor->id)->is_admin);

        $migration->up();
        $this->assertSame('administrator', DB::table('users')->find($admin->id)->role);
        $this->assertSame('customer', DB::table('users')->find($editor->id)->role);
    }
}
