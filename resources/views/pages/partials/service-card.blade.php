@php($imageUrl = $service->sampleImageUrl())
<article data-service-area="{{ $area }}" class="card-hover group relative flex flex-col overflow-hidden [&[hidden]]:hidden">
    {{-- Every card has the same media area, so rows line up with or without an image. --}}
    <div class="aspect-[16/10] shrink-0 overflow-hidden border-b border-line bg-brand-tint">
        @if ($imageUrl)
            <img src="{{ $imageUrl }}" alt="" loading="lazy" decoding="async" class="size-full object-cover transition duration-500 group-hover:scale-[1.04]">
        @else
            <span class="grid size-full place-items-center bg-linear-to-br from-brand-tint to-brand-tint-strong text-brand" aria-hidden="true"><i class="fa-solid fa-screwdriver-wrench text-3xl"></i></span>
        @endif
    </div>
    <div class="flex flex-1 flex-col p-5">
        @if ($areaName)
            <p class="mb-2 text-xs font-semibold text-brand">{{ $areaName }}</p>
        @endif
        <h3 class="text-base leading-snug font-semibold">
            <a class="after:absolute after:inset-0 after:content-[''] group-hover:text-brand-dark" href="{{ route('services.show', $service->slug) }}">{{ $service->name }}</a>
        </h3>
        <p class="mt-2 line-clamp-3 text-sm leading-6 text-muted">{{ $service->summary ?: $service->description }}</p>
        <div class="mt-auto pt-4">
            @if ($service->hasVisiblePrice() || $service->estimated_duration)
                <p class="mb-4 flex flex-wrap gap-1.5">
                    @if ($service->estimated_duration)<span class="chip bg-secondary-tint text-ink">{{ $service->estimated_duration }}</span>@endif
                    @if ($service->hasVisiblePrice())<span class="chip">{{ $service->publicPrice() }}</span>@endif
                </p>
            @endif
            <span class="link-arrow" aria-hidden="true">View details <i class="fa-solid fa-arrow-right text-xs"></i></span>
        </div>
    </div>
</article>
