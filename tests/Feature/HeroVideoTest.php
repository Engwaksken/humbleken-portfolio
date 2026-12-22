<?php

namespace Tests\Feature;

use App\Filament\Pages\SitePages;
use App\Models\User;
use App\Support\PageContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class HeroVideoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
    }

    private function store(string $name, string $contents = '0123456789'): string
    {
        $path = PageContent::MEDIA_DIRECTORY.'/'.$name;
        Storage::disk('public')->put($path, $contents);

        return $path;
    }

    public function test_every_editable_page_can_show_a_background_video(): void
    {
        $video = $this->store('clip.mp4');
        $routes = ['home' => 'home', 'services' => 'services.index', 'approach' => 'approach', 'booking' => 'booking', 'contact' => 'contact'];

        foreach ($routes as $page => $route) {
            $this->get(route($route))->assertOk()->assertDontSee('data-hero-video', false);

            PageContent::save($page, array_merge(PageContent::raw($page), [$page === 'home' ? 'hero_video' : 'video' => $video]));

            $this->get(route($route))->assertOk()
                ->assertSee('src="'.route('page-media.show', ['file' => 'clip.mp4']).'" muted loop playsinline', false)
                ->assertSee('Pause background video')
                ->assertSee('hero-on-image', false);
        }
    }

    public function test_page_image_becomes_the_still_behind_the_video(): void
    {
        PageContent::save('contact', array_merge(PageContent::raw('contact'), [
            'image' => $this->store('still.png'),
            'image_alt' => 'Desk',
            'video' => $this->store('clip.webm'),
        ]));

        $this->get(route('contact'))->assertOk()
            ->assertSee(route('page-media.show', ['file' => 'still.png']), false)
            ->assertDontSee('alt="Desk"', false)
            ->assertDontSee('hero-media', false);
    }

    public function test_home_card_stays_beside_the_text_over_a_video(): void
    {
        PageContent::save('home', array_merge(PageContent::raw('home'), ['hero_video' => $this->store('clip.mp4')]));

        $this->get('/')->assertOk()->assertSee('data-hero-video', false)->assertSee('Start with the challenge');
    }

    public function test_video_supports_the_partial_requests_safari_needs(): void
    {
        $this->store('clip.mp4');
        $url = route('page-media.show', ['file' => 'clip.mp4']);

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'video/mp4')->assertHeader('Accept-Ranges', 'bytes');
        $this->get($url, ['Range' => 'bytes=0-1'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-1/10')
            ->assertHeader('Content-Length', '2');
    }

    public function test_admin_can_upload_a_video_and_removing_it_deletes_the_file(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        Livewire::test(SitePages::class)
            ->set('data.home.hero_video', [UploadedFile::fake()->create('My clip.MP4', 500, 'video/mp4')])
            ->call('save')
            ->assertHasNoErrors();

        $path = PageContent::raw('home')['hero_video'];
        $this->assertMatchesRegularExpression('#^page-media/[A-Za-z0-9]+\.mp4$#', $path);
        Storage::disk('public')->assertExists($path);

        Livewire::test(SitePages::class)->set('data.home.hero_video', null)->call('save')->assertHasNoErrors();
        Storage::disk('public')->assertMissing($path);
    }

    public function test_other_file_types_and_large_videos_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrator']));

        foreach ([['clip.mov', 100, 'video/quicktime'], ['page.html', 10, 'text/html'], ['big.mp4', 11000, 'video/mp4']] as $file) {
            Livewire::test(SitePages::class)
                ->set('data.contact.video', [UploadedFile::fake()->create(...$file)])
                ->call('save')
                ->assertHasErrors();
        }

        $this->assertNull(PageContent::raw('contact')['video']);
    }
}
