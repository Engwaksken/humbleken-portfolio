@php
    $steps = $page['steps'];
    // A few steps without photos fit side by side; otherwise they alternate down a central line.
    $sideBySide = count($steps) <= 4 && collect($steps)->every(fn ($step) => ! $step['image_url']);
    $showPrinciples = $page['principles']['enabled'] && ! empty($page['principles']['items']);
@endphp
<x-layouts.site :title="$page['title'].' | '.$brandName" :description="$page['intro']">
    <x-page-hero :eyebrow="$page['eyebrow']" :title="$page['title']" :intro="$page['intro']" :intro-lines="$page['intro_lines']" :image="$page['image_url']" :image-alt="$page['image_alt']" :video="$page['video_url']" />

    @if ($steps)
        <section aria-labelledby="approach-steps" class="container-site section">
            <h2 id="approach-steps" class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ trans_choice('{1} How it works|[2,*] How it works, in :count steps', count($steps)) }}</h2>

            {{-- Below lg both layouts are one vertical timeline. Lines are borders so contrast modes keep them. --}}
            @if ($sideBySide)
                <ol data-timeline="row" @class(['mt-8 lg:mt-10 lg:grid lg:gap-6', ['', 'lg:grid-cols-1', 'lg:grid-cols-2', 'lg:grid-cols-3', 'lg:grid-cols-4'][count($steps)]])>
                    @foreach ($steps as $step)
                        <li data-reveal class="relative flex gap-4 pb-8 last:pb-0 sm:gap-6 lg:flex-col lg:pb-0">
                            @unless ($loop->last)
                                <span aria-hidden="true" class="absolute top-12 bottom-0 left-6 -ml-px border-l-2 border-brand/30 lg:top-6 lg:-right-6 lg:bottom-auto lg:left-12 lg:ml-0 lg:border-t-2 lg:border-l-0"></span>
                            @endunless
                            @include('pages.partials.approach-marker')
                            @include('pages.partials.approach-step', ['class' => 'flex-1'])
                        </li>
                    @endforeach
                </ol>
            @else
                <ol data-timeline="alternating" class="mt-8 lg:mt-12">
                    @foreach ($steps as $step)
                        <li data-reveal class="relative grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-4 pb-8 last:pb-0 sm:gap-x-6 lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] lg:items-center lg:gap-x-10 lg:pb-12">
                            @if (count($steps) > 1)
                                {{-- Each row draws its own part: from the first marker, through the middle rows, to the last marker. --}}
                                <span aria-hidden="true" @class([
                                    'absolute left-6 -ml-px border-l-2 border-brand/30 lg:left-1/2',
                                    'top-12 bottom-0' => ! $loop->last,
                                    'lg:top-[calc(50%-1.5rem)]' => $loop->first,
                                    'lg:top-0' => ! $loop->first,
                                    'max-lg:hidden lg:bottom-1/2' => $loop->last,
                                ])></span>
                            @endif
                            <div class="lg:col-start-2 lg:row-start-1">
                                @include('pages.partials.approach-marker')
                            </div>
                            @include('pages.partials.approach-step', ['class' => 'relative col-start-2 lg:row-start-1 '.($loop->odd ? 'lg:col-start-1' : 'lg:col-start-3')])
                            @if ($step['image_url'])
                                <img src="{{ $step['image_url'] }}" alt="" loading="lazy" decoding="async" @class(['relative col-start-2 aspect-[16/10] w-full rounded-2xl border border-line object-cover lg:row-start-1', $loop->odd ? 'lg:col-start-3' : 'lg:col-start-1'])>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endif

    <x-page-extras :page="$page" />

    @if ($showPrinciples)
        <section aria-labelledby="approach-principles" class="section border-y border-line bg-white">
            <div class="container-site">
                <h2 id="approach-principles" class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ $page['principles']['heading'] }}</h2>
                <ul @class(['section-body grid gap-8 sm:grid-cols-2', count($page['principles']['items']) === 4 ? 'lg:grid-cols-4' : 'lg:grid-cols-3'])>
                    @foreach ($page['principles']['items'] as $item)
                        <li>
                            <span aria-hidden="true" class="grid size-11 place-items-center rounded-xl bg-brand-tint text-brand"><i class="fa-solid {{ $item['icon'] }}"></i></span>
                            <h3 class="mt-4 font-semibold">{{ $item['heading'] }}</h3>
                            @if (filled($item['text']))
                                <p class="mt-2 leading-7 text-muted">{{ $item['text'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @if ($project)
        <section aria-labelledby="approach-example" class="container-site section">
            <h2 id="approach-example" class="text-2xl font-semibold tracking-tight sm:text-3xl">See it in practice</h2>
            <article @class(['card-hover group relative mt-6 overflow-hidden sm:mt-8', 'grid lg:grid-cols-2' => $project->sampleImageUrl()])>
                @if ($project->sampleImageUrl())
                    <img src="{{ $project->sampleImageUrl() }}" alt="" loading="lazy" decoding="async" class="aspect-[16/9] size-full object-cover">
                @endif
                <div class="flex flex-col justify-center p-6 sm:p-8 lg:p-10">
                    <h3 class="text-xl font-semibold sm:text-2xl">
                        <a href="{{ route('projects.show', ['project' => $project->slug]) }}" class="after:absolute after:inset-0 after:content-[''] group-hover:text-brand-dark">{{ $project->title }}</a>
                    </h3>
                    @if ($project->summary)
                        <p class="mt-3 leading-7 text-muted">{{ $project->summary }}</p>
                    @endif
                    <span class="link-arrow mt-5" aria-hidden="true">View case study <i class="fa-solid fa-arrow-right text-xs"></i></span>
                </div>
            </article>
        </section>
    @endif

    {{-- Space the banner away from the white band when no project sits between them. --}}
    <x-cta-band :title="$page['cta']['title']" :text="$page['cta']['text']" :class="$showPrinciples && ! $project ? 'section-top' : ''" />
</x-layouts.site>
