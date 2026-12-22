@props(['src'])
{{-- Decorative and silent. resources/js/hero-video.js starts it, unless the visitor prefers less motion or data. --}}
<video data-hero-video src="{{ $src }}" muted loop playsinline preload="none" aria-hidden="true" tabindex="-1" disablepictureinpicture
    class="absolute inset-0 -z-10 h-full w-full object-cover opacity-0 transition-opacity duration-700"></video>
<button type="button" hidden data-hero-video-toggle aria-label="Pause background video"
    class="absolute top-3 right-3 z-10 grid size-10 place-items-center rounded-full bg-black/45 text-white transition hover:bg-black/65 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:top-4 sm:right-4">
    <i class="fa-solid fa-pause text-sm" aria-hidden="true" data-hero-video-pause></i>
    <i class="fa-solid fa-play hidden text-sm" aria-hidden="true" data-hero-video-play></i>
</button>
