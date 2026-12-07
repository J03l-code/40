@props(['size' => 'md', 'showSlogan' => false])

@php
    $brandName = b40_setting('brand_name', config('b40.brand.name', 'J40'));
    $brandSlogan = b40_setting('brand_slogan', config('b40.brand.slogan'));
    $dims = match($size) {
        'sm' => 'h-8 w-8 text-xs',
        'lg' => 'h-12 w-12 text-base',
        default => 'h-10 w-10 text-sm',
    };
@endphp

<div {{ $attributes->merge(['class' => 'inline-flex items-center gap-3']) }}>
    <div class="{{ $dims }} relative flex items-center justify-center rounded-xl bg-[#123B2B] text-[#F7F7F2] shadow-sm ring-1 ring-[#D4AF37]/60 font-extrabold tracking-tight">
        <svg viewBox="0 0 36 36" class="h-full w-full p-1" aria-hidden="true">
            <rect x="3" y="2" width="30" height="32" rx="6" fill="#16583D" stroke="#D4AF37" stroke-width="1.6"/>
            <path d="M18 6 L22 11 L18 16 L14 11 Z" fill="#D4AF37"/>
            <text x="18" y="28" text-anchor="middle" font-size="11.5" font-weight="800" fill="#F7F7F2" font-family="system-ui, sans-serif">40</text>
        </svg>
    </div>
    <div class="leading-tight">
        <span class="block text-lg font-extrabold tracking-tight text-[#172E24] dark:text-[#F7F7F2]">{{ $brandName }}</span>
        @if($showSlogan)
            <span class="block text-xs text-[#16583D] dark:text-[#D4AF37] font-medium">{{ $brandSlogan }}</span>
        @endif
    </div>
</div>
