@props([
    'study',
    'locale' => 'id',
    'eager' => false,
])
@php
    // Sampul case study (T6-06): WebP bila tersedia, lazy load kecuali gambar di atas lipatan,
    // dan width/height tetap agar tidak menggeser tata letak (CLS).
    $coverSrc = $study->coverUrl();
    $coverWebp = $study->coverWebpUrl();
@endphp
@if ($coverSrc !== null)
    <picture>
        @if ($coverWebp !== null)
            <source srcset="{{ $coverWebp }}" type="image/webp">
        @endif
        <img src="{{ $coverSrc }}"
             alt="{{ $study->localized('title', $locale) }}"
             width="1200"
             height="675"
             loading="{{ $eager ? 'eager' : 'lazy' }}"
             decoding="async"
             @if ($eager) fetchpriority="high" @endif
             {{ $attributes->merge(['class' => 'aspect-video w-full object-cover']) }}>
    </picture>
@endif
