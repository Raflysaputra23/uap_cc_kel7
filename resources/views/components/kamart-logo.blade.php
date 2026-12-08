@props([
    'showWordmark' => true,
    'size' => 'md',
    'setting' => null,
    'compact' => false,
])

@php
    $storeSetting = $setting ?? \App\Models\StoreSetting::current();
    $logoUrl = $storeSetting->logoUrl();

    $sizeClasses = match ($size) {
        'sm' => 'w-9 h-9',
        'lg' => 'w-14 h-14',
        default => 'w-10 h-10',
    };

    $pixelSize = match ($size) {
        'sm' => 36,
        'lg' => 56,
        default => 40,
    };
@endphp

<div {{ $attributes->merge(['class' => 'inline-flex items-center gap-3 min-w-0']) }}>
    
    @if ($logoUrl)
        <img
            src="{{ $logoUrl }}"
            alt="{{ $showWordmark ? '' : $storeSetting->store_name }}"
            width="{{ $pixelSize }}"
            height="{{ $pixelSize }}"
            class="{{ $sizeClasses }} rounded-lg object-cover shrink-0 bg-transparent"
            onerror="this.onerror=null; this.src='/icons/icon-192.png?v=4';"
        >
    @else
        <img
            src="/icons/icon-192.png?v=4"
            alt="{{ ($showWordmark && ! $compact) ? '' : $storeSetting->store_name }}"
            width="{{ $pixelSize }}"
            height="{{ $pixelSize }}"
            class="{{ $sizeClasses }} rounded-full object-contain shrink-0"
            @if ($showWordmark && ! $compact)
                aria-hidden="true"
            @endif
        >
    @endif

    @if ($showWordmark && ! $compact)
        <div class="min-w-0">
            <span class="block font-display text-base font-bold tracking-tight text-slate-900 truncate">
                {{ $storeSetting->store_name }}
            </span>
            <span class="block text-xs font-medium text-slate-600 truncate">
                Business Center POS
            </span>
        </div>
    @endif
</div>
