<?php

namespace App\Support;

use App\Models\Service;
use Illuminate\Support\HtmlString;

/**
 * schema.org descriptions that help search engines and AI assistants understand who runs
 * the site and what each page offers. Only uses details already public on the site.
 */
class StructuredData
{
    /**
     * @param  array{name: string, role: string, bio: string, photo_url: ?string}  $owner
     */
    public static function home(string $brandName, array $owner): HtmlString
    {
        return static::script([
            '@graph' => [
                [
                    '@type' => 'WebSite',
                    '@id' => route('home').'#website',
                    'name' => $brandName,
                    'url' => route('home'),
                    'publisher' => ['@id' => static::ownerId()],
                ],
                array_filter([
                    '@type' => 'Person',
                    '@id' => static::ownerId(),
                    'name' => $owner['name'],
                    'url' => route('home'),
                    'jobTitle' => $owner['role'],
                    'description' => $owner['bio'],
                    'image' => $owner['photo_url'],
                    'sameAs' => array_values(Settings::socialLinks()),
                ]),
            ],
        ]);
    }

    /**
     * @param  array{name: string}  $owner
     */
    public static function service(Service $service, array $owner): HtmlString
    {
        return static::script(array_filter([
            '@type' => 'Service',
            'name' => $service->name,
            'description' => $service->summary ?: $service->description,
            'serviceType' => $service->category?->name,
            'image' => $service->sampleImageUrl(),
            'url' => route('services.show', ['slug' => $service->slug]),
            'provider' => ['@type' => 'Person', '@id' => static::ownerId(), 'name' => $owner['name'], 'url' => route('home')],
        ]));
    }

    /**
     * @param  array<string, string>  $pages  Page name => address, after Home and in order.
     */
    public static function breadcrumbs(array $pages): HtmlString
    {
        return static::script([
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect(['Home' => route('home'), ...$pages])
                ->map(fn (string $url, string $name): array => ['name' => $name, 'item' => $url])
                ->values()
                ->map(fn (array $item, int $index): array => ['@type' => 'ListItem', 'position' => $index + 1, ...$item])
                ->all(),
        ]);
    }

    private static function ownerId(): string
    {
        return route('home').'#owner';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function script(array $data): HtmlString
    {
        $json = json_encode(['@context' => 'https://schema.org', ...$data], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);

        return new HtmlString('<script type="application/ld+json">'.$json.'</script>');
    }
}
