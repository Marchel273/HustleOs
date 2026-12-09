<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#101722">
    <meta name="description" content="HustleOS Space — Portal produktivitas pribadi: Keuangan Safe-to-Spend, WhatsApp Hub, Freelance Radar, dan Activity Gabut.">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="HustleOS">

    <title>{{ $title ?? 'HustleOS Space — Personal Productivity Portal' }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />

    <link rel="manifest" href="/manifest.json?v=3">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg?v=3">
    <link rel="icon" type="image/x-icon" href="/favicon.ico?v=3">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/hustleos-192.png">
    <link rel="apple-touch-icon" href="/icons/hustleos-192.png">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="relative min-h-screen clay-canvas bg-[#161D26] font-sans text-slate-100 antialiased selection:bg-emerald-500/25 selection:text-emerald-100">
    {{-- Scroll-reactive soft matte Claymorphism ambient aura --}}
    <div aria-hidden="true" class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
        <div data-parallax-speed="-0.12" class="aurora-parallax absolute -top-36 left-1/3">
            <div class="animate-aurora-a h-[30rem] w-[30rem] rounded-full bg-emerald-500/10 blur-[145px]"></div>
        </div>
        <div data-parallax-speed="0.09" class="aurora-parallax absolute -bottom-32 -left-24">
            <div class="animate-aurora-b h-[26rem] w-[26rem] rounded-full bg-sky-500/8 blur-[135px]"></div>
        </div>
        <div data-parallax-speed="-0.07" class="aurora-parallax absolute top-1/2 -right-28">
            <div class="animate-aurora-a h-80 w-80 rounded-full bg-teal-500/8 blur-[125px]"></div>
        </div>
    </div>

    {{ $slot ?? '' }}
    @yield('content')
</body>
</html>
