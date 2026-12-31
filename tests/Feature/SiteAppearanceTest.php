<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings as SettingsPage;
use App\Models\User;
use App\Support\ImageCompressor;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SiteAppearanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
    }

    /**
     * A real 1x1 PNG, so the upload passes image validation without needing the GD extension.
     */
    private function pngUpload(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='),
        );
    }

    public function test_raster_uploads_are_compressed_to_webp_when_gd_is_available(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is required to test image compression.');
        }

        // Keep the upload referenced: its temporary file is deleted once the object is released.
        $upload = $this->pngUpload('logo.png');
        $compressed = ImageCompressor::compress($upload->getRealPath(), 'image/png');

        $this->assertNotNull($compressed);
        $this->assertStringStartsWith('RIFF', $compressed);
        $this->assertSame('WEBP', substr($compressed, 8, 4));
        $this->assertNull(ImageCompressor::compress(__FILE__, 'application/pdf'));
    }

    public function test_default_theme_uses_system_font_and_no_colour_override(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('--font-sans: ui-sans-serif', false)
            ->assertSee('html { font-size: 100%; }', false)
            ->assertDontSee('--color-brand:', false)
            ->assertDontSee('fonts.bunny.net', false);
    }

    public function test_custom_colour_font_and_size_are_applied(): void
    {
        Settings::set('theme_color', '#1d4ed8');
        Settings::set('theme_font', 'inter');
        Settings::set('theme_font_size', 'large');

        $this->get('/')
            ->assertSee('--color-brand: #1d4ed8;', false)
            ->assertSee('--color-brand-dark:', false)
            ->assertSee('--color-brand-tint:', false)
            ->assertSee("--font-sans: 'Inter'", false)
            ->assertSee('https://fonts.bunny.net/css?family=inter', false)
            ->assertSee('html { font-size: 112.5%; }', false);
    }

    public function test_custom_secondary_colour_and_font_family_are_applied(): void
    {
        Settings::set('theme_secondary_color', '#123456');
        Settings::set('theme_custom_font', 'My Custom Font');

        $this->get('/')
            ->assertSee('--color-secondary: #123456;', false)
            ->assertSee("--font-sans: 'My Custom Font', ui-sans-serif", false);
    }

    public function test_stored_unreadable_colour_falls_back_to_default(): void
    {
        Settings::set('theme_color', '#ffff00');

        $this->get('/')->assertDontSee('#ffff00', false);
    }

    public function test_logo_and_favicon_are_shown_when_set(): void
    {
        Storage::disk('public')->put('branding/logo.png', 'png');
        Storage::disk('public')->put('branding/icon.png', 'png');
        Settings::set('brand_name', 'Acme IT');
        Settings::set('logo', 'branding/logo.png');
        Settings::set('favicon', 'branding/icon.png');

        $this->get('/')
            ->assertSee('<img src="'.Settings::publicFileUrl('logo').'" alt="Acme IT"', false)
            ->assertSee('<link rel="icon" href="'.Settings::publicFileUrl('favicon').'">', false);
    }

    public function test_sticky_logo_replaces_the_logo_once_the_header_is_scrolled(): void
    {
        Storage::disk('public')->put('branding/logo.png', 'png');
        Storage::disk('public')->put('branding/sticky.png', 'png');
        Settings::set('logo', 'branding/logo.png');

        $this->get('/')->assertDontSee(route('site-assets.show', 'sticky_logo'), false);

        Settings::set('sticky_logo', 'branding/sticky.png');

        $this->get('/')
            ->assertOk()
            ->assertSee('group-data-[scrolled=true]/header:hidden', false)
            ->assertSee('<img src="'.Settings::publicFileUrl('sticky_logo').'"', false);
        $this->get(route('site-assets.show', 'sticky_logo'))->assertOk();
        $this->getJson('/api/v1/site')->assertJsonPath('data.sticky_logo_url', Settings::publicFileUrl('sticky_logo'));
    }

    public function test_dark_logo_is_used_on_dark_surfaces(): void
    {
        Storage::disk('public')->put('branding/logo.png', 'png');
        Storage::disk('public')->put('branding/dark.png', 'png');
        Settings::set('logo', 'branding/logo.png');

        $this->get('/')->assertDontSee('site-assets/logo_dark', false);

        Settings::set('logo_dark', 'branding/dark.png');
        $url = Settings::publicFileUrl('logo_dark');

        $page = $this->get('/')->assertOk();
        // Once in the header for the dark contrast mode, once in the dark footer.
        $this->assertSame(2, substr_count($page->getContent(), '<img src="'.$url.'"'));
        $this->get('/admin/login')->assertOk()->assertSee($url, false)->assertSee('fi-logo-dark', false);
        $this->getJson('/api/v1/site')->assertJsonPath('data.logo_dark_url', $url);
        $this->get($url)->assertOk();
    }

    public function test_a_replaced_logo_gets_a_new_address(): void
    {
        Storage::disk('public')->put('branding/one.png', 'png');
        Storage::disk('public')->put('branding/two.png', 'png');
        Settings::set('logo', 'branding/one.png');
        $before = Settings::publicFileUrl('logo');
        Settings::set('logo', 'branding/two.png');

        $this->assertNotSame($before, Settings::publicFileUrl('logo'));
    }

    public function test_saved_logos_are_previewed_in_the_settings_form(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));
        Storage::disk('public')->put('branding/logo.png', 'png');
        Settings::set('logo', 'branding/logo.png');

        $page = Livewire::test(SettingsPage::class)->instance();
        $files = array_values($page->getSchema('form')->getFlatFields(withHidden: true)['logo']->getUploadedFiles());

        $this->assertSame(route('admin.stored-images.show', ['path' => 'branding/logo.png']), $files[0]['url']);
    }

    public function test_admin_can_upload_a_dark_logo(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(SettingsPage::class)
            ->fillForm(['logo_dark' => $this->pngUpload('dark.png')])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertIsString(Settings::get('logo_dark'));
        Storage::disk('public')->assertExists(Settings::get('logo_dark'));
    }

    public function test_admin_can_upload_a_sticky_logo(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(SettingsPage::class)
            ->fillForm(['sticky_logo' => $this->pngUpload('sticky.png')])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertIsString(Settings::get('sticky_logo'));
        Storage::disk('public')->assertExists(Settings::get('sticky_logo'));
    }

    public function test_branding_assets_are_served_without_a_public_storage_symlink(): void
    {
        Storage::disk('public')->put('branding/logo.png', 'logo bytes');
        Settings::set('logo', 'branding/logo.png');

        $this->get(route('site-assets.show', 'logo'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'max-age=3600, public');
    }

    public function test_missing_logo_file_falls_back_to_brand_text(): void
    {
        Settings::set('logo', 'branding/gone.png');

        $this->get('/')->assertDontSee('<img src=', false);
    }

    public function test_admin_can_save_appearance_and_upload_branding(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(SettingsPage::class)
            ->fillForm([
                'theme_color' => '#7a1f1f',
                'theme_secondary_color' => '#123456',
                'theme_font' => 'georgia',
                'theme_custom_font' => 'Arial',
                'theme_font_size' => 'small',
                'logo' => $this->pngUpload('logo.png'),
                'favicon' => UploadedFile::fake()->create('favicon.ico', 2, 'image/x-icon'),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('#7a1f1f', Settings::get('theme_color'));
        $this->assertSame('#123456', Settings::get('theme_secondary_color'));
        $this->assertSame('georgia', Settings::get('theme_font'));
        $this->assertSame('Arial', Settings::get('theme_custom_font'));
        $this->assertSame('small', Settings::get('theme_font_size'));
        Storage::disk('public')->assertExists(Settings::get('logo'));
        $this->assertIsString(Settings::get('favicon'));
        Storage::disk('public')->assertExists(Settings::get('favicon'));
    }

    public function test_admin_can_replace_existing_logo_and_favicon(): void
    {
        Storage::disk('public')->put('branding/old-logo.png', 'old logo');
        Storage::disk('public')->put('branding/old-favicon.ico', 'old favicon');
        Settings::set('logo', 'branding/old-logo.png');
        Settings::set('favicon', 'branding/old-favicon.ico');
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        $livewire = Livewire::test(SettingsPage::class)
            ->fillForm([
                'logo' => $this->pngUpload('new-logo.png'),
                'favicon' => UploadedFile::fake()->create('new-favicon.ico', 2, 'image/x-icon'),
            ]);
        $livewire
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Settings saved');

        $this->assertNotSame('branding/old-logo.png', Settings::get('logo'));
        $this->assertNotSame('branding/old-favicon.ico', Settings::get('favicon'));
        Storage::disk('public')->assertMissing('branding/old-logo.png');
        Storage::disk('public')->assertMissing('branding/old-favicon.ico');
        Storage::disk('public')->assertExists(Settings::get('logo'));
        Storage::disk('public')->assertExists(Settings::get('favicon'));
    }

    public function test_admin_can_replace_stale_branding_paths_whose_files_are_missing(): void
    {
        Settings::set('logo', 'branding/missing-logo.png');
        Settings::set('favicon', 'branding/missing-favicon.ico');
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(SettingsPage::class)
            ->fillForm([
                'logo' => $this->pngUpload('replacement-logo.png'),
                'favicon' => UploadedFile::fake()->create('replacement-favicon.ico', 2, 'image/x-icon'),
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Settings saved');

        $this->assertNotSame('branding/missing-logo.png', Settings::get('logo'));
        $this->assertNotSame('branding/missing-favicon.ico', Settings::get('favicon'));
        Storage::disk('public')->assertExists(Settings::get('logo'));
        Storage::disk('public')->assertExists(Settings::get('favicon'));
    }

    public function test_unreadable_colour_is_rejected_in_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(SettingsPage::class)
            ->fillForm(['theme_color' => '#ffd400'])
            ->call('save')
            ->assertHasFormErrors(['theme_color']);

        $this->assertNull(Settings::get('theme_color'));
    }

    public function test_svg_logos_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(SettingsPage::class)
            ->fillForm(['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])
            ->call('save')
            ->assertHasFormErrors(['logo']);
    }

    public function test_replacing_the_logo_deletes_the_old_file(): void
    {
        Storage::disk('public')->put('branding/old.png', 'png');
        Settings::set('logo', 'branding/old.png');
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(SettingsPage::class)
            ->fillForm(['logo' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        Storage::disk('public')->assertMissing('branding/old.png');
    }

    public function test_admin_panel_uses_branding(): void
    {
        Settings::set('brand_name', 'Acme IT');

        $this->actingAs(User::factory()->create(['role' => 'administrator']))
            ->get('/admin')
            ->assertOk()
            ->assertSee('Acme IT');
    }
}
