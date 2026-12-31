@php
    $chip = 'inline-flex min-h-10 items-center gap-2 rounded-full border px-4 text-sm font-medium transition';
    $chipOff = 'border-line bg-white text-ink hover:border-brand hover:text-brand-dark';
    $chipOn = 'border-ink bg-ink text-white';
    $tabs = [
        ['label' => 'All', 'type' => null, 'show' => true],
        ['label' => 'Articles', 'type' => 'article', 'show' => $hasPublishedArticles],
        ['label' => 'Projects', 'type' => 'project', 'show' => $hasPublishedProjects],
    ];
@endphp
<x-layouts.site :title="'Explore | '.$brandName" description="My latest articles and projects in one place: practical notes on IT systems and examples of my work."
    :noindex="$search !== '' || $showingSaved">
    <section aria-labelledby="explore-title" class="container-site py-8 sm:py-10 lg:py-12">
        <div class="mx-auto grid max-w-5xl gap-8 lg:grid-cols-[minmax(0,1fr)_19rem] lg:gap-10">
            <div class="min-w-0">
                <h1 id="explore-title" class="text-3xl font-semibold tracking-tight sm:text-4xl">Explore</h1>
                <p class="mt-2 text-muted">My latest articles and projects, newest first.</p>

                <form method="GET" action="{{ route('explore') }}" role="search" class="mt-5">
                    @if ($activeType)
                        <input type="hidden" name="type" value="{{ $activeType }}">
                    @endif
                    <label for="explore-search" class="sr-only">Search articles and projects</label>
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-muted" aria-hidden="true"></i>
                        <input id="explore-search" name="q" type="search" enterkeyhint="search" value="{{ $search }}" maxlength="100" placeholder="Search articles and projects" class="input !rounded-full pl-11">
                    </div>
                </form>

                <nav aria-label="Filter the feed" class="-mx-4 mt-4 overflow-x-auto px-4 pb-1">
                    <ul class="flex w-max gap-2">
                        @foreach ($tabs as $tab)
                            @continue(! $tab['show'])
                            @php($active = ! $showingSaved && $activeType === $tab['type'])
                            <li>
                                <a href="{{ route('explore', array_filter(['type' => $tab['type'], 'q' => $search ?: null])) }}" class="{{ $chip }} {{ $active ? $chipOn : $chipOff }}" @if ($active) aria-current="page" @endif>{{ $tab['label'] }}</a>
                            </li>
                        @endforeach
                        {{-- Saved items are only known to the browser, so the script fills in the address and shows this. --}}
                        <li>
                            <a href="{{ route('explore') }}" hidden data-saved-link class="{{ $chip }} {{ $showingSaved ? $chipOn : $chipOff }}" @if ($showingSaved) aria-current="page" @endif>
                                <i class="fa-solid fa-bookmark text-xs" aria-hidden="true"></i>Saved <span class="empty:hidden" data-saved-count></span>
                            </a>
                        </li>
                    </ul>
                </nav>

                @if ($search !== '')
                    <p class="mt-5 text-sm text-muted">
                        {{ trans_choice('{0} Nothing matches|{1} 1 result for|[2,*] :count results for', $feed->total()) }} “{{ $search }}”.
                        <a href="{{ route('explore', array_filter(['type' => $activeType])) }}" class="ml-1 font-semibold text-brand hover:text-brand-dark">Clear search</a>
                    </p>
                @endif

                @if ($feed->isEmpty())
                    <div class="card mt-6 p-8 text-center">
                        <i class="fa-solid {{ $showingSaved ? 'fa-bookmark' : 'fa-compass' }} text-3xl text-brand/50" aria-hidden="true"></i>
                        @if ($showingSaved)
                            <h2 class="mt-3 font-semibold">Nothing saved yet</h2>
                            <p class="mt-1 text-muted">Tap Save on an article or project to keep it here, on this device.</p>
                            <a href="{{ route('explore') }}" class="btn-primary mt-5">Browse everything</a>
                        @else
                            <p class="mt-3 text-muted">{{ $search !== '' ? 'Try a different word, or ask me directly.' : 'Articles and projects are being added.' }}</p>
                            <a href="{{ route('contact') }}" class="btn-ghost mt-5">Contact me</a>
                        @endif
                    </div>
                @else
                    <ul class="mt-6 space-y-5" data-feed>
                        @each('explore.card', $feed, 'entry')
                    </ul>
                    @if ($feed->hasPages())
                        <nav class="mt-6 flex justify-center gap-3" aria-label="More items" data-feed-pages>
                            @if (! $feed->onFirstPage())
                                <a href="{{ $feed->previousPageUrl() }}" rel="prev" class="btn-ghost">Newer</a>
                            @endif
                            @if ($feed->hasMorePages())
                                <a href="{{ $feed->nextPageUrl() }}" rel="next" class="btn-ghost" data-load-more>Show more</a>
                            @endif
                        </nav>
                    @endif
                @endif
            </div>

            <aside aria-label="Get help" class="lg:pt-2">
                <div class="space-y-4 lg:sticky lg:top-24">
                    <div class="card p-5">
                        <h2 class="font-semibold">Need a hand with something?</h2>
                        <p class="mt-1.5 text-sm leading-6 text-muted">Tell me what is going on and I will suggest a first step.</p>
                        <div class="mt-4 grid gap-2">
                            <a href="{{ route('booking') }}" class="btn-primary">Book a consultation</a>
                            <a href="{{ route('contact') }}" class="btn-ghost">Send an enquiry</a>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </section>
</x-layouts.site>
