<?php
declare(strict_types=1);

/**
 * Icon khusus "tangan menengadah ke atas dengan kardus melayang di atas tangan"
 * menggantikan icon keranjang belanja.
 */
function svgHandBox(string $class = 'icon-hand-box'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
        . '<g class="floating-box">'
        . '<path d="M32 7L47 15V29L32 37L17 29V15L32 7Z" fill="#E8EDF2" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round"/>'
        . '<path d="M17 15L32 23L47 15" stroke="currentColor" stroke-width="2.3" stroke-linejoin="round"/>'
        . '<path d="M32 23V37" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"/>'
        . '<path d="M24.5 11L39.5 19" stroke="currentColor" stroke-width="2" stroke-linecap="round" opacity="0.65"/>'
        . '</g>'
        . '<path d="M8 46.5C11.5 43 16 42.5 21 44.5L32.5 47.5C35.2 48.2 38.2 46.8 39 44.5C39.6 42.8 38.4 41.2 36.4 40.7L28 38.6" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<path d="M38.5 43.2L50.5 39.2C53 38.3 55.6 39.6 56.2 41.8C56.8 43.8 55.5 45.8 53.3 46.8L35.2 54.4C31.5 56 27.2 56.1 23.4 54.7L8 49" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<path d="M8 45V53" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/>'
        . '</svg>';
}

/**
 * Icon pintu keluar untuk tombol Logout di navbar kanan
 */
function svgLogoutDoor(string $class = 'icon-nav'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<path d="M13 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h7"/>'
        . '<path d="M16 16l4-4-4-4"/>'
        . '<path d="M9 12h11"/>'
        . '</svg>';
}

function svgLoginDoor(string $class = 'icon-nav'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<path d="M11 4h7a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-7"/>'
        . '<path d="M11 16l4-4-4-4"/>'
        . '<path d="M3 12h12"/>'
        . '</svg>';
}

function svgUserPlus(string $class = 'icon-nav'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<circle cx="9" cy="8" r="4"/>'
        . '<path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/>'
        . '<path d="M19 8v6M16 11h6"/>'
        . '</svg>';
}

function svgSearch(string $class = 'icon-sm'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<circle cx="11" cy="11" r="7"/>'
        . '<path d="m20 20-3.8-3.8"/>'
        . '</svg>';
}

function svgCategoryIcon(string $category, string $class = 'item-svg'): string
{
    return match ($category) {
        'Elektronik' => '<svg class="' . e($class) . '" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="10" y="14" width="44" height="28" rx="3"/><path d="M4 46h56"/><path d="M26 42h12"/></svg>',
        'Piring-piringan' => '<svg class="' . e($class) . '" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="32" cy="32" r="22"/><circle cx="32" cy="32" r="13"/><path d="M14 50c4 3 10 5 18 5s14-2 18-5"/></svg>',
        'Photography' => '<svg class="' . e($class) . '" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 22a4 4 0 0 1 4-4h8l4-6h16l4 6h8a4 4 0 0 1 4 4v26a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4V22Z"/><circle cx="32" cy="35" r="10"/><circle cx="47" cy="26" r="2"/></svg>',
        'Rak Pajangan' => '<svg class="' . e($class) . '" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="14" y="8" width="36" height="48" rx="3"/><path d="M14 24h36M14 40h36"/><rect x="23" y="13" width="18" height="11" rx="2"/><rect x="20" y="29" width="10" height="11" rx="1.5"/><rect x="34" y="29" width="10" height="11" rx="1.5"/></svg>',
        'Tiang Bendera' => '<svg class="' . e($class) . '" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 56h32"/><path d="M22 56v-4h20v4"/><path d="M32 52V10"/><circle cx="32" cy="8" r="2.5"/><path d="M32 13h18l-4 7 4 7H32"/></svg>',
        default => '<svg class="' . e($class) . '" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M32 8L54 20V44L32 56L10 44V20L32 8Z"/><path d="M10 20L32 32L54 20"/><path d="M32 32V56"/></svg>',
    };
}
