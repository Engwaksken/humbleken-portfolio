<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServicesGridTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function category(string $name, int $order, array $services): ServiceCategory
    {
        $category = ServiceCategory::factory()->create(['name' => $name, 'slug' => str($name)->slug(), 'sort_order' => $order, 'is_active' => true]);

        foreach ($services as $index => $service) {
            // Fixed order: the factory otherwise picks a random sort_order.
            Service::factory()->create(['name' => $service, 'service_category_id' => $category->id, 'is_active' => true, 'sort_order' => $index]);
        }

        return $category;
    }

    public function test_services_are_listed_in_one_grid_of_four_with_area_filters(): void
    {
        $this->category('Networking', 1, ['Office network setup', 'Wi-Fi survey']);
        $this->category('Cybersecurity', 2, ['Security audit']);
        $this->category('Empty area', 3, []);
        Service::factory()->create(['name' => 'Odd job', 'service_category_id' => null, 'is_active' => true]);

        $response = $this->get(route('services.index'))
            ->assertOk()
            ->assertSee('lg:grid-cols-4', false)
            ->assertSee('data-filter="category-cybersecurity"', false)
            ->assertSee('data-filter="category-other"', false)
            ->assertSee('Showing 4 services.')
            ->assertSeeInOrder(['Office network setup', 'Wi-Fi survey', 'Security audit', 'Odd job'])
            ->assertDontSee('Empty area');

        $this->assertSame(4, substr_count($response->getContent(), '<article data-service-area='));
        $this->assertSame(2, substr_count($response->getContent(), '<article data-service-area="category-networking"'));
    }

    public function test_a_single_area_has_no_filters(): void
    {
        $this->category('Networking', 1, ['Office network setup']);

        $this->get(route('services.index'))
            ->assertOk()
            ->assertSee('Office network setup')
            ->assertSee('id="services-grid"', false)
            ->assertDontSee('data-services-filter', false);
    }

    public function test_categories_without_active_services_show_the_empty_message(): void
    {
        $this->category('Networking', 1, []);

        $this->get(route('services.index'))
            ->assertOk()
            ->assertSee('Services are being updated.');
    }

    public function test_headers_get_the_entrance_effect(): void
    {
        $this->get(route('services.index'))->assertSee('hero-enter', false)->assertSee('hero-glow', false);
        $this->get(route('home'))->assertSee('hero-enter', false);
    }
}
