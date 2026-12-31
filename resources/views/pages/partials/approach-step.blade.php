<div class="card flex min-w-0 flex-col p-5 sm:p-6 {{ $class }}">
    <p class="text-xs font-bold tracking-widest text-brand uppercase">Step {{ $loop->iteration }}</p>
    @if ($step['title'])
        <h3 class="mt-2 text-xl font-semibold">{{ $step['title'] }}</h3>
    @endif
    <p @class(['mt-2 leading-7', 'text-muted' => $step['title']])>{{ $step['text'] }}</p>
    @if ($step['outcome'])
        <div class="mt-auto pt-5">
            <p class="rounded-xl bg-brand-tint px-4 py-3 text-sm leading-6">
                <span class="block font-semibold text-brand-dark">You get</span>
                {{ $step['outcome'] }}
            </p>
        </div>
    @endif
</div>
