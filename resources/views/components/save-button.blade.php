{{-- Bookmark button. Saved items stay in the visitor's browser (resources/js/explore.js), which also reveals the button. --}}
@props(['key', 'title'])
<button type="button" hidden aria-pressed="false" aria-label="Save {{ $title }}" title="Save"
    data-save-item="{{ $key }}"
    {{ $attributes->class('feed-action') }}>
    <i class="fa-regular fa-bookmark" aria-hidden="true" data-save-icon></i>
    <span data-save-label>Save</span>
</button>
