{{-- One article or project in the Explore feed. Expects $entry from App\Support\Feed. --}}
@php
    $item = $entry['model'];
    $isArticle = $entry['type'] === 'article';
    $url = $isArticle ? route('articles.show', ['article' => $item->slug]) : route('projects.show', ['project' => $item->slug]);
    $image = $isArticle ? $item->featuredImageUrl() : $item->sampleImageUrl();
    $text = $isArticle ? $item->excerpt : $item->summary;
@endphp
<li data-feed-item="{{ $entry['key'] }}">
    <article class="card-hover group relative overflow-hidden">
        <div class="flex items-center gap-3 px-5 pt-5 sm:px-6">
            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-brand-tint text-brand-dark" aria-hidden="true">
                <i class="fa-solid {{ $isArticle ? 'fa-newspaper' : 'fa-folder-open' }}"></i>
            </span>
            <div class="min-w-0 text-sm leading-5">
                <p class="font-semibold">{{ $isArticle ? 'Article' : 'Project' }}@if ($isArticle && $item->category)<span class="font-normal text-muted"> in {{ $item->category->name }}</span>@endif</p>
                <p class="text-muted">
                    <time datetime="{{ $item->published_at->toDateString() }}">{{ $item->published_at->format('j F Y') }}</time>
                    @if ($isArticle)<span aria-hidden="true"> · </span>{{ $item->readingMinutes() }} min read @endif
                </p>
            </div>
        </div>
        <div class="px-5 pt-4 sm:px-6">
            <h2 class="text-xl leading-snug font-semibold tracking-tight">
                <a href="{{ $url }}" class="after:absolute after:inset-0 after:content-[''] group-hover:text-brand-dark">{{ $item->title }}</a>
            </h2>
            @if ($text)
                <p class="mt-2 line-clamp-3 leading-7 text-muted">{{ $text }}</p>
            @endif
            @if (! $isArticle && ! empty($item->technologies))
                <ul class="mt-3 flex flex-wrap gap-1.5" aria-label="Technologies">
                    @foreach (array_slice($item->technologies, 0, 4) as $technology)
                        <li class="chip">{{ $technology }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
        @if ($image)
            <div class="mt-4 aspect-[16/9] overflow-hidden border-y border-line bg-canvas">
                <img src="{{ $image }}" alt="" loading="lazy" decoding="async" class="size-full object-cover transition duration-500 group-hover:scale-[1.02]">
            </div>
        @endif
        {{-- Above the stretched link, so these stay buttons of their own. --}}
        <div @class(['relative z-10 flex items-center gap-1 px-3 py-2 sm:px-4', 'mt-4 border-t border-line' => ! $image])>
            <x-save-button :key="$entry['key']" :title="$item->title" />
            <x-share-button :url="$url" :title="$item->title" />
            <a href="{{ $url }}" tabindex="-1" aria-hidden="true" class="feed-action ml-auto text-brand">{{ $isArticle ? 'Read' : 'View' }} <i class="fa-solid fa-arrow-right text-xs"></i></a>
        </div>
    </article>
</li>
