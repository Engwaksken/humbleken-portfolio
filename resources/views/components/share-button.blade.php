{{-- Opens the device's share sheet, or copies the link where there is none (resources/js/explore.js). --}}
@props(['url', 'title'])
<button type="button" hidden aria-label="Share {{ $title }}" title="Share"
    data-share-url="{{ $url }}" data-share-title="{{ $title }}"
    {{ $attributes->class('feed-action') }}>
    <i class="fa-solid fa-share-nodes" aria-hidden="true"></i>
    <span data-share-label>Share</span>
</button>
