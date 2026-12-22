<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\BookingRequest;
use App\Models\DeviceToken;
use App\Models\Enquiry;
use App\Models\Project;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\BookingStatusChanged;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\EnquiryReceived;
use App\Notifications\TicketActivity;
use App\Notifications\TicketAnswered;
use App\Notifications\TwoFactorEmailCode;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The staff area of the mobile app: two-factor sign-in, role checks and the work itself.
 */
class StaffApiTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        // These tests sign in many times a minute; the per-address limit is tested elsewhere.
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function user(UserRole $role, bool $app = false, bool $email = false): User
    {
        $user = User::factory()->create(['role' => $role]);
        if ($app) {
            $user->saveAppAuthenticationSecret(self::SECRET);
        }
        $user->toggleEmailAuthentication($email);

        return $user;
    }

    /** Signed in with a token of the given kind. */
    private function token(User $user, string $ability = 'staff'): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('Phone', [$ability])->plainTextToken);
    }

    private function login(User $user, ?string $code = null, string $password = 'password'): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', array_filter([
            'email' => $user->email,
            'password' => $password,
            'device_name' => 'Phone',
            'code' => $code,
        ]));
    }

    private function authenticator(): AppAuthentication
    {
        return Filament::getPanel('admin')->getMultiFactorAuthenticationProviders()['app'];
    }

    private function booking(array $attributes = []): BookingRequest
    {
        return BookingRequest::create($attributes + [
            'name' => 'Visitor',
            'email' => 'visitor@example.com',
            'preferred_at' => now()->addDays(3),
        ]);
    }

    // Sign-in

    public function test_staff_password_alone_only_returns_the_two_factor_step(): void
    {
        foreach ([UserRole::Administrator, UserRole::Editor, UserRole::Support] as $role) {
            $user = $this->user($role, app: true, email: true);

            $this->login($user)
                ->assertOk()
                ->assertExactJson(['two_factor' => ['methods' => ['app', 'email']]]);
            $this->assertSame(0, $user->tokens()->count());
        }
    }

    public function test_staff_without_two_factor_cannot_sign_in(): void
    {
        $user = $this->user(UserRole::Support);

        $this->login($user)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->login($user, '123456')->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_wrong_password_never_reveals_the_two_factor_step(): void
    {
        $user = $this->user(UserRole::Administrator, app: true, email: true);

        $this->login($user, password: 'wrong')->assertUnprocessable()->assertJsonMissingPath('two_factor');
        $this->postJson('/api/v1/auth/two-factor-code', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
    }

    public function test_authenticator_code_signs_staff_in_once_with_a_short_lived_token(): void
    {
        $user = $this->user(UserRole::Support, app: true);
        $code = $this->authenticator()->getCurrentCode($user);

        $this->login($user, $code)
            ->assertOk()
            ->assertJsonPath('user.role', 'support')
            ->assertJsonPath('user.can_manage_requests', true)
            ->assertJsonPath('user.can_manage_content', false)
            ->assertJsonStructure(['token']);

        $token = $user->tokens()->sole();
        $this->assertSame(['staff'], $token->abilities);
        $this->assertTrue($token->expires_at->between(now()->addDays(6), now()->addDays(7)->addMinute()));

        $this->login($user, $code)->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_recovery_code_works_once(): void
    {
        $user = $this->user(UserRole::Administrator, app: true);
        $this->authenticator()->saveRecoveryCodes($user, ['aaaaaaaaaa-bbbbbbbbbb', 'cccccccccc-dddddddddd']);

        $this->login($user, 'aaaaaaaaaa-bbbbbbbbbb')->assertOk()->assertJsonStructure(['token']);
        $this->login($user, 'aaaaaaaaaa-bbbbbbbbbb')->assertUnprocessable();
    }

    public function test_emailed_code_works_once_and_only_for_its_owner(): void
    {
        Notification::fake();
        $user = $this->user(UserRole::Editor, email: true);
        $other = $this->user(UserRole::Administrator, email: true);

        $this->postJson('/api/v1/auth/two-factor-code', ['email' => $user->email, 'password' => 'password'])->assertAccepted();
        $code = Notification::sent($user, TwoFactorEmailCode::class)->sole()->code;

        $this->login($other, $code)->assertUnprocessable();
        $this->login($user, $code)->assertOk()->assertJsonStructure(['token']);
        $this->login($user, $code)->assertUnprocessable();
    }

    public function test_emailed_code_expires_and_requests_are_limited(): void
    {
        Notification::fake();
        $user = $this->user(UserRole::Support, email: true);
        $request = fn () => $this->postJson('/api/v1/auth/two-factor-code', ['email' => $user->email, 'password' => 'password']);

        $request()->assertAccepted();
        $code = Notification::sent($user, TwoFactorEmailCode::class)->sole()->code;
        $this->travel(11)->minutes();
        $this->login($user, $code)->assertUnprocessable();

        $request()->assertAccepted();
        $request()->assertAccepted();
        $request()->assertAccepted();
        $request()->assertUnprocessable();
    }

    public function test_code_by_email_is_refused_when_not_turned_on(): void
    {
        Notification::fake();
        foreach ([$this->user(UserRole::Administrator, app: true), $this->user(UserRole::Customer, email: true)] as $user) {
            $this->postJson('/api/v1/auth/two-factor-code', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
        }
        Notification::assertNothingSent();
    }

    public function test_repeated_wrong_codes_lock_the_second_step(): void
    {
        $user = $this->user(UserRole::Administrator, app: true);
        $valid = $this->authenticator()->getCurrentCode($user);

        foreach (range(1, 5) as $attempt) {
            $this->login($user, 'wrong-code')->assertUnprocessable();
        }
        $this->login($user, $valid)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->travel(16)->minutes();
        $this->login($user, $this->authenticator()->getCurrentCode($user))->assertOk();
    }

    public function test_customers_still_sign_in_with_a_password(): void
    {
        $user = $this->user(UserRole::Customer);

        $this->login($user)->assertOk()->assertJsonPath('user.role', 'customer');
        $this->assertSame(['customer'], $user->tokens()->sole()->abilities);
    }

    public function test_tokens_and_devices_go_when_access_changes(): void
    {
        $changes = [
            [UserRole::Customer, fn (User $user) => $user->role = UserRole::Support],
            [UserRole::Support, fn (User $user) => $user->role = UserRole::Editor],
            [UserRole::Support, fn (User $user) => $user->password = 'a-new-password'],
            [UserRole::Support, fn (User $user) => $user->app_authentication_secret = self::SECRET],
        ];

        foreach ($changes as $index => [$role, $change]) {
            $user = $this->user($role);
            $user->createToken('Phone', ['staff']);
            DeviceToken::create(['user_id' => $user->id, 'token' => "t{$index}", 'token_hash' => DeviceToken::hashOf("t{$index}"), 'platform' => 'android']);

            $user->name = 'Renamed';
            $user->save();
            $this->assertSame(1, $user->tokens()->count());

            $change($user);
            $user->save();
            $this->assertSame(0, $user->tokens()->count(), "change {$index}");
            $this->assertSame(0, $user->deviceTokens()->count(), "change {$index}");
        }
    }

    // Access

    public function test_each_role_reaches_only_its_own_area(): void
    {
        $requests = ['enquiries', 'bookings', 'tickets'];
        $content = ['articles', 'projects'];
        $allowed = [
            'administrator' => ['overview', ...$requests, ...$content],
            'editor' => ['overview', ...$content],
            'support' => ['overview', ...$requests],
            'customer' => [],
        ];

        foreach (UserRole::cases() as $role) {
            $user = $this->user($role);
            foreach (['overview', ...$requests, ...$content] as $path) {
                $this->assertSame(
                    in_array($path, $allowed[$role->value], true) ? 200 : 403,
                    $this->token($user)->getJson("/api/v1/staff/{$path}")->status(),
                    "{$role->value} on {$path}",
                );
            }
        }
    }

    public function test_role_also_limits_changes(): void
    {
        $ticket = SupportTicket::factory()->create();
        $article = Article::factory()->create(['status' => 'draft']);

        $this->token($this->user(UserRole::Editor))->postJson("/api/v1/staff/tickets/{$ticket->id}/replies", ['body' => 'Hello'])->assertForbidden();
        $this->token($this->user(UserRole::Support))->putJson("/api/v1/staff/articles/{$article->id}", ['status' => 'published'])->assertForbidden();
        $this->assertSame('draft', $article->fresh()->status->value);
    }

    public function test_only_a_two_factor_token_opens_the_staff_area(): void
    {
        $admin = $this->user(UserRole::Administrator);

        $this->token($admin, 'customer')->getJson('/api/v1/staff/overview')->assertForbidden();
        $this->token($admin, '*')->getJson('/api/v1/staff/overview')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/v1/staff/overview')->assertUnauthorized();
        // A browser session is not a token.
        $this->actingAs($admin)->getJson('/api/v1/staff/overview')->assertForbidden();
    }

    public function test_staff_cannot_delete_their_account_from_the_app(): void
    {
        $user = $this->user(UserRole::Support);

        $this->token($user)->deleteJson('/api/v1/auth/account', ['password' => 'password'])->assertForbidden();
        $this->assertModelExists($user);
    }

    // Work

    public function test_overview_counts_only_what_the_role_can_use(): void
    {
        Enquiry::factory()->create();
        Article::factory()->create(['status' => 'draft']);
        SupportTicket::factory()->create();
        $soon = $this->booking();
        $soon->status = BookingStatus::Confirmed;
        $soon->save();
        $this->booking();

        $this->token($this->user(UserRole::Support))->getJson('/api/v1/staff/overview')
            ->assertJsonPath('data.requests.new_enquiries', 1)
            ->assertJsonPath('data.requests.new_bookings', 1)
            ->assertJsonPath('data.requests.open_tickets', 1)
            ->assertJsonCount(1, 'data.requests.upcoming_bookings')
            ->assertJsonPath('data.requests.upcoming_bookings.0.id', $soon->id)
            ->assertJsonPath('data.content', null);

        $this->token($this->user(UserRole::Editor))->getJson('/api/v1/staff/overview')
            ->assertJsonPath('data.requests', null)
            ->assertJsonPath('data.content.draft_articles', 1);
    }

    public function test_enquiries_are_listed_filtered_and_updated(): void
    {
        $enquiry = Enquiry::factory()->create();
        $api = $this->token($this->user(UserRole::Support));

        $api->getJson('/api/v1/staff/enquiries?status=new')->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', $enquiry->email);
        $api->getJson('/api/v1/staff/enquiries?status=closed')->assertJsonCount(0, 'data');
        $api->getJson('/api/v1/staff/enquiries?status=nope')->assertUnprocessable();
        $api->putJson("/api/v1/staff/enquiries/{$enquiry->id}", ['status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.status_label', 'In progress');
        $api->putJson("/api/v1/staff/enquiries/{$enquiry->id}", ['status' => 'nope'])->assertUnprocessable();
        $this->assertSame('in_progress', $enquiry->fresh()->status->value);
        $api->getJson('/api/v1/staff/enquiries/999')->assertNotFound();
    }

    public function test_confirming_a_booking_saves_the_note_and_tells_the_customer(): void
    {
        Notification::fake();
        $customer = $this->user(UserRole::Customer);
        $booking = $this->booking(['user_id' => $customer->id]);

        $api = $this->token($this->user(UserRole::Support));
        $api->putJson("/api/v1/staff/bookings/{$booking->id}", ['status' => 'confirmed', 'customer_note' => 'See you at 10.'])
            ->assertOk()->assertJsonPath('data.customer_note', 'See you at 10.');
        Notification::assertSentTo($customer, BookingStatusChanged::class);

        // Leaving the note out keeps it.
        $api->putJson("/api/v1/staff/bookings/{$booking->id}", ['status' => 'completed'])->assertJsonPath('data.customer_note', 'See you at 10.');
    }

    public function test_replying_to_a_ticket_answers_it_and_internal_notes_stay_private(): void
    {
        Notification::fake();
        $ticket = SupportTicket::factory()->create();
        $ticket->addReply($ticket->user, 'It is broken');
        $api = $this->token($this->user(UserRole::Support));

        $api->postJson("/api/v1/staff/tickets/{$ticket->id}/replies", ['body' => 'Check the router', 'is_internal' => true])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.replies.0.from_staff', false)
            ->assertJsonPath('data.replies.1.is_internal', true);
        Notification::assertNotSentTo($ticket->user, TicketAnswered::class);

        $api->postJson("/api/v1/staff/tickets/{$ticket->id}/replies", ['body' => 'Restart it'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'answered')
            ->assertJsonPath('data.replies.2.from_staff', true);
        Notification::assertSentTo($ticket->user, TicketAnswered::class);

        $api->putJson("/api/v1/staff/tickets/{$ticket->id}", ['status' => 'closed'])->assertJsonPath('data.is_closed', true);

        // The customer never sees the note.
        $this->token($ticket->user, 'customer')->getJson("/api/v1/tickets/{$ticket->id}")
            ->assertJsonCount(2, 'data.replies')
            ->assertDontSee('Check the router');
    }

    public function test_editor_previews_and_publishes_content(): void
    {
        $article = Article::factory()->create(['status' => 'draft', 'published_at' => null]);
        $project = Project::factory()->create(['status' => 'published', 'published_at' => now()->subDay()]);
        $scheduled = Article::factory()->create(['status' => 'published', 'published_at' => now()->addDay()]);
        $api = $this->token($this->user(UserRole::Editor));

        $api->getJson("/api/v1/staff/articles/{$article->id}")->assertJsonPath('data.body_markdown', $article->body)->assertJsonPath('data.is_live', false);
        $api->getJson("/api/v1/staff/articles/{$scheduled->id}")->assertJsonPath('data.status_label', 'Scheduled');
        $api->getJson('/api/v1/staff/articles?status=draft')->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.body_markdown');

        $this->getJson("/api/v1/articles/{$article->slug}")->assertNotFound();
        $api->putJson("/api/v1/staff/articles/{$article->id}", ['status' => 'published'])->assertOk()->assertJsonPath('data.is_live', true);
        $this->getJson("/api/v1/articles/{$article->slug}")->assertOk();

        $api->putJson("/api/v1/staff/projects/{$project->id}", ['status' => 'draft'])->assertOk()->assertJsonPath('data.is_live', false);
        $api->getJson('/api/v1/staff/services')->assertNotFound();
    }

    // Alerts

    public function test_staff_choose_alerts_for_their_role(): void
    {
        $support = $this->user(UserRole::Support);
        $this->token($support)->putJson('/api/v1/auth/notification-preferences', [
            'notification_preferences' => ['enquiry' => ['app' => false, 'push' => false], 'ticket_reply' => ['mail' => false]],
        ])
            ->assertOk()
            ->assertJsonPath('data.notification_preferences.enquiry.app', false)
            ->assertJsonMissingPath('data.notification_preferences.ticket_reply');

        // Only email and phone are set in the app.
        $this->assertSame(['enquiry' => ['app' => false]], $support->fresh()->notification_preferences);
        $this->assertNotContains(FcmChannel::class, (new EnquiryReceived(Enquiry::factory()->create()))->via($support->fresh()));

        $this->assertStringContainsString(
            '"notification_preferences":{}',
            $this->token($this->user(UserRole::Editor))->getJson('/api/v1/auth/user')->getContent(),
        );
    }

    public function test_phone_alerts_open_the_right_screen_without_naming_anyone(): void
    {
        $staff = $this->user(UserRole::Support);
        $enquiry = Enquiry::factory()->create(['name' => 'Private Person']);
        $ticket = SupportTicket::factory()->create();

        $message = (new EnquiryReceived($enquiry))->toFcm($staff);
        $this->assertSame("/staff/enquiries/{$enquiry->id}", $message['data']['route']);
        $this->assertStringNotContainsString('Private', $message['title'].$message['body']);
        $this->assertSame("/staff/tickets/{$ticket->id}", (new TicketActivity($ticket, isNew: true))->toFcm($staff)['data']['route']);
    }
}
