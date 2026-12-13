@props(['heading', 'subheading' => null, 'icon' => null, 'initials' => null])
<section class="rm-panel min-w-0">
    <header class="flex items-center gap-3 border-b border-line px-5 py-4 sm:px-6 sm:py-5">
        <span class="rm-account-symbol" aria-hidden="true">
            @if($initials !== null){{ $initials }}@elseif($icon)<flux:icon :icon="$icon" class="size-5" />@endif
        </span>
        <div class="min-w-0">
            <h2 class="rm-section-title">{{ $heading }}</h2>
            @if($subheading)<p class="mt-1 text-sm leading-5 text-muted">{{ $subheading }}</p>@endif
        </div>
    </header>
    <div class="p-5 sm:p-6">{{ $slot }}</div>
</section>
