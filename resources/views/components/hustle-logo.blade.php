@props([
    'variant' => 'icon',
    'animated' => false,
    'sizeClass' => 'h-9 w-9',
])
@php
    $uid = 'hos-' . substr(md5(uniqid((string) mt_rand(), true)), 0, 8);
@endphp

@if ($variant === 'wordmark')
    <div {{ $attributes->merge(['class' => 'inline-flex items-center select-none font-sans']) }}>
        <span class="relative inline-flex items-center leading-none tracking-tight">
            {{-- Monogram "H" Letter Starting Wordmark (Negative-Space Mask + S-Ribbon Swoosh) --}}
            <svg
                class="h-[1.02em] w-[1.04em] -mr-[0.03em] shrink-0 overflow-visible"
                viewBox="80 116 336 276"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
                aria-hidden="true"
            >
                <defs>
                    <linearGradient id="{{ $uid }}-lp" x1="25%" y1="0%" x2="75%" y2="100%">
                        <stop offset="0%" stop-color="#FFFFFF" />
                        <stop offset="55%" stop-color="#E2E8F0" />
                        <stop offset="100%" stop-color="#94A3B8" />
                    </linearGradient>
                    <linearGradient id="{{ $uid }}-rp" x1="25%" y1="0%" x2="75%" y2="100%">
                        <stop offset="0%" stop-color="#CCFBF1" />
                        <stop offset="48%" stop-color="#5EEAD4" />
                        <stop offset="100%" stop-color="#2DD4BF" />
                    </linearGradient>
                    <linearGradient id="{{ $uid }}-rb" x1="10%" y1="85%" x2="95%" y2="15%">
                        <stop offset="0%" stop-color="#94A3B8" />
                        <stop offset="42%" stop-color="#FFFFFF" />
                        <stop offset="72%" stop-color="#99F6E4" />
                        <stop offset="100%" stop-color="#2DD4BF" />
                    </linearGradient>
                    <mask id="{{ $uid }}-wm-cut">
                        <rect x="60" y="90" width="390" height="330" fill="#FFFFFF" />
                        <path
                            d="M94 348C124 256 196 250 256 248C318 246 368 214 398 140"
                            stroke="#000000"
                            stroke-width="64"
                            stroke-linecap="round"
                            fill="none"
                        />
                    </mask>
                </defs>

                <g mask="url(#{{ $uid }}-wm-cut)">
                    <rect x="148" y="132" width="54" height="248" rx="12" fill="url(#{{ $uid }}-lp)" />
                    <rect x="310" y="132" width="54" height="248" rx="12" fill="url(#{{ $uid }}-rp)" />
                </g>

                <path
                    d="M94 348C124 256 196 250 256 248C318 246 368 214 398 140"
                    stroke="url(#{{ $uid }}-rb)"
                    stroke-width="36"
                    stroke-linecap="round"
                />
                <path
                    d="M98 345C126 258 197 252 256 250C315 248 364 218 394 146"
                    stroke="#FFFFFF"
                    stroke-opacity="0.6"
                    stroke-width="7"
                    stroke-linecap="round"
                />
            </svg>

            <span class="font-bold text-white">ustle</span><span class="font-medium text-[#34D399]">OS</span>

            {{-- Two 4-Point Sparkles Above Upper-Right of "S" --}}
            <svg
                class="h-[0.72em] w-[0.72em] -ml-[0.04em] -mt-[0.58em] shrink-0 overflow-visible"
                viewBox="0 0 64 64"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
                aria-hidden="true"
            >
                <path
                    d="M24 14L29.5 28.5L44 34L29.5 39.5L24 54L18.5 39.5L4 34L18.5 28.5L24 14Z"
                    fill="#ECFEFF"
                    @if ($animated) class="hustle-sparkle-pop" @endif
                />
                <path
                    d="M48 4L50.8 11.2L58 14L50.8 16.8L48 24L45.2 16.8L38 14L45.2 11.2L48 4Z"
                    fill="#99F6E4"
                    @if ($animated) class="hustle-sparkle-pop-delay" @endif
                />
            </svg>
        </span>
    </div>
@else
    <svg
        {{ $attributes->merge(['class' => "{$sizeClass} select-none"]) }}
        viewBox="0 0 512 512"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <defs>
            <linearGradient id="{{ $uid }}-bg" x1="10%" y1="5%" x2="90%" y2="95%">
                <stop offset="0%" stop-color="#222933" />
                <stop offset="100%" stop-color="#0B0E14" />
            </linearGradient>
            <radialGradient id="{{ $uid }}-aura" cx="68%" cy="54%" r="44%">
                <stop offset="0%" stop-color="#2DD4BF" stop-opacity="0.38" />
                <stop offset="55%" stop-color="#10B981" stop-opacity="0.12" />
                <stop offset="100%" stop-color="#0B0E14" stop-opacity="0" />
            </radialGradient>
            <linearGradient id="{{ $uid }}-border" x1="8%" y1="6%" x2="92%" y2="94%">
                <stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.28" />
                <stop offset="50%" stop-color="#FFFFFF" stop-opacity="0.08" />
                <stop offset="100%" stop-color="#2DD4BF" stop-opacity="0.28" />
            </linearGradient>
            <linearGradient id="{{ $uid }}-lp" x1="25%" y1="0%" x2="75%" y2="100%">
                <stop offset="0%" stop-color="#FFFFFF" />
                <stop offset="55%" stop-color="#E2E8F0" />
                <stop offset="100%" stop-color="#94A3B8" />
            </linearGradient>
            <linearGradient id="{{ $uid }}-rp" x1="25%" y1="0%" x2="75%" y2="100%">
                <stop offset="0%" stop-color="#CCFBF1" />
                <stop offset="48%" stop-color="#5EEAD4" />
                <stop offset="100%" stop-color="#2DD4BF" />
            </linearGradient>
            <linearGradient id="{{ $uid }}-rb" x1="12%" y1="84%" x2="90%" y2="16%">
                <stop offset="0%" stop-color="#94A3B8" />
                <stop offset="42%" stop-color="#FFFFFF" />
                <stop offset="72%" stop-color="#99F6E4" />
                <stop offset="100%" stop-color="#2DD4BF" />
            </linearGradient>
            <filter id="{{ $uid }}-glow" x="-30%" y="-30%" width="160%" height="160%">
                <feGaussianBlur stdDeviation="10" result="blur" />
                <feMerge>
                    <feMergeNode in="blur" />
                    <feMergeNode in="SourceGraphic" />
                </feMerge>
            </filter>
            <mask id="{{ $uid }}-cutout">
                <rect width="512" height="512" fill="#FFFFFF" />
                <path
                    d="M94 348C124 256 196 250 256 248C318 246 368 214 398 140"
                    stroke="#000000"
                    stroke-width="64"
                    stroke-linecap="round"
                    fill="none"
                />
            </mask>
        </defs>

        <rect x="12" y="12" width="488" height="488" rx="108" fill="url(#{{ $uid }}-bg)" />
        <rect x="12" y="12" width="488" height="488" rx="108" fill="url(#{{ $uid }}-aura)" />
        <rect x="13.5" y="13.5" width="485" height="485" rx="106.5" stroke="url(#{{ $uid }}-border)" stroke-width="3" />

        <rect x="308" y="142" width="60" height="240" rx="14" fill="#2DD4BF" opacity="0.34" filter="url(#{{ $uid }}-glow)" />

        <g mask="url(#{{ $uid }}-cutout)">
            <rect x="148" y="132" width="54" height="248" rx="12" fill="url(#{{ $uid }}-lp)" />
            <rect x="310" y="132" width="54" height="248" rx="12" fill="url(#{{ $uid }}-rp)" />
        </g>

        <path
            d="M94 348C124 256 196 250 256 248C318 246 368 214 398 140"
            stroke="url(#{{ $uid }}-rb)"
            stroke-width="36"
            stroke-linecap="round"
            filter="url(#{{ $uid }}-glow)"
            @if ($animated) class="hustle-logo-trace" @endif
        />
        <path
            d="M98 345C126 258 197 252 256 250C315 248 364 218 394 146"
            stroke="#FFFFFF"
            stroke-opacity="0.62"
            stroke-width="7.5"
            stroke-linecap="round"
            @if ($animated) class="hustle-logo-trace" @endif
        />

        <path
            d="M394 94L402.5 117.5L426 126L402.5 134.5L394 158L385.5 134.5L362 126L385.5 117.5L394 94Z"
            fill="#ECFEFF"
            filter="url(#{{ $uid }}-glow)"
            @if ($animated) class="hustle-sparkle-pop" @endif
        />
        <path
            d="M428 76L432.2 87.8L444 92L432.2 96.2L428 108L423.8 96.2L412 92L423.8 87.8L428 76Z"
            fill="#99F6E4"
            @if ($animated) class="hustle-sparkle-pop-delay" @endif
        />
    </svg>
@endif
