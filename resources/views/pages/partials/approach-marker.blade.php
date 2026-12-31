<span aria-hidden="true" class="relative grid size-12 shrink-0 place-items-center rounded-full bg-brand text-lg font-bold text-white ring-6 ring-canvas">
    @if ($step['icon'])
        <i class="fa-solid {{ $step['icon'] }}"></i>
    @else
        {{ $loop->iteration }}
    @endif
</span>
