@props(['icon' => 'home'])

@switch($icon)
    @case('home')
        <x-lucide-house class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @case('pos')
        <x-lucide-monitor class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @case('shift')
        <x-lucide-clock class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @case('receipt')
        <x-lucide-receipt-text class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @case('box')
        <x-lucide-package class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @case('tag')
        <x-lucide-tag class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @case('stock')
        <x-lucide-warehouse class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @case('chart')
        <x-lucide-chart-column class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @case('users')
        <x-lucide-users class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @case('log')
        <x-lucide-list class="w-5 h-5 shrink-0" aria-hidden="true" />
        @break
    @default
        <x-lucide-settings class="w-5 h-5 shrink-0" aria-hidden="true" />
@endswitch
