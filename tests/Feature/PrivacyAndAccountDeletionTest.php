<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings as SettingsPage;
use App\Models\BookingRequest;
use App\Models\Enquiry;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class PrivacyAndAccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_privacy_page_shows_the_default_policy(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Privacy policy.')
            ->assertSee('Information I collect')
            ->assertSee('/account/delete');
    }

    public function test_admin_can_replace_the_policy_with_html_and_scripts_are_stripped(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(SettingsPage::class)
            ->set('data.privacy_policy', "## My own policy\n\n<strong>I keep things simple.</strong><script>alert(1)</script>")
            ->call('save')
            ->assertHasNoErrors();

        $this->get('/privacy')
            ->assertSee('My own policy')
            ->assertSee('<strong>I keep things simple.</strong>', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Last updated');

        $this->getJson('/api/v1/privacy-policy')
            ->assertOk()
            ->assertJsonPath('data.url', route('privacy'))
            ->assertJsonFragment(['updated_at' => now()->toDateString()]);
    }

    public function test_full_html_policy_is_rendered_as_markup_and_unsafe_attributes_are_removed(): void
    {
        Settings::set('privacy_policy', <<<'HTML'
<article class="privacy-policy" onclick="alert(1)">
  <header><h1>Privacy Policy</h1></header>
  <section><h2>Introduction</h2><p>Contact <a href="mailto:privacy@example.com">privacy@example.com</a>.</p></section>
  <p><a href="javascript:alert(1)">Unsafe link</a></p>
  <script>alert(2)</script>
</article>
HTML);

        $this->get('/privacy')
            ->assertOk()
            ->assertSee('<article class="privacy-policy">', false)
            ->assertSee('<section>', false)
            ->assertDontSee('<h1>Privacy Policy</h1>', false)
            ->assertSee('href="mailto:privacy@example.com"', false)
            ->assertDontSee('onclick=', false)
            ->assertDontSee('javascript:', false)
            ->assertDontSee('<script>', false);
    }

    public function test_pasted_html_is_tidied_and_sent_to_the_app_as_clean_markdown(): void
    {
        Settings::set('privacy_policy_updated_at', '2026-11-15');
        Settings::set('privacy_policy', <<<'HTML'
<article>

  <header>
    <h1>Privacy Policy</h1>
    <p><strong>Last updated:</strong> 14 November 2026</p>
  </header>

  <section>
    <h2>1. Introduction ✨</h2>
    <p>
      Run by <strong>HumbleKen</strong> — visit
      <a href="https://www.humbleken.com">
        https://www.humbleken.com
      </a>.
    </p>
    <h3>## 1.1 Café details</h3>
    <ol>
      <li>
        <strong>Open:</strong>
        the app.
      </li>
      <li>Sign in.</li>
    </ol>
  </section>
</article>
HTML);

        $this->getJson('/api/v1/privacy-policy')->assertOk()->assertJsonPath('data.content', implode("\n\n", [
            '## 1. Introduction',
            'Run by **HumbleKen**, visit [https://www.humbleken.com](https://www.humbleken.com).',
            '### 1.1 Café details',
            "1. **Open:** the app.\n2. Sign in.",
        ]));

        $this->get('/privacy')
            ->assertSee('Last updated 15 November 2026')
            ->assertDontSee('14 November 2026')
            ->assertSee('https://www.humbleken.com</a>.', false)
            ->assertSee('1.1 Café details</h3>', false)
            ->assertDontSee('## 1.1')
            ->assertDontSee("\u{2014}")
            ->assertDontSee("\u{2728}");
    }

    public function test_markdown_headings_without_spacing_do_not_show_hash_marks(): void
    {
        Settings::set('privacy_policy', "##First\n\nText.\n\n    ### Second\n\n- One\n- Two");

        $this->get('/privacy')->assertSee('<h2>First</h2>', false)->assertSee('<h3>Second</h3>', false);
        $this->getJson('/api/v1/privacy-policy')
            ->assertJsonPath('data.content', "## First\n\nText.\n\n### Second\n\n- One\n- Two");
    }

    public function test_delete_instructions_page_is_public_and_links_from_the_footer(): void
    {
        $this->get('/account/delete')->assertOk()->assertSee('Delete my account');
        $this->get('/')->assertSee(route('privacy'));
    }

    /**
     * @return array{User, SupportTicket, string}
     */
    private function customerWithData(): array
    {
        Storage::fake('local');
        $customer = User::factory()->create(['password' => 'secret-password']);
        $ticket = SupportTicket::factory()->for($customer)->create();
        Storage::disk('local')->put('ticket-attachments/file.webp', 'x');
        $ticket->replies()->make()->forceFill([
            'user_id' => $customer->id,
            'body' => 'Here is a screenshot.',
            'attachments' => [['path' => 'ticket-attachments/file.webp', 'name' => 'file.webp']],
        ])->save();
        BookingRequest::create(['name' => 'C', 'email' => $customer->email, 'preferred_at' => now()->addDay()])->forceFill(['user_id' => $customer->id])->save();
        Enquiry::factory()->create()->forceFill(['user_id' => $customer->id])->save();
        $customer->createToken('phone');

        return [$customer, $ticket, 'ticket-attachments/file.webp'];
    }

    private function assertCustomerDataGone(User $customer, string $attachment): void
    {
        $this->assertModelMissing($customer);
        $this->assertSame(0, SupportTicket::count());
        $this->assertSame(0, BookingRequest::count());
        $this->assertSame(0, Enquiry::count());
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Storage::disk('local')->assertMissing($attachment);
    }

    public function test_customer_can_delete_their_account_on_the_website(): void
    {
        [$customer, , $attachment] = $this->customerWithData();
        $other = SupportTicket::factory()->create();

        $this->actingAs($customer)
            ->delete(route('account.destroy'), ['password' => 'wrong', 'confirm' => '1'])
            ->assertSessionHasErrors('password', null, 'deleteAccount');
        $this->assertModelExists($customer);

        $this->actingAs($customer)
            ->delete(route('account.destroy'), ['password' => 'secret-password', 'confirm' => '1'])
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $other->delete();
        $this->assertCustomerDataGone($customer, $attachment);
    }

    public function test_website_deletion_needs_the_confirmation_box(): void
    {
        $customer = User::factory()->create(['password' => 'secret-password']);

        $this->actingAs($customer)
            ->delete(route('account.destroy'), ['password' => 'secret-password'])
            ->assertSessionHasErrors('confirm', null, 'deleteAccount');
        $this->assertModelExists($customer);
    }

    public function test_customer_can_delete_their_account_from_the_app(): void
    {
        [$customer, , $attachment] = $this->customerWithData();
        Sanctum::actingAs($customer);

        $this->deleteJson('/api/v1/auth/account', ['password' => 'wrong'])->assertUnprocessable();

        $this->deleteJson('/api/v1/auth/account', ['password' => 'secret-password'])->assertNoContent();

        $this->assertCustomerDataGone($customer, $attachment);
    }

    public function test_administrators_cannot_delete_themselves(): void
    {
        $admin = User::factory()->create(['role' => 'administrator', 'password' => 'secret-password']);

        $this->actingAs($admin)
            ->delete(route('account.destroy'), ['password' => 'secret-password', 'confirm' => '1']);

        $this->assertModelExists($admin);
    }

    public function test_sitemap_lists_the_privacy_page(): void
    {
        Settings::set('brand_name', 'HumbleKen');

        $this->get('/sitemap.xml')->assertSee(route('privacy'));
    }
}
