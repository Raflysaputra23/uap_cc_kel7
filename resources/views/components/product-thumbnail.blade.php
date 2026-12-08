@props([
    'product',
    'size' => 'md',
])

@php
    $sizeMap = [
        'sm' => ['class' => 'w-10 h-10', 'px' => 40, 'text' => 'text-xs'],
        'md' => ['class' => 'w-12 h-12', 'px' => 48, 'text' => 'text-sm'],
        'lg' => ['class' => 'w-24 h-24', 'px' => 96, 'text' => 'text-2xl'],
    ];
    $config = $sizeMap[$size] ?? $sizeMap['md'];
    $imageUrl = $product->imageUrl();

    $source = trim((string) ($product->category?->name ?: $product->name ?: 'PR'));
    $words = preg_split('/\s+/u', $source, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($words) >= 2) {
        $initials = mb_strtoupper(mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1));
    } else {
        $initials = mb_strtoupper(mb_substr($source, 0, 2));
    }
@endphp

@if ($imageUrl)
    <img
        src="{{ $imageUrl }}"
        alt="{{ $product->name }}"
        width="{{ $config['px'] }}"
        height="{{ $config['px'] }}"
        class="{{ $config['class'] }} rounded-xl object-cover border border-slate-200 bg-white shrink-0"
    >
@else
    <div
        class="{{ $config['class'] }} rounded-xl border border-blue-200 bg-[#EFF6FF] text-[#005BA6] inline-flex items-center justify-center font-display font-bold tracking-wide select-none shrink-0 {{ $config['text'] }}"
        aria-hidden="true"
    >
        {{ $initials }}
    </div>
@endif
