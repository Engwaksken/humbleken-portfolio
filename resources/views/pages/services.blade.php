@php
    // One area per category that has active services, then any uncategorised ones.
    $groups = $categories
        ->filter(fn ($category) => $servicesByCategory->has($category->id))
        ->map(fn ($category) => [
            'id' => 'category-'.$category->slug,
            'name' => $category->name,
            'description' => $category->description,
            'services' => $servicesByCategory[$category->id],
        ])
        ->values();
    // Services with no category, or whose category is hidden, are listed together.
    $uncategorised = $services->reject(fn ($service) => $service->service_category_id && $categories->contains('id', $service->service_category_id));
    if ($uncategorised->isNotEmpty()) {
        $groups->push(['id' => 'category-other', 'name' => $groups->isEmpty() ? 'Services' : 'Other services', 'description' => null, 'services' => $uncategorised]);
    }
@endphp
<x-layouts.site :title="$page['title'].' | '.$brandName" :description="$page['intro']">
    <x-page-hero :eyebrow="$page['eyebrow']" :title="$page['title']" :intro="$page['intro']" :intro-lines="$page['intro_lines']" :image="$page['image_url']" :image-alt="$page['image_alt']" :video="$page['video_url']">
        <a class="btn-primary mt-6" href="{{ route('booking') }}">Request a consultation <i class="fa-solid fa-arrow-right text-xs" aria-hidden="true"></i></a>
    </x-page-hero>

    <div class="container-site section">
        @if ($groups->isEmpty())
            <p class="card p-6 text-center text-muted sm:p-8">Services are being updated. Please contact me to discuss what you need.</p>
        @else
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between sm:gap-6">
                <h2 class="text-2xl font-semibold tracking-tight sm:text-3xl">What I can help with</h2>
                <p class="text-sm text-muted" data-services-status role="status">{{ trans_choice('{1} Showing 1 service.|[2,*] Showing :count services.', $services->count()) }}</p>
            </div>

            @if ($groups->count() > 1)
                {{-- Shown by the script; without it every service is listed. Scrolls sideways on phones. --}}
                <div data-services-filter hidden role="group" aria-label="Filter services by area" class="-mx-4 mt-5 overflow-x-auto px-4 py-1 sm:mx-0 sm:px-0">
                    <div class="flex w-max gap-2 sm:w-auto sm:flex-wrap">
                        @foreach (collect([['id' => '', 'name' => 'All services', 'services' => $services, 'description' => null], ...$groups]) as $group)
                            <button type="button" data-filter="{{ $group['id'] }}" data-label="{{ $group['name'] }}" aria-controls="services-grid" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" class="group/filter inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full border border-line bg-white px-4 text-sm font-medium transition hover:border-brand hover:text-brand-dark aria-pressed:border-brand aria-pressed:bg-brand aria-pressed:text-white">
                                {{ $group['name'] }}
                                <span class="rounded-full bg-brand-tint px-1.5 text-xs font-semibold text-brand-dark group-aria-pressed/filter:bg-white/20 group-aria-pressed/filter:text-white">{{ $group['services']->count() }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
                @foreach ($groups->filter(fn ($group) => filled($group['description'])) as $group)
                    <p data-area-description="{{ $group['id'] }}" hidden class="mt-4 max-w-3xl leading-7 text-muted">{{ $group['description'] }}</p>
                @endforeach
            @endif

            {{-- Four per row on desktops, three on tablets, two on large phones. Cards in a row share a height. --}}
            <div id="services-grid" class="section-body grid gap-5 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 2xl:gap-6">
                @foreach ($groups as $group)
                    @foreach ($group['services'] as $service)
                        @include('pages.partials.service-card', ['area' => $group['id'], 'areaName' => $service->category && $group['id'] !== 'category-other' ? $group['name'] : null])
                    @endforeach
                @endforeach
            </div>
        @endif
    </div>

    <x-page-extras :page="$page" />

    <x-cta-band />
</x-layouts.site>
