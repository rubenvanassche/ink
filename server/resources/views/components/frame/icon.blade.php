@props(['name', 'mask' => false])
@php
    $icons = [
        'weather' => '<path d="M7 15a4 4 0 0 1 .5-8 5.5 5.5 0 0 1 10.6 1.6A3.3 3.3 0 0 1 17.5 15z"></path><path d="M9 18l-1 3M13 18l-1 3M17 18l-1 3"></path>',
        'umbrella' => '<path d="M12 3a9 9 0 0 1 9 9H3a9 9 0 0 1 9-9zM12 12v7a2 2 0 0 0 4 0"></path>',
        'sun' => '<circle cx="12" cy="12" r="4"></circle><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"></path>',
        'shirt' => '<path d="M8 3l4 3 4-3 5 4-3 3v11H6V10L3 7z"></path>',
        'wind' => '<path d="M3 9h11a3 3 0 1 0-3-3M3 14h15a3 3 0 1 1-3 3M3 19h7"></path>',
        'warning' => '<path d="M12 3l10 18H2zM12 10v5M12 18v.5"></path>',
        'uv' => '<circle cx="12" cy="13" r="4"></circle><path d="M12 3v3M4 13h2M18 13h2M6 7l1.5 1.5M18 7l-1.5 1.5M5 21h14"></path>',
        'cutlery' => '<path d="M6 3v7a2 2 0 0 0 4 0V3M8 3v18M17 3c-2 2-3 5-3 8h3v10"></path>',
        'moon' => '<path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"></path>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"></path>',
        'cake' => '<path d="M4 20h16v-7H4zM4 16c2 1.5 4 1.5 6 0s4-1.5 6 0 2 1 4 0M12 13V9M12 6v.5"></path>',
        'air' => '<circle cx="6" cy="7" r="1.3"></circle><circle cx="12" cy="5.5" r="1.3"></circle><circle cx="18" cy="8" r="1.3"></circle><circle cx="8.5" cy="12" r="1.3"></circle><circle cx="15" cy="13" r="1.3"></circle><circle cx="5" cy="17" r="1.3"></circle><circle cx="11" cy="18.5" r="1.3"></circle><circle cx="18" cy="17.5" r="1.3"></circle>',
        'pollen' => '<circle cx="12" cy="8" r="2"></circle><path d="M12 3v1.5M12 11.5V21M7.5 5.5l1.5 1M16.5 5.5l-1.5 1M7.5 10.5l1.5-1M16.5 10.5l-1.5-1M12 18c-2.5 0-4-1.5-4-4M12 16c2.5 0 4-1.5 4-4"></path>',
        'cart' => '<path d="M3 4h2l2.5 11h10l2-8H6.5"></path><circle cx="9" cy="19" r="1.5"></circle><circle cx="16" cy="19" r="1.5"></circle>',
        'battery' => '<path d="M5 8h12a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2zM21 11v3M6.5 11v3"></path>',
        'cake-small' => '<path d="M4 20h16v-7H4zM12 13V9M12 6v.5"></path>',
        'broom' => '<path d="M20 3l-8.5 8.5M9 9.5l5.5 5.5L9 20.5H3.5V15zM6.5 15.5l2 2M19 13v4M17 15h4"></path>',
    ];
@endphp
@if($mask)
    @php
        $svg = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'>{$icons[$name]}</svg>";
    @endphp
    <span {{ $attributes }} style="--mask: url('data:image/svg+xml;base64,{{ base64_encode($svg) }}')"></span>
@else
    <svg {{ $attributes }} viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$name] !!}</svg>
@endif
