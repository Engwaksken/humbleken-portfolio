{{-- "What do you need help with?": round shortcuts that lead a new visitor to the right place. --}}
@props(['heading', 'projects' => false, 'articles' => false])
@php
    $choices = array_values(array_filter([
        ['icon' => 'fa-screwdriver-wrench', 'label' => 'Fix a problem', 'url' => route('contact')],
        ['icon' => 'fa-layer-group', 'label' => 'Find a service', 'url' => route('services.index')],
        ['icon' => 'fa-calendar-check', 'label' => 'Book a talk', 'url' => route('booking')],
        \App\Support\AiChat::enabled() ? ['icon' => 'fa-comment-dots', 'label' => 'Ask a question', 'url' => null] : null,
        $projects ? ['icon' => 'fa-folder-open', 'label' => 'See my work', 'url' => route('explore', ['type' => 'project'])] : null,
        $articles ? ['icon' => 'fa-book-open', 'label' => 'Read advice', 'url' => route('explore', ['type' => 'article'])] : null,
        ['icon' => 'fa-location-crosshairs', 'label' => 'Track a booking', 'url' => route('booking.track')],
    ]));
    $class = 'group flex w-20 flex-col items-center gap-2 rounded-2xl py-1 text-center text-xs leading-4 font-semibold sm:w-24 sm:text-sm sm:leading-5';
@endphp
<section aria-labelledby="start-guide" class="border-b border-line bg-white">
    <div class="container-site py-6 sm:py-8">
        <h2 id="start-guide" class="text-lg font-semibold tracking-tight sm:text-center sm:text-xl">{{ $heading }}</h2>
        <ul class="-mx-4 mt-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:justify-center sm:gap-4 [scrollbar-width:none]">
            @foreach ($choices as $choice)
                <li class="shrink-0">
                    @if ($choice['url'])
                        <a href="{{ $choice['url'] }}" class="{{ $class }}">
                    @else
                        <button type="button" data-chatbot-open aria-haspopup="dialog" class="{{ $class }}">
                    @endif
                        <span class="grid size-16 place-items-center rounded-full bg-brand-tint text-xl text-brand-dark ring-2 ring-brand/30 ring-offset-2 transition group-hover:bg-brand group-hover:text-white group-hover:ring-brand" aria-hidden="true"><i class="fa-solid {{ $choice['icon'] }}"></i></span>
                        {{ $choice['label'] }}
                    @if ($choice['url'])
                        </a>
                    @else
                        </button>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
