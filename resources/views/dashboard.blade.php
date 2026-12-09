@extends('layouts.app')

@section('content')
<x-hustle-boot
    target-label="ENTERING WORKSPACE"
    :requires-lock="$pinEnabled"
    :lock-endpoint="route('security.lock')"
    :lock-screen-url="route('lock.show')"
/>

@php
    $initialReplies = $replyQueues->map(fn ($item): array => $item->toQueuePayload())->values()->all();

    $initialBotSettings = [
        'bot_enabled' => $chatbotSettings->bot_enabled,
        'afk_mode' => $chatbotSettings->afk_mode,
        'ignore_groups' => $chatbotSettings->ignore_groups,
        'cooldown_minutes' => $chatbotSettings->cooldown_minutes,
    ];

    $initialChatbotRules = $chatbotRules->map(fn ($rule): array => [
        'id' => $rule->id,
        'name' => $rule->name,
        'trigger_type' => $rule->trigger_type->value,
        'trigger_label' => $rule->trigger_type->label(),
        'keywords' => $rule->keywords,
        'reply_text' => $rule->reply_text,
        'is_active' => $rule->is_active,
        'hit_count' => $rule->hit_count,
    ])->values()->all();

    $initialJobs = $freelanceJobs;

    $initialRadarSettings = [
        'target_keywords' => $radarSetting->target_keywords ?? '',
        'blocked_keywords' => $radarSetting->blocked_keywords ?? '',
        'whatsapp_alerts_enabled' => $radarSetting->whatsapp_alerts_enabled,
        'alert_phone_number' => $radarSetting->alert_phone_number ?? '',
        'only_fresh_under_hours' => $radarSetting->only_fresh_under_hours,
        'min_match_score' => $radarSetting->min_match_score,
        'follow_up_after_days' => $radarSetting->follow_up_after_days,
    ];

    $activityCandidates = $activities->map(fn ($activity): array => [
        'id' => $activity->id,
        'title' => $activity->title,
        'category' => $activity->category->value,
        'category_label' => $activity->category->label(),
        'duration_mins' => $activity->duration_mins,
        'reward_mins' => $activity->reward_mins,
    ])->values()->all();

    $budgetSpendRatio = $budgetSummary['jatah_hari_ini'] > 0
        ? min(100, (int) round(($budgetSummary['pengeluaran_hari_ini'] / $budgetSummary['jatah_hari_ini']) * 100))
        : ($budgetSummary['pengeluaran_hari_ini'] > 0 ? 100 : 0);

    $doneRoutinesCount = $routines->filter(fn ($r) => $r->isCompletedToday())->count();
    $totalRoutinesCount = $routines->count();

    $financeTimeline = $recentTransactions
        ->concat($wishlistItems)
        ->sortByDesc(fn ($tx) => $tx->created_at?->getTimestamp() ?? 0)
        ->values();
@endphp

<div
    x-data="spaceWorkspace({
        initialSection: @js($activeSection),
        doneRoutines: {{ $doneRoutinesCount }},
        totalRoutines: {{ $totalRoutinesCount }},
        replyCount: {{ count($initialReplies) }},
        newJobsCount: {{ $newJobsCount }},
        pinEnabled: @js($pinEnabled),
        replies: @js($initialReplies),
        jobs: @js($initialJobs)
    })"
    @keydown.window.ctrl.k.prevent="commandOpen = !commandOpen"
    @keydown.window.meta.k.prevent="commandOpen = !commandOpen"
    @keydown.window.escape="commandOpen = false; mobileSidebar = false; securityModalOpen = false"
    @toast.window="showToast($event.detail.message, $event.detail.type || 'success')"
    @routine-sync.window="doneRoutines = $event.detail.done"
    @reply-sync.window="replyCount = $event.detail.count"
    @jobs-sync.window="newJobsCount = $event.detail.newCount"
    class="hustle-app-shell min-h-screen flex flex-col lg:flex-row"
>
    {{-- Toast Notification --}}
    <div
        x-cloak
        x-show="toast.visible"
        x-transition:enter="transition ease-out duration-250"
        x-transition:enter-start="opacity-0 translate-y-3 scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-2 scale-95"
        class="fixed bottom-20 lg:bottom-5 right-4 left-4 sm:left-auto sm:max-w-sm z-50 rounded-2xl border px-4 py-3 text-sm font-medium shadow-2xl backdrop-blur-xl"
        :class="{
            'bg-emerald-950/95 border-emerald-500/40 text-emerald-200': toast.type === 'success',
            'bg-amber-950/95 border-amber-500/40 text-amber-200': toast.type === 'warning',
            'bg-rose-950/95 border-rose-500/40 text-rose-200': toast.type === 'error',
        }"
    >
        <div class="flex items-center justify-between gap-3">
            <span x-text="toast.message"></span>
            <button type="button" @click="toast.visible = false" class="text-xs opacity-70 hover:opacity-100 cursor-pointer" aria-label="Tutup notifikasi">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    </div>

    {{-- Mobile Drawer Overlay --}}
    <div
        x-cloak
        x-show="mobileSidebar"
        x-transition.opacity
        @click="mobileSidebar = false"
        class="fixed inset-0 z-40 bg-black/70 backdrop-blur-sm lg:hidden"
    ></div>

    {{-- LEFT SIDEBAR (CLAYMORPHISM NAVIGATION SHELL) --}}
    <aside
        :class="mobileSidebar ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
        class="clay-sidebar fixed inset-y-0 left-0 z-50 flex w-64 flex-col justify-between p-3.5 backdrop-blur-xl transition-transform duration-200"
    >
        <div class="space-y-4">
            {{-- Brand --}}
            <div class="flex items-center justify-between px-1">
                <a href="{{ route('dashboard.index') }}" @click.prevent="navigate('portal', '{{ route('dashboard.index') }}')" class="group flex items-center gap-2.5">
                    <x-hustle-logo
                        variant="icon"
                        sizeClass="h-9 w-9"
                        class="shrink-0 shadow-lg shadow-teal-950/40 transition-transform duration-300 ease-[cubic-bezier(0.34,1.56,0.64,1)] group-hover:scale-110 group-hover:-rotate-3 group-active:scale-95"
                    />
                    <div>
                        <span class="block text-sm tracking-tight">
                            <span class="font-bold text-white">Hustle</span><span class="font-medium text-[#34D399]">OS</span><span class="ml-1 font-medium text-slate-400 text-xs">Space</span>
                        </span>
                        <span class="block text-[10px] text-slate-400">Personal Command Hub</span>
                    </div>
                </a>
                <button type="button" @click="mobileSidebar = false" class="lg:hidden text-slate-400 hover:text-white cursor-pointer" aria-label="Tutup menu">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            {{-- Signature Tactile Dark Clay CTA Button --}}
            <button
                type="button"
                @click="commandOpen = true; mobileSidebar = false"
                class="clay-pill flex w-full items-center justify-center gap-2 rounded-2xl px-4 py-2.5 text-sm font-bold text-white hover:border-white/25 cursor-pointer"
            >
                <i class="fa-solid fa-plus text-xs"></i>
                <span>Aksi Cepat</span>
            </button>

            {{-- Sidebar Navigation with Mint Glow Clay Pills --}}
            <nav
                aria-label="Navigasi Utama"
                class="space-y-1.5"
            >
                <a
                    href="{{ route('dashboard.index') }}"
                    @click.prevent="navigate('portal', '{{ route('dashboard.index') }}')"
                    :class="activeSection === 'portal'
                        ? 'clay-nav-active text-white'
                        : 'text-slate-400 border border-transparent hover:bg-white/[0.04] hover:text-slate-100'"
                    class="flex items-center justify-between gap-1.5 rounded-2xl px-2.5 py-2.5 text-[11.5px] font-semibold transition-all duration-200"
                >
                    <span class="flex items-center gap-2 whitespace-nowrap min-w-0">
                        <i class="fa-solid fa-house w-4 shrink-0 text-center text-amber-400"></i>
                        <span class="truncate">Beranda Portal</span>
                    </span>
                    <span x-show="activeSection === 'portal'" class="h-2 w-2 shrink-0 rounded-full bg-amber-400 shadow-[0_0_8px_rgba(251,191,36,0.85)]"></span>
                </a>

                <a
                    href="{{ route('dashboard.keuangan') }}"
                    @click.prevent="navigate('keuangan', '{{ route('dashboard.keuangan') }}')"
                    :class="activeSection === 'keuangan'
                        ? 'clay-nav-active text-white'
                        : 'text-slate-400 border border-transparent hover:bg-white/[0.04] hover:text-slate-100'"
                    class="flex items-center justify-between gap-1.5 rounded-2xl px-2.5 py-2.5 text-[11.5px] font-semibold transition-all duration-200"
                >
                    <span class="flex items-center gap-2 whitespace-nowrap min-w-0">
                        <i class="fa-solid fa-wallet w-4 shrink-0 text-center text-emerald-400"></i>
                        <span class="truncate">Dashboard Keuangan</span>
                    </span>
                    <span class="flex items-center gap-1.5 shrink-0">
                        <span class="clay-pill rounded-full px-2 py-0.5 text-[10px] font-bold {{ $budgetSummary['is_over_budget_today'] ? 'text-rose-300' : 'text-emerald-300' }}">
                            {{ $budgetSummary['is_over_budget_today'] ? 'Rem' : 'Safe' }}
                        </span>
                        <span x-show="activeSection === 'keuangan'" class="h-2 w-2 rounded-full bg-amber-400 shadow-[0_0_8px_rgba(251,191,36,0.85)]"></span>
                    </span>
                </a>

                <a
                    href="{{ route('dashboard.whatsapp') }}"
                    @click.prevent="navigate('whatsapp', '{{ route('dashboard.whatsapp') }}')"
                    :class="activeSection === 'whatsapp'
                        ? 'clay-nav-active text-white'
                        : 'text-slate-400 border border-transparent hover:bg-white/[0.04] hover:text-slate-100'"
                    class="flex items-center justify-between gap-1.5 rounded-2xl px-2.5 py-2.5 text-[11.5px] font-semibold transition-all duration-200"
                >
                    <span class="flex items-center gap-2 whitespace-nowrap min-w-0">
                        <i class="fa-brands fa-whatsapp w-4 shrink-0 text-center text-sm text-emerald-400"></i>
                        <span class="truncate">Dashboard WhatsApp</span>
                    </span>
                    <span class="flex items-center gap-1.5 shrink-0">
                        <span x-show="replyCount > 0" class="clay-pill rounded-full px-2 py-0.5 text-[10px] font-bold text-amber-300" x-text="replyCount"></span>
                        <span x-show="activeSection === 'whatsapp'" class="h-2 w-2 rounded-full bg-amber-400 shadow-[0_0_8px_rgba(251,191,36,0.85)]"></span>
                    </span>
                </a>

                <a
                    href="{{ route('dashboard.freelance') }}"
                    @click.prevent="navigate('freelance', '{{ route('dashboard.freelance') }}')"
                    :class="activeSection === 'freelance'
                        ? 'clay-nav-active text-white'
                        : 'text-slate-400 border border-transparent hover:bg-white/[0.04] hover:text-slate-100'"
                    class="flex items-center justify-between gap-1.5 rounded-2xl px-2.5 py-2.5 text-[11.5px] font-semibold transition-all duration-200"
                >
                    <span class="flex items-center gap-2 whitespace-nowrap min-w-0">
                        <i class="fa-solid fa-briefcase w-4 shrink-0 text-center text-sky-400"></i>
                        <span class="truncate">Dashboard Freelance</span>
                    </span>
                    <span class="flex items-center gap-1.5 shrink-0">
                        <span x-show="newJobsCount > 0" class="clay-pill rounded-full px-2 py-0.5 text-[10px] font-bold text-amber-300" x-text="newJobsCount"></span>
                        <span x-show="activeSection === 'freelance'" class="h-2 w-2 rounded-full bg-amber-400 shadow-[0_0_8px_rgba(251,191,36,0.85)]"></span>
                    </span>
                </a>
            </nav>

            {{-- Quick Trigger to Activity Gabut --}}
            <div class="border-t border-white/[0.06] pt-4">
                <button
                    type="button"
                    @click="openGabutFromAnywhere()"
                    class="clay-pill flex w-full items-center justify-between rounded-2xl px-3.5 py-2.5 text-xs font-semibold text-slate-200 hover:text-white cursor-pointer whitespace-nowrap"
                >
                    <span class="flex items-center gap-2">
                        <i class="fa-solid fa-dice text-amber-300"></i>
                        <span>Lagi Gabut? Putar</span>
                    </span>
                    <i class="fa-solid fa-arrow-up-right-from-square text-[10px] text-slate-400"></i>
                </button>
            </div>
        </div>

        {{-- Bottom Sidebar Meter (Recessed Clay Inset) --}}
        <div class="clay-inset rounded-2xl p-3.5 space-y-2.5">
            <div class="flex items-center justify-between text-xs">
                <span class="font-semibold text-slate-200">Rutinitas Harian</span>
                <span class="font-mono text-[11px] font-bold text-amber-400" x-text="`${routinePercent}%`"></span>
            </div>
            <div class="h-2 w-full overflow-hidden rounded-full bg-[#0c1017] p-0.5">
                <div
                    class="h-full rounded-full bg-gradient-to-r from-[#34D399] to-teal-300 shadow-[0_0_8px_rgba(52,211,153,0.45)] transition-all duration-500"
                    :style="`width: ${routinePercent}%`"
                ></div>
            </div>
            <div class="flex items-center justify-between text-[11px] text-slate-400">
                <span x-text="`${doneRoutines} dari ${totalRoutines} selesai`"></span>
                <span class="font-semibold {{ $budgetSummary['is_over_budget_today'] ? 'text-rose-400' : 'text-[#34D399]' }}">
                    Rp {{ number_format($budgetSummary['jatah_hari_ini'], 0, ',', '.') }}/hr
                </span>
            </div>
        </div>
    </aside>

    {{-- MAIN WORKSPACE COLUMN --}}
    <div class="flex-1 lg:pl-64 flex flex-col min-w-0 pb-20 lg:pb-10">

        {{-- WORKSPACE TOP HEADER BAR WITH CLAY SEARCH & CAPSULES --}}
        <header id="workspace-header" class="workspace-header sticky top-0 z-30 border-b border-white/[0.06] bg-[#161D26]/90 px-4 py-3 backdrop-blur-xl sm:px-6">
            <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-0 h-[2px] overflow-hidden bg-white/[0.04]">
                <div class="scroll-progress-bar h-full w-full bg-gradient-to-r from-emerald-400 via-teal-300 to-amber-400"></div>
            </div>
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        @click="mobileSidebar = true"
                        class="clay-pill inline-flex h-9 w-9 items-center justify-center rounded-xl text-slate-200 lg:hidden cursor-pointer"
                        aria-label="Buka Menu"
                    >
                        <i class="fa-solid fa-bars text-sm"></i>
                    </button>
                    <div>
                        <h1 class="text-base sm:text-lg font-bold tracking-tight text-white" x-text="sectionMeta.title"></h1>
                        <p class="text-[11px] text-slate-400">
                            Ruang Kerja Pribadi / <span class="text-slate-300" x-text="sectionMeta.crumb"></span>
                        </p>
                    </div>
                </div>

                {{-- Center Search / Ctrl+K Recessed Clay Pill --}}
                <button
                    type="button"
                    @click="commandOpen = true"
                    class="clay-inset hidden md:flex w-72 lg:w-80 items-center justify-between rounded-full px-4 py-2 text-xs text-slate-400 hover:text-slate-200 transition cursor-pointer"
                >
                    <span class="flex items-center gap-2">
                        <i class="fa-solid fa-magnifying-glass text-xs text-slate-400"></i>
                        <span>Telusuri modul, chat, atau aksi...</span>
                    </span>
                    <kbd class="clay-pill rounded-lg px-2 py-0.5 font-mono text-[10px] text-slate-300">Ctrl K</kbd>
                </button>

                {{-- Right Raised Clay Action & Status Pills --}}
                <div class="flex items-center gap-2">
                    <button
                        x-cloak
                        x-show="canInstallPwa"
                        @click="installPwa()"
                        type="button"
                        class="clay-pill rounded-full px-3.5 py-1.5 text-xs font-semibold text-amber-300 cursor-pointer"
                    >
                        Install PWA
                    </button>

                    <span class="clay-pill hidden sm:inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold {{ $budgetSummary['is_over_budget_today'] ? 'border-rose-500/35 text-rose-300' : 'border-emerald-500/30 text-emerald-300' }}">
                        <span class="h-2 w-2 rounded-full {{ $budgetSummary['is_over_budget_today'] ? 'bg-rose-400 animate-pulse' : 'bg-[#34D399] shadow-[0_0_8px_rgba(52,211,153,0.75)]' }}"></span>
                        {{ $budgetSummary['is_over_budget_today'] ? 'Mode Rem' : 'Safe Mode' }}
                    </span>

                    <form x-cloak x-show="pinEnabled" method="POST" action="{{ route('security.lock') }}" @submit="try { sessionStorage.removeItem('hustleos_boot_v4'); sessionStorage.removeItem('hustleos_tab_unlocked'); } catch (_) {}" class="inline-flex">
                        @csrf
                        <button
                            type="submit"
                            title="Kunci layar sekarang"
                            class="clay-pill inline-flex items-center gap-1.5 rounded-full border-amber-400/30 px-3.5 py-1.5 text-xs font-semibold text-amber-300 hover:text-amber-200 cursor-pointer"
                        >
                            <i class="fa-solid fa-lock text-[11px]"></i>
                            <span class="hidden sm:inline">Kunci</span>
                        </button>
                    </form>

                    <button
                        type="button"
                        @click="securityModalOpen = true"
                        :title="pinEnabled ? 'Kelola PIN Keamanan' : 'Pasang PIN Keamanan'"
                        :class="pinEnabled ? 'border-emerald-500/35 text-emerald-300' : 'text-slate-300 hover:text-white'"
                        class="clay-pill inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold cursor-pointer"
                    >
                        <i class="fa-solid fa-shield-halved text-[11px]"></i>
                        <span x-show="!pinEnabled" class="hidden sm:inline">PIN</span>
                    </button>

                    <div class="clay-pill flex items-center gap-2 rounded-full px-2.5 py-1">
                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-700/80 text-[10px] font-bold text-white shadow-inner">HS</span>
                        <div class="hidden sm:block leading-tight pr-1">
                            <span class="block text-[11px] font-semibold text-white">HustleOS</span>
                            <span class="block font-mono text-[10px] text-slate-400" x-text="clockWib"></span>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        {{-- MAIN WORKSPACE CONTENT --}}
        <main class="mx-auto w-full max-w-7xl flex-1 space-y-5 p-4 sm:p-6">

            {{-- Session Flash Banners --}}
            @if (session('status'))
                <div class="framer-enter rounded-2xl border border-emerald-500/35 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
                    {{ session('status') }}
                </div>
            @endif
            @if (session('warning'))
                <div class="framer-enter rounded-2xl border border-amber-500/35 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">
                    {{ session('warning') }}
                </div>
            @endif
            @if (session('error') || $errors->any())
                <div class="framer-enter rounded-2xl border border-rose-500/35 bg-rose-500/10 px-4 py-3 text-sm text-rose-200">
                    {{ session('error') ?? $errors->first() }}
                </div>
            @endif

            {{-- ROUTE-SWITCH SKELETON PLACEHOLDER --}}
            <section x-cloak x-show="sectionSwitching" aria-label="Memuat halaman dashboard" class="space-y-5">
                <div class="skeleton-card rounded-2xl border border-slate-700/50 bg-[#182230]/90 p-4" style="--skel-delay: 0ms;">
                    <div class="grid grid-cols-1 gap-4 xl:grid-cols-12 items-center">
                        <div class="xl:col-span-6 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <div class="skeleton h-3.5 w-32 rounded-full"></div>
                                <div class="skeleton skeleton-delay-1 h-3.5 w-10 rounded-full"></div>
                            </div>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <div class="skeleton h-12 rounded-xl"></div>
                                <div class="skeleton skeleton-delay-1 h-12 rounded-xl"></div>
                                <div class="skeleton skeleton-delay-2 h-12 rounded-xl"></div>
                            </div>
                        </div>
                        <div class="xl:col-span-6 rounded-xl border border-slate-700/50 bg-[#111924]/90 p-3.5 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="space-y-1.5 flex-1">
                                    <div class="skeleton skeleton-delay-1 h-3.5 w-28 rounded-full"></div>
                                    <div class="skeleton skeleton-delay-2 h-3 w-64 max-w-full rounded-md"></div>
                                </div>
                                <div class="skeleton skeleton-delay-3 h-8 w-28 rounded-full shrink-0"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
                    <div class="skeleton-card xl:col-span-5 rounded-2xl border border-slate-700/50 bg-[#182230]/90 p-5 space-y-4" style="--skel-delay: 70ms;">
                        <div class="flex items-center justify-between">
                            <div class="space-y-2">
                                <div class="skeleton h-3 w-24 rounded-full"></div>
                                <div class="skeleton skeleton-delay-1 h-5 w-44 rounded-md"></div>
                            </div>
                            <div class="skeleton skeleton-delay-2 h-8 w-20 rounded-full"></div>
                        </div>
                        <div class="skeleton skeleton-delay-1 h-32 rounded-2xl"></div>
                        <div class="grid grid-cols-3 gap-2">
                            <div class="skeleton h-10 rounded-full"></div>
                            <div class="skeleton skeleton-delay-1 h-10 rounded-full"></div>
                            <div class="skeleton skeleton-delay-2 h-10 rounded-full"></div>
                        </div>
                        <div class="space-y-2 pt-1">
                            <div class="skeleton skeleton-delay-2 h-14 rounded-xl"></div>
                            <div class="skeleton skeleton-delay-3 h-14 rounded-xl"></div>
                        </div>
                    </div>

                    <div class="skeleton-card xl:col-span-7 rounded-2xl border border-slate-700/50 bg-[#182230]/90 p-5 space-y-4" style="--skel-delay: 140ms;">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="space-y-2">
                                <div class="skeleton h-3 w-28 rounded-full"></div>
                                <div class="skeleton skeleton-delay-1 h-5 w-56 rounded-md"></div>
                            </div>
                            <div class="skeleton skeleton-delay-2 h-9 w-64 max-w-full rounded-full"></div>
                        </div>
                        <div class="skeleton skeleton-delay-1 h-48 rounded-2xl"></div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="skeleton h-20 rounded-xl"></div>
                            <div class="skeleton skeleton-delay-1 h-20 rounded-xl"></div>
                            <div class="skeleton skeleton-delay-2 h-20 rounded-xl"></div>
                        </div>
                    </div>
                </div>
            </section>

            <div x-show="!sectionSwitching" class="space-y-5">

            {{-- ================================================================ --}}
            {{-- PERSISTENT FOREST-EMERALD 3D HERO BANNER (SHARED ACROSS 3 DASHBOARDS) --}}
            {{-- ================================================================ --}}
            <section
                id="activity-gabut-bar"
                x-show="activeSection !== 'portal'"
                @mousemove="spotlight($event)"
                style="--stagger: 40ms;"
                class="clay-hero framer-enter relative rounded-3xl px-4 py-4 sm:px-5"
            >
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:gap-4">
                    {{-- Left: 3D Clay Developer Character Illustration --}}
                    <div class="hidden sm:flex lg:w-[116px] xl:w-[130px] shrink-0 items-end justify-center relative">
                        <img
                            src="/images/hero-developer-clay.png"
                            alt="HustleOS 3D Developer"
                            class="h-32 xl:h-36 w-auto object-contain drop-shadow-[0_14px_24px_rgba(6,10,15,0.62)] select-none pointer-events-none"
                        >
                    </div>

                    {{-- Center: Routine Anchors Strip (3 Columns Horizontal) --}}
                    <div
                        x-data="routineBoard({{ $doneRoutinesCount }}, {{ $totalRoutinesCount }})"
                        class="flex-1 min-w-0 space-y-2.5"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-100 whitespace-nowrap">Anchor Rutinitas</span>
                                <span class="clay-pill rounded-full px-2.5 py-0.5 text-[10px] font-semibold text-emerald-200 whitespace-nowrap shrink-0">
                                    <span x-text="doneCount"></span>/<span x-text="totalCount"></span> beres
                                </span>
                            </div>
                            <span class="font-mono text-xs font-bold text-[#34D399] whitespace-nowrap shrink-0" x-text="`${progressPercent}%`"></span>
                        </div>

                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#0e2220] shadow-inner">
                            <div
                                class="h-full rounded-full bg-gradient-to-r from-[#34D399] to-teal-300 shadow-[0_0_10px_rgba(52,211,153,0.55)] transition-all duration-500"
                                :style="`width: ${progressPercent}%`"
                            ></div>
                        </div>

                        <div class="grid grid-cols-1 gap-2 pt-0.5 sm:grid-cols-3">
                            @foreach ($routines as $routine)
                                @php $isDone = $routine->isCompletedToday(); @endphp
                                <button
                                    type="button"
                                    x-data="{ completed: @js($isDone), busy: false }"
                                    @click="
                                        if (busy) return;
                                        busy = true;
                                        fetch('{{ route('routines.toggle', $routine) }}', {
                                            method: 'POST',
                                            headers: { 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'application/json' },
                                        })
                                        .then(r => r.json())
                                        .then(data => {
                                            const prev = completed;
                                            completed = !!data.completed_today;
                                            if (completed !== prev) {
                                                doneCount += completed ? 1 : -1;
                                                $dispatch('routine-sync', { done: doneCount });
                                            }
                                            $dispatch('toast', {
                                                message: completed ? @js($routine->title . ' beres hari ini!') : @js($routine->title . ' dibuka kembali.'),
                                                type: 'success'
                                            });
                                        })
                                        .catch(() => $dispatch('toast', { message: 'Gagal memperbarui rutinitas.', type: 'error' }))
                                        .finally(() => busy = false);
                                    "
                                    :class="completed
                                        ? 'border-[#34D399]/60 bg-[#1e4a44] text-emerald-50 shadow-[4px_4px_10px_rgba(6,12,11,0.55),inset_1px_1px_1px_rgba(52,211,153,0.22)]'
                                        : 'border-white/10 bg-[#132927]/85 text-slate-200 hover:border-white/25 shadow-[4px_4px_10px_rgba(6,12,11,0.45),inset_1px_1px_1px_rgba(255,255,255,0.06)]'"
                                    class="flex min-w-0 items-center gap-1.5 rounded-2xl border px-2 py-2 text-left transition-all duration-200 active:scale-[0.97] cursor-pointer"
                                >
                                    <span
                                        :class="completed ? 'bg-[#34D399] text-[#052e23] shadow-[0_0_8px_rgba(52,211,153,0.65)]' : 'bg-[#0e201e] text-slate-400'"
                                        class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-[9px] font-bold transition"
                                    >
                                        <i x-show="completed" class="fa-solid fa-check"></i>
                                        <i x-show="!completed" class="fa-regular fa-circle text-[9px]"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <span class="block truncate text-[11px] font-bold leading-tight">{{ $routine->title }}</span>
                                        <span class="block text-[10px] leading-tight mt-0.5" :class="completed ? 'text-emerald-200/80' : 'text-slate-400'">
                                            {{ \Illuminate\Support\Carbon::parse($routine->target_time)->format('H:i') }}
                                        </span>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Right: Activity Gabut Recessed Clay Panel + Bottom-Right 3D Potted Succulent --}}
                    <div
                        x-data="activityRoulette({{ $newJobsCount }}, @js($activityCandidates))"
                        @trigger-gabut.window="spin()"
                        class="clay-inset lg:w-[390px] xl:w-[425px] shrink-0 relative rounded-2xl px-3.5 py-3"
                    >
                        {{-- Row 1: Single-line Header + Putar Gabut White Clay Pill --}}
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-300 whitespace-nowrap">Activity Gabut</span>
                                <span class="clay-pill rounded-full px-2.5 py-0.5 text-[10px] font-semibold text-slate-300 whitespace-nowrap shrink-0">{{ $activitiesCount }} opsi</span>
                            </div>

                            <button
                                type="button"
                                @click="spin()"
                                :disabled="spinning"
                                class="clay-pill-white inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-bold whitespace-nowrap shrink-0 disabled:opacity-60 cursor-pointer"
                            >
                                <i class="fa-solid fa-arrows-rotate text-xs" :class="spinning ? 'fa-spin' : ''"></i>
                                <span x-text="spinning ? 'Memutar...' : 'Putar Gabut'"></span>
                            </button>
                        </div>

                        {{-- Row 2: Mission Strip (or Skeleton when spinning) --}}
                        <div x-cloak x-show="spinning" aria-label="Mengacak kegiatan" class="skeleton-card clay-subcard mt-2.5 flex items-center justify-between gap-2 rounded-xl px-3 py-2">
                            <div class="flex items-center gap-2 flex-1 min-w-0">
                                <div class="skeleton h-4 w-16 rounded-full shrink-0"></div>
                                <div class="skeleton skeleton-delay-1 h-3.5 w-44 max-w-full rounded-md"></div>
                            </div>
                            <span class="text-[10px] font-bold text-amber-300 whitespace-nowrap shrink-0" x-text="`Mengacak: ${rollingTitle}`"></span>
                        </div>

                        <div x-show="!spinning && result" class="mt-2.5 flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="clay-pill rounded-full px-2.5 py-0.5 text-[10px] font-bold text-amber-300 whitespace-nowrap shrink-0" x-text="result?.category_label"></span>
                                <span class="truncate text-xs font-bold text-white" x-text="result?.title"></span>
                            </div>
                            <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#34D399] whitespace-nowrap shrink-0">
                                <i class="fa-solid fa-gift text-[10px]"></i>
                                <span x-text="`+${result?.reward_mins || 0}m game`"></span>
                            </span>
                        </div>

                        <p x-show="!spinning && !result" class="mt-2.5 truncate text-xs text-slate-300/90">
                            Putar misi fokus 15–25 menit &amp; klaim bonus waktu main game.
                        </p>

                        {{-- Row 3: Smart Job Nudge / Timer Progress + 15:00 Mulai Reset + 3D Succulent --}}
                        <div class="mt-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2">
                            @if ($newJobsCount > 0)
                                <div class="clay-subcard flex-1 min-w-0 flex items-center justify-between gap-2 rounded-xl border-amber-400/25 px-2.5 py-1.5 text-[10.5px] leading-snug text-amber-200">
                                    <span class="truncate"><strong>Ada {{ $newJobsCount }} proyek baru!</strong> Apply minimal 1 proyek dulu (15 menit)</span>
                                    <a href="{{ route('dashboard.freelance') }}" @click.prevent="navigate('freelance', '{{ route('dashboard.freelance') }}')" class="inline-flex items-center gap-1 font-bold text-amber-300 hover:underline whitespace-nowrap shrink-0">Buka <i class="fa-solid fa-arrow-right text-[9px]"></i></a>
                                </div>
                            @else
                                <div class="flex-1 min-w-[80px]">
                                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#0b1117]">
                                        <div class="h-full rounded-full bg-gradient-to-r from-[#34D399] to-teal-300 transition-all duration-500" :style="`width: ${timerProgress}%`"></div>
                                    </div>
                                </div>
                            @endif

                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="font-mono text-xs font-bold text-white tabular-nums px-0.5" x-text="formattedTimer"></span>
                                <button type="button" @click="toggleTimer()" :disabled="!result && candidates.length === 0" class="clay-pill-mint rounded-full px-2.5 py-1 text-[10.5px] font-bold cursor-pointer disabled:opacity-50 whitespace-nowrap" x-text="timerRunning ? 'Jeda' : 'Mulai'"></button>
                                <button type="button" @click="resetTimer()" :disabled="!result" class="clay-pill rounded-full px-2.5 py-1 text-[10.5px] font-semibold text-slate-300 hover:text-white cursor-pointer disabled:opacity-50 whitespace-nowrap">Reset</button>
                                <img
                                    src="/images/hero-succulent-clay.png"
                                    alt="3D Potted Succulent"
                                    title="Focus Companion"
                                    class="hidden sm:block h-8 w-8 shrink-0 -mr-0.5 -mb-0.5 object-contain drop-shadow-[0_6px_10px_rgba(6,10,15,0.65)] select-none pointer-events-none"
                                >
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ================================================================ --}}
            {{-- VIEW 1: PORTAL UTAMA + SCROLL-DRIVEN ECOSYSTEM TIMELINE           --}}
            {{-- ================================================================ --}}
            <section
                x-ref="section_portal"
                x-show="activeSection === 'portal'"
                x-data="{
                    timelineProgress: 0,
                    activePhase: 0,
                    jumpPhase(idx) {
                        window.HustleMotion?.scrollTo(`#timeline-phase-${idx}`, { offset: -96, duration: 760 });
                    }
                }"
                @hustle:timeline-progress.window="timelineProgress = $event.detail.progress; activePhase = $event.detail.activePhase"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-3"
                x-transition:enter-end="opacity-100 translate-y-0"
                class="space-y-8"
            >
                {{-- Hero Card (Deep Forest-Emerald 3D Claymorphism) --}}
                <div
                    data-motion-reveal
                    data-delay="0"
                    data-framer-tilt
                    data-tilt-max="1.4"
                    class="clay-hero framer-card relative overflow-hidden rounded-3xl px-6 py-10 sm:px-10 sm:py-12 text-center"
                >
                    <div aria-hidden="true" class="pointer-events-none absolute -top-24 left-1/2 h-64 w-[38rem] -translate-x-1/2 rounded-full bg-emerald-400/14 blur-[95px]"></div>

                    <span class="clay-pill relative inline-flex items-center gap-2 rounded-full px-3.5 py-1 text-xs font-medium text-emerald-200">
                        <span class="relative flex h-2 w-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-[#34D399]"></span>
                        </span>
                        Ekosistem Produktivitas Pribadi • HustleOS
                    </span>

                    <h2 class="relative mx-auto mt-5 max-w-3xl text-3xl sm:text-5xl font-extrabold tracking-tight text-white leading-[1.12]">
                        <span class="text-gradient-amber">Satu portal rapi</span> untuk keuangan, WhatsApp, &amp; proyek freelance.
                    </h2>
                    <p class="relative mx-auto mt-4 max-w-xl text-sm sm:text-base text-slate-300/90 leading-relaxed">
                        Kendalikan jatah belanja harian, balas chat klien langsung dari web, pantau proyek masuk otomatis, dan lawan mager lewat Activity Gabut di setiap dashboard.
                    </p>

                    <div class="relative mt-7 flex flex-wrap items-center justify-center gap-3">
                        <button
                            type="button"
                            @click="navigate('keuangan', '{{ route('dashboard.keuangan') }}')"
                            class="clay-pill-white inline-flex items-center gap-2 rounded-full px-6 py-2.5 text-sm font-bold cursor-pointer"
                        >
                            <span>Buka Keuangan</span>
                            <i class="fa-solid fa-arrow-right text-xs"></i>
                        </button>
                        <button
                            type="button"
                            @click="openGabutFromAnywhere()"
                            class="clay-pill inline-flex items-center gap-2 rounded-full px-6 py-2.5 text-sm font-semibold text-slate-100 cursor-pointer"
                        >
                            <i class="fa-solid fa-dice text-amber-300"></i>
                            <span>Putar Activity Gabut</span>
                        </button>
                        <button
                            type="button"
                            @click="window.HustleMotion?.scrollTo('#hustle-timeline', { offset: -88, duration: 820 })"
                            class="clay-pill inline-flex items-center gap-2 rounded-full border-emerald-400/30 px-5 py-2.5 text-sm font-semibold text-emerald-200 cursor-pointer"
                        >
                            <span>Jelajahi Timeline</span>
                            <i class="fa-solid fa-arrow-down text-xs animate-bounce"></i>
                        </button>
                    </div>

                    {{-- Centered 3-Stat Strip Inside Recessed Clay Tray --}}
                    <div class="clay-inset relative mx-auto mt-9 grid max-w-2xl grid-cols-3 divide-x divide-white/10 rounded-2xl py-4">
                        <div class="px-2">
                            <span
                                data-count-to="{{ $budgetSummary['jatah_hari_ini'] }}"
                                data-count-prefix="Rp "
                                class="block text-xl sm:text-2xl font-extrabold {{ $budgetSummary['is_over_budget_today'] ? 'text-rose-400' : 'text-white' }}"
                            >
                                Rp {{ number_format($budgetSummary['jatah_hari_ini'], 0, ',', '.') }}
                            </span>
                            <span class="mt-0.5 block text-[11px] text-slate-400">Jatah Aman Hari Ini</span>
                        </div>
                        <div class="px-2">
                            <span class="block text-xl sm:text-2xl font-extrabold text-amber-400" x-text="replyCount"></span>
                            <span class="mt-0.5 block text-[11px] text-slate-400">Chat Belum Dibalas</span>
                        </div>
                        <div class="px-2">
                            <span class="block text-xl sm:text-2xl font-extrabold text-sky-400" x-text="newJobsCount"></span>
                            <span class="mt-0.5 block text-[11px] text-slate-400">Proyek Baru Radar</span>
                        </div>
                    </div>
                </div>

                {{-- 3 Dedicated Dashboard Launcher Cards (3D Magnetic Tilt + Staggered Reveal) --}}
                <div class="grid grid-cols-1 gap-5 md:grid-cols-3 items-stretch">
                    {{-- Launcher 1: Keuangan --}}
                    <div
                        data-motion-reveal
                        data-delay="40"
                        data-framer-tilt
                        class="clay-card framer-card flex flex-col justify-between rounded-3xl p-5"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <div class="clay-icon-badge flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-300 to-amber-500 text-base text-slate-950">
                                    <i class="fa-solid fa-wallet"></i>
                                </div>
                                <span class="clay-pill rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $budgetSummary['is_over_budget_today'] ? 'text-rose-300' : 'text-[#34D399]' }}">
                                    {{ $budgetSummary['is_over_budget_today'] ? 'Melebihi Batas' : 'Aman Hari Ini' }}
                                </span>
                            </div>
                            <h3 class="mt-4 text-base font-bold text-white">Dashboard Keuangan</h3>
                            <p class="mt-1 text-xs leading-relaxed text-slate-400">
                                Safe-to-Spend harian, Wishlist lock 48 jam, grafik tren 7 hari, simulator dampak jajan, estimasi m-Banking, &amp; timeline arus kas.
                            </p>
                        </div>

                        <div class="mt-5 pt-3 border-t border-white/[0.06] flex items-center justify-between">
                            <span class="text-xs font-mono text-slate-400">Sisa {{ $budgetSummary['sisa_hari'] }} hari</span>
                            <a
                                href="{{ route('dashboard.keuangan') }}"
                                @click.prevent="navigate('keuangan', '{{ route('dashboard.keuangan') }}')"
                                class="clay-pill inline-flex items-center gap-1.5 rounded-full px-4 py-1.5 text-xs font-semibold text-white hover:text-[#34D399]"
                            >
                                <span>Buka Dashboard</span>
                                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                            </a>
                        </div>
                    </div>

                    {{-- Launcher 2: WhatsApp --}}
                    <div
                        data-motion-reveal
                        data-delay="110"
                        data-framer-tilt
                        class="clay-card framer-card flex flex-col justify-between rounded-3xl p-5"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <div class="clay-icon-badge flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-[#34D399] to-teal-500 text-lg text-slate-950">
                                    <i class="fa-brands fa-whatsapp"></i>
                                </div>
                                <span class="clay-pill rounded-full px-2.5 py-0.5 text-[11px] font-bold text-amber-300">
                                    <span x-text="replyCount"></span> antre
                                </span>
                            </div>
                            <h3 class="mt-4 text-base font-bold text-white">Dashboard WhatsApp</h3>
                            <p class="mt-1 text-xs leading-relaxed text-slate-400">
                                Antrean balas prioritas klien, balas pesan WA langsung dari web via WAHA, auto-reply chatbot, &amp; integrasi MacroDroid.
                            </p>
                        </div>

                        <div class="mt-5 pt-3 border-t border-white/[0.06] flex items-center justify-between">
                            <span class="text-xs font-mono text-slate-400">2-Arah + Chatbot</span>
                            <a
                                href="{{ route('dashboard.whatsapp') }}"
                                @click.prevent="navigate('whatsapp', '{{ route('dashboard.whatsapp') }}')"
                                class="clay-pill inline-flex items-center gap-1.5 rounded-full px-4 py-1.5 text-xs font-semibold text-white hover:text-[#34D399]"
                            >
                                <span>Buka Dashboard</span>
                                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                            </a>
                        </div>
                    </div>

                    {{-- Launcher 3: Freelance --}}
                    <div
                        data-motion-reveal
                        data-delay="180"
                        data-framer-tilt
                        class="clay-card framer-card flex flex-col justify-between rounded-3xl p-5"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <div class="clay-icon-badge flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-300 to-cyan-500 text-base text-slate-950">
                                    <i class="fa-solid fa-briefcase"></i>
                                </div>
                                <span class="clay-pill rounded-full px-2.5 py-0.5 text-[11px] font-bold text-sky-300">
                                    <span x-text="newJobsCount"></span> baru
                                </span>
                            </div>
                            <h3 class="mt-4 text-base font-bold text-white">Dashboard Freelance</h3>
                            <p class="mt-1 text-xs leading-relaxed text-slate-400">
                                Radar proyek otomatis dari Reddit r/forhire &amp; RemoteOK, badge proyek segar &lt; 6 jam, studio pitch, &amp; pipeline stepper.
                            </p>
                        </div>

                        <div class="mt-5 pt-3 border-t border-white/[0.06] flex items-center justify-between">
                            <span class="text-xs font-mono text-slate-400">{{ $dealJobsCount }} deal</span>
                            <a
                                href="{{ route('dashboard.freelance') }}"
                                @click.prevent="navigate('freelance', '{{ route('dashboard.freelance') }}')"
                                class="clay-pill inline-flex items-center gap-1.5 rounded-full px-4 py-1.5 text-xs font-semibold text-white hover:text-[#34D399]"
                            >
                                <span>Buka Dashboard</span>
                                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                            </a>
                        </div>
                    </div>
                </div>

                {{-- COMPLEX SCROLL-DRIVEN TIMELINE SHOWCASE (STICKY BLUEPRINT + SCRUBBED RAIL) --}}
                <div
                    id="hustle-timeline"
                    style="--timeline-progress: 0;"
                    class="clay-card relative rounded-3xl p-5 sm:p-8"
                >
                    <div data-motion-reveal class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-800/90 pb-6">
                        <div>
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-400/30 bg-amber-400/10 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-amber-300">
                                <i class="fa-solid fa-wand-magic-sparkles text-[10px]"></i>
                                <span>Scroll-Driven Interactive Timeline</span>
                            </span>
                            <h3 class="mt-2.5 text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                                Alur Kerja Harian &amp; Ritme Anti-Mager
                            </h3>
                            <p class="mt-1 text-xs sm:text-sm text-slate-400 max-w-xl">
                                Scroll ke bawah untuk melihat bagaimana 4 modul HustleOS bekerja sinkron menjaga rutinitas, dompet, komunikasi klien, dan radar proyek freelance.
                            </p>
                        </div>

                        <div class="flex items-center gap-2 rounded-full border border-slate-700/70 bg-[#101722] px-3.5 py-2 text-xs">
                            <span class="text-slate-400">Progres Scroll:</span>
                            <span class="font-mono font-bold text-amber-400" x-text="`${Math.round(timelineProgress * 100)}%`">0%</span>
                        </div>
                    </div>

                    <div class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-12 items-start">
                        {{-- LEFT: STICKY LIVE BLUEPRINT STAGE --}}
                        <div class="lg:col-span-5 lg:sticky lg:top-24 space-y-4">
                            <div
                                data-framer-tilt
                                data-tilt-max="1.5"
                                class="framer-card rounded-2xl border border-slate-700/60 bg-gradient-to-br from-[#192434] via-[#151f2d] to-[#101722] p-5 shadow-2xl space-y-5"
                            >
                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <span class="text-[11px] font-bold uppercase tracking-wider text-amber-400" x-text="`Fase 0${activePhase + 1} dari 04`">Fase 01 dari 04</span>
                                        <h4 class="mt-0.5 text-lg font-extrabold text-white" x-text="[
                                            'Rutinitas & Lawan Mager',
                                            'Proteksi Safe-to-Spend',
                                            'Kontrol Inbox & Bot WA',
                                            'Radar & Auto-Pitch Proyek'
                                        ][activePhase]"></h4>
                                    </div>

                                    {{-- Scroll-scrubbed Orbital Ring SVG --}}
                                    <div class="relative flex h-14 w-14 shrink-0 items-center justify-center">
                                        <svg class="h-14 w-14 -rotate-90" viewBox="0 0 56 56">
                                            <circle cx="28" cy="28" r="22" fill="none" stroke="rgba(51,65,85,0.5)" stroke-width="4" />
                                            <circle
                                                cx="28"
                                                cy="28"
                                                r="22"
                                                fill="none"
                                                stroke="url(#timelineRingGrad)"
                                                stroke-width="4"
                                                stroke-linecap="round"
                                                stroke-dasharray="138.23"
                                                :stroke-dashoffset="138.23 * (1 - timelineProgress)"
                                                class="transition-all duration-150"
                                            />
                                            <defs>
                                                <linearGradient id="timelineRingGrad" x1="0" y1="0" x2="1" y2="1">
                                                    <stop offset="0%" stop-color="#fbbf24" />
                                                    <stop offset="55%" stop-color="#34d399" />
                                                    <stop offset="100%" stop-color="#38bdf8" />
                                                </linearGradient>
                                            </defs>
                                        </svg>
                                        <span class="absolute font-mono text-xs font-extrabold text-white" x-text="`0${activePhase + 1}`">01</span>
                                    </div>
                                </div>

                                {{-- Dynamic Live Preview Panel synced with Scroll Position --}}
                                <div class="rounded-xl border border-slate-700/60 bg-[#0e1520]/90 p-4 space-y-3 min-h-[175px] flex flex-col justify-between">
                                    <template x-if="activePhase === 0">
                                        <div class="animate-slot-pop space-y-3">
                                            <div class="flex items-center justify-between text-xs">
                                                <span class="inline-flex items-center gap-1.5 font-semibold text-amber-300">
                                                    <i class="fa-solid fa-dice"></i>
                                                    <span>Activity Gabut + Anchor</span>
                                                </span>
                                                <span class="font-mono text-emerald-400" x-text="`${doneRoutines}/${totalRoutines} beres`"></span>
                                            </div>
                                            <p class="text-xs leading-relaxed text-slate-300">
                                                Mulai hari dengan menyelesaikan anchor rutin, lalu putar misi 15–25 menit untuk tukar reward waktu main game tanpa rasa bersalah.
                                            </p>
                                            <button type="button" @click="openGabutFromAnywhere()" class="btn-framer inline-flex w-full items-center justify-center gap-1.5 rounded-full bg-white py-2 text-xs font-bold text-slate-950 cursor-pointer">
                                                <span>Putar Roulette Sekarang</span>
                                                <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                            </button>
                                        </div>
                                    </template>

                                    <template x-if="activePhase === 1">
                                        <div class="animate-slot-pop space-y-3">
                                            <div class="flex items-center justify-between text-xs">
                                                <span class="inline-flex items-center gap-1.5 font-semibold text-emerald-300">
                                                    <i class="fa-solid fa-wallet"></i>
                                                    <span>Jatah Aman Harian</span>
                                                </span>
                                                <span class="font-mono font-bold text-white">Rp {{ number_format($budgetSummary['jatah_hari_ini'], 0, ',', '.') }}</span>
                                            </div>
                                            <p class="text-xs leading-relaxed text-slate-300">
                                                Setiap pembelian impulsif ditahan 48 jam di Wishlist, disimulasikan dampaknya ke jatah besok, dan dibandingkan langsung dengan saldo m-Banking.
                                            </p>
                                            <button type="button" @click="navigate('keuangan', '{{ route('dashboard.keuangan') }}')" class="btn-framer inline-flex w-full items-center justify-center gap-1.5 rounded-full bg-emerald-400 py-2 text-xs font-bold text-slate-950 cursor-pointer">
                                                <span>Masuk Dashboard Keuangan</span>
                                                <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                            </button>
                                        </div>
                                    </template>

                                    <template x-if="activePhase === 2">
                                        <div class="animate-slot-pop space-y-3">
                                            <div class="flex items-center justify-between text-xs">
                                                <span class="inline-flex items-center gap-1.5 font-semibold text-amber-300">
                                                    <i class="fa-brands fa-whatsapp"></i>
                                                    <span>WhatsApp Command Hub</span>
                                                </span>
                                                <span class="font-mono text-amber-300" x-text="`${replyCount} antre`"></span>
                                            </div>
                                            <p class="text-xs leading-relaxed text-slate-300">
                                                Chat klien selalu muncul di antrean paling atas, bisa langsung dibalas 2-arah dari browser via WAHA Bridge, atau di-handle Chatbot saat AFK.
                                            </p>
                                            <button type="button" @click="navigate('whatsapp', '{{ route('dashboard.whatsapp') }}')" class="btn-framer inline-flex w-full items-center justify-center gap-1.5 rounded-full bg-amber-400 py-2 text-xs font-bold text-slate-950 cursor-pointer">
                                                <span>Masuk Dashboard WhatsApp</span>
                                                <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                            </button>
                                        </div>
                                    </template>

                                    <template x-if="activePhase === 3">
                                        <div class="animate-slot-pop space-y-3">
                                            <div class="flex items-center justify-between text-xs">
                                                <span class="inline-flex items-center gap-1.5 font-semibold text-sky-300">
                                                    <i class="fa-solid fa-briefcase"></i>
                                                    <span>Freelance Auto-Radar</span>
                                                </span>
                                                <span class="font-mono text-sky-300" x-text="`${newJobsCount} proyek baru`"></span>
                                            </div>
                                            <p class="text-xs leading-relaxed text-slate-300">
                                                Penarikan proyek Laravel/PHP &amp; Backend berjalan otomatis tiap 3 jam dari Reddit r/forhire dan RemoteOK lengkap dengan Pitch Studio 1-klik.
                                            </p>
                                            <button type="button" @click="navigate('freelance', '{{ route('dashboard.freelance') }}')" class="btn-framer inline-flex w-full items-center justify-center gap-1.5 rounded-full bg-sky-400 py-2 text-xs font-bold text-slate-950 cursor-pointer">
                                                <span>Masuk Dashboard Freelance</span>
                                                <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                            </button>
                                        </div>
                                    </template>
                                </div>

                                {{-- Quick Phase Switcher Pills --}}
                                <div class="grid grid-cols-4 gap-1.5 text-[11px] font-bold">
                                    <button type="button" @click="jumpPhase(0)" :class="activePhase === 0 ? 'bg-amber-400 text-slate-950' : 'bg-slate-800/80 text-slate-400 hover:text-white'" class="btn-framer rounded-lg py-1.5 cursor-pointer">01 Gabut</button>
                                    <button type="button" @click="jumpPhase(1)" :class="activePhase === 1 ? 'bg-emerald-400 text-slate-950' : 'bg-slate-800/80 text-slate-400 hover:text-white'" class="btn-framer rounded-lg py-1.5 cursor-pointer">02 Uang</button>
                                    <button type="button" @click="jumpPhase(2)" :class="activePhase === 2 ? 'bg-amber-300 text-slate-950' : 'bg-slate-800/80 text-slate-400 hover:text-white'" class="btn-framer rounded-lg py-1.5 cursor-pointer">03 Chat</button>
                                    <button type="button" @click="jumpPhase(3)" :class="activePhase === 3 ? 'bg-sky-400 text-slate-950' : 'bg-slate-800/80 text-slate-400 hover:text-white'" class="btn-framer rounded-lg py-1.5 cursor-pointer">04 Job</button>
                                </div>
                            </div>
                        </div>

                        {{-- RIGHT: VERTICAL SCROLL-SCRUBBED TIMELINE SPINE + 4 MILESTONE NODES --}}
                        <div class="lg:col-span-7 relative pl-8 sm:pl-11 space-y-6">
                            {{-- Track Background & Animated Scrubbing Fill --}}
                            <div aria-hidden="true" class="pointer-events-none absolute left-3 sm:left-4 top-4 bottom-6 w-[3px] overflow-hidden rounded-full bg-slate-800/90">
                                <div class="timeline-rail-fill h-full w-full rounded-full bg-gradient-to-b from-amber-400 via-emerald-400 to-sky-400 shadow-[0_0_14px_rgba(251,191,36,0.65)]"></div>
                            </div>

                            {{-- Phase 01 --}}
                            <div
                                id="timeline-phase-0"
                                data-timeline-phase="0"
                                data-motion-reveal
                                data-delay="40"
                                :class="activePhase === 0 ? 'border-amber-400/50 bg-[#192536] shadow-amber-500/5' : 'border-slate-800 bg-[#151e2b]/90'"
                                class="framer-card relative rounded-2xl border p-5 transition-all duration-300"
                            >
                                <span
                                    aria-hidden="true"
                                    :class="activePhase >= 0 ? 'border-amber-400 bg-amber-400 text-slate-950 shadow-[0_0_16px_rgba(251,191,36,0.7)]' : 'border-slate-700 bg-slate-900 text-slate-400'"
                                    class="absolute -left-[2.15rem] sm:-left-[2.65rem] top-6 flex h-6 w-6 items-center justify-center rounded-full border-2 text-[10px] font-extrabold transition-all duration-300"
                                >
                                    1
                                </span>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="rounded-full border border-amber-400/30 bg-amber-400/10 px-2.5 py-0.5 font-mono text-[10px] font-bold text-amber-300">08:00 – 19:00 WIB</span>
                                    <span class="text-xs font-semibold text-emerald-400" x-text="`${routinePercent}% Rutinitas Selesai`"></span>
                                </div>
                                <h4 class="mt-2.5 text-base font-bold text-white">Anchor Rutinitas &amp; Activity Gabut Barter System</h4>
                                <p class="mt-1.5 text-xs leading-relaxed text-slate-400">
                                    Pastikan Mandi, Makan Siang, dan Makan Malam terchecklist sebelum tenggelam di game. Saat gabut melanda, putar roulette misi 15–25 menit untuk dapat tiket bonus waktu main secara legal!
                                </p>
                                <div class="mt-3 flex flex-wrap gap-1.5 text-[10px] font-semibold">
                                    <span class="rounded-full bg-slate-800 px-2.5 py-1 text-slate-300">{{ $activitiesCount }} Aktivitas Terdaftar</span>
                                    <span class="rounded-full bg-emerald-500/15 px-2.5 py-1 text-emerald-300">Barter Reward Game</span>
                                    <span class="rounded-full bg-amber-400/15 px-2.5 py-1 text-amber-300">Tampil di Semua Dashboard</span>
                                </div>
                            </div>

                            {{-- Phase 02 --}}
                            <div
                                id="timeline-phase-1"
                                data-timeline-phase="1"
                                data-motion-reveal
                                data-delay="90"
                                :class="activePhase === 1 ? 'border-emerald-400/50 bg-[#192536] shadow-emerald-500/5' : 'border-slate-800 bg-[#151e2b]/90'"
                                class="framer-card relative rounded-2xl border p-5 transition-all duration-300"
                            >
                                <span
                                    aria-hidden="true"
                                    :class="activePhase >= 1 ? 'border-emerald-400 bg-emerald-400 text-slate-950 shadow-[0_0_16px_rgba(52,211,153,0.7)]' : 'border-slate-700 bg-slate-900 text-slate-400'"
                                    class="absolute -left-[2.15rem] sm:-left-[2.65rem] top-6 flex h-6 w-6 items-center justify-center rounded-full border-2 text-[10px] font-extrabold transition-all duration-300"
                                >
                                    2
                                </span>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="rounded-full border border-emerald-400/30 bg-emerald-400/10 px-2.5 py-0.5 font-mono text-[10px] font-bold text-emerald-300">KALKULASI REAL-TIME</span>
                                    <span class="font-mono text-xs font-bold {{ $budgetSummary['is_over_budget_today'] ? 'text-rose-400' : 'text-emerald-400' }}">
                                        Jatah: Rp {{ number_format($budgetSummary['jatah_hari_ini'], 0, ',', '.') }}/hr
                                    </span>
                                </div>
                                <h4 class="mt-2.5 text-base font-bold text-white">Guardrail Safe-to-Spend &amp; Wishlist Cooldown 48 Jam</h4>
                                <p class="mt-1.5 text-xs leading-relaxed text-slate-400">
                                    Rumus dinamis otomatis membagi sisa saldo dengan sisa hari siklus. Pengeluaran impulsif dikunci selama 48 jam di Wishlist, disimulasikan dampaknya ke jatah besok, &amp; dicek ketahanannya di m-Banking Advisor.
                                </p>
                                <div class="mt-3 flex flex-wrap gap-1.5 text-[10px] font-semibold">
                                    <span class="rounded-full bg-slate-800 px-2.5 py-1 text-slate-300">Sisa Saldo Rp {{ number_format($budgetSummary['sisa_saldo'], 0, ',', '.') }}</span>
                                    <span class="rounded-full bg-amber-400/15 px-2.5 py-1 text-amber-300">{{ $wishlistItems->count() }} Item Terkunci</span>
                                    <span class="rounded-full bg-sky-500/15 px-2.5 py-1 text-sky-300">Grafik + Timeline Siklus</span>
                                </div>
                            </div>

                            {{-- Phase 03 --}}
                            <div
                                id="timeline-phase-2"
                                data-timeline-phase="2"
                                data-motion-reveal
                                data-delay="140"
                                :class="activePhase === 2 ? 'border-amber-300/50 bg-[#192536] shadow-amber-500/5' : 'border-slate-800 bg-[#151e2b]/90'"
                                class="framer-card relative rounded-2xl border p-5 transition-all duration-300"
                            >
                                <span
                                    aria-hidden="true"
                                    :class="activePhase >= 2 ? 'border-amber-300 bg-amber-300 text-slate-950 shadow-[0_0_16px_rgba(252,211,77,0.7)]' : 'border-slate-700 bg-slate-900 text-slate-400'"
                                    class="absolute -left-[2.15rem] sm:-left-[2.65rem] top-6 flex h-6 w-6 items-center justify-center rounded-full border-2 text-[10px] font-extrabold transition-all duration-300"
                                >
                                    3
                                </span>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="rounded-full border border-rose-500/30 bg-rose-500/10 px-2.5 py-0.5 font-mono text-[10px] font-bold text-rose-300">CLIENT-FIRST PRIORITY</span>
                                    <span class="text-xs font-semibold text-amber-300" x-text="`${replyCount} chat menunggu`"></span>
                                </div>
                                <h4 class="mt-2.5 text-base font-bold text-white">Reply Queue Sinkron WhatsApp &amp; Chatbot AFK</h4>
                                <p class="mt-1.5 text-xs leading-relaxed text-slate-400">
                                    Notifikasi HP masuk otomatis lewat MacroDroid Webhook atau WAHA WebJS. Chat klien dipaku di urutan pertama, bisa langsung dibalas 1-klik dari browser tanpa perlu buka tab WhatsApp.
                                </p>
                                <div class="mt-3 flex flex-wrap gap-1.5 text-[10px] font-semibold">
                                    <span class="rounded-full bg-slate-800 px-2.5 py-1 text-slate-300">Balas 2-Arah WAHA</span>
                                    <span class="rounded-full bg-emerald-500/15 px-2.5 py-1 text-emerald-300">Auto-Reply Keyword &amp; AFK</span>
                                    <span class="rounded-full bg-amber-400/15 px-2.5 py-1 text-amber-300">MacroDroid Ready</span>
                                </div>
                            </div>

                            {{-- Phase 04 --}}
                            <div
                                id="timeline-phase-3"
                                data-timeline-phase="3"
                                data-motion-reveal
                                data-delay="190"
                                :class="activePhase === 3 ? 'border-sky-400/50 bg-[#192536] shadow-sky-500/5' : 'border-slate-800 bg-[#151e2b]/90'"
                                class="framer-card relative rounded-2xl border p-5 transition-all duration-300"
                            >
                                <span
                                    aria-hidden="true"
                                    :class="activePhase >= 3 ? 'border-sky-400 bg-sky-400 text-slate-950 shadow-[0_0_16px_rgba(56,189,248,0.75)]' : 'border-slate-700 bg-slate-900 text-slate-400'"
                                    class="absolute -left-[2.15rem] sm:-left-[2.65rem] top-6 flex h-6 w-6 items-center justify-center rounded-full border-2 text-[10px] font-extrabold transition-all duration-300"
                                >
                                    4
                                </span>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="rounded-full border border-sky-400/30 bg-sky-400/10 px-2.5 py-0.5 font-mono text-[10px] font-bold text-sky-300">AUTO-SCAN / 3 JAM</span>
                                    <span class="text-xs font-semibold text-sky-300" x-text="`${newJobsCount} proyek segar`"></span>
                                </div>
                                <h4 class="mt-2.5 text-base font-bold text-white">Freelance Radar, Pitch Studio &amp; Deal Pipeline</h4>
                                <p class="mt-1.5 text-xs leading-relaxed text-slate-400">
                                    Scheduler menarik proyek web/backend terbaru setiap 3 jam dengan upsert anti-duplikat. Salin pitch yang sudah disesuaikan, buka thread klien, &amp; geser status sampai Deal!
                                </p>
                                <div class="mt-3 flex flex-wrap gap-1.5 text-[10px] font-semibold">
                                    <span class="rounded-full bg-orange-500/15 px-2.5 py-1 text-orange-300">Reddit r/forhire</span>
                                    <span class="rounded-full bg-sky-500/15 px-2.5 py-1 text-sky-300">RemoteOK API</span>
                                    <span class="rounded-full bg-emerald-500/15 px-2.5 py-1 text-emerald-300">Pitch 1-Klik</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Horizontal Ecosystem Telemetry Strip --}}
                    <div data-motion-reveal data-delay="120" class="mt-8 grid grid-cols-2 gap-3 border-t border-slate-800/80 pt-6 sm:grid-cols-4 text-xs">
                        <div class="rounded-xl border border-slate-800 bg-[#101722]/85 p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-slate-500">Engine Motion</span>
                            <span class="mt-1 block font-bold text-amber-300">Spring + Inertia Scroll</span>
                        </div>
                        <div class="rounded-xl border border-slate-800 bg-[#101722]/85 p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-slate-500">Total Deal Proyek</span>
                            <span data-count-to="{{ $dealJobsCount }}" class="mt-1 block font-bold text-white">{{ $dealJobsCount }}</span>
                        </div>
                        <div class="rounded-xl border border-slate-800 bg-[#101722]/85 p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-slate-500">Webhook Android</span>
                            <span class="mt-1 block font-bold {{ $whatsappWebhookConfigured ? 'text-emerald-400' : 'text-amber-300' }}">
                                {{ $whatsappWebhookConfigured ? 'Token Aktif' : 'Siap Diset' }}
                            </span>
                        </div>
                        <div class="rounded-xl border border-slate-800 bg-[#101722]/85 p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-slate-500">Mode Aplikasi</span>
                            <span class="mt-1 block font-bold text-sky-300">PWA Installable</span>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ================================================================ --}}
            {{-- VIEW 2: DASHBOARD KEUANGAN                                      --}}
            {{-- ================================================================ --}}
            <section
                x-ref="section_keuangan"
                x-show="activeSection === 'keuangan'"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-3"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-data="{
                    financeTab: 'analytics',
                    financeTabSwitching: false,
                    financeTabTimer: null,
                    quickOpen: false,
                    cycleModalOpen: false,
                    txType: 'expense',
                    amount: '',
                    note: '',
                    switchFinanceTab(tab) {
                        if (this.financeTab === tab) return;
                        clearTimeout(this.financeTabTimer);
                        this.financeTabSwitching = true;
                        this.financeTab = tab;
                        this.financeTabTimer = setTimeout(() => {
                            this.financeTabSwitching = false;
                        }, 340);
                    },
                    openQuick(type) {
                        this.txType = type;
                        this.quickOpen = true;
                        this.$nextTick(() => this.$refs.amountInput?.focus());
                    },
                    addChip(val) {
                        const cur = parseInt(this.amount || '0', 10);
                        this.amount = String((isNaN(cur) ? 0 : cur) + val);
                    }
                }"
                x-init="$watch('cycleModalOpen', v => { document.documentElement.dataset.modalLock = v ? 'true' : 'false'; })"
                class="grid grid-cols-1 gap-5 xl:grid-cols-12 items-stretch"
            >
                {{-- LEFT (5 COLS): SAFE-TO-SPEND HERO, QUICK INPUT & WISHLIST/RIWAYAT --}}
                <div
                    data-motion-reveal
                    data-delay="20"
                    class="clay-card framer-card xl:col-span-5 flex h-full flex-col rounded-3xl p-5 {{ $budgetSummary['is_over_budget_today'] ? 'border-rose-500/45' : '' }}"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wider text-amber-400">Safe-to-Spend</span>
                            <h2 class="text-base font-bold text-white">Jatah Aman Hari Ini</h2>
                        </div>
                        <button
                            type="button"
                            @click="cycleModalOpen = true"
                            class="clay-pill rounded-full px-3.5 py-1.5 text-xs font-semibold text-slate-200 hover:text-white cursor-pointer"
                        >
                            Atur Siklus
                        </button>
                    </div>

                    {{-- Hero Daily Allowance (Sunken Clay Inset Container) --}}
                    <div class="clay-inset mt-3.5 rounded-2xl p-4 {{ $budgetSummary['is_over_budget_today'] ? 'border-rose-500/35' : 'border-emerald-500/20' }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <div
                                data-count-to="{{ $budgetSummary['jatah_hari_ini'] }}"
                                data-count-prefix="Rp "
                                class="text-3xl font-extrabold tracking-tight {{ $budgetSummary['is_over_budget_today'] ? 'text-rose-400' : 'text-[#34D399] drop-shadow-[0_0_14px_rgba(52,211,153,0.3)]' }}"
                            >
                                Rp {{ number_format($budgetSummary['jatah_hari_ini'], 0, ',', '.') }}
                            </div>
                            <span class="clay-pill rounded-full px-3 py-0.5 text-xs font-semibold {{ $budgetSummary['is_over_budget_today'] ? 'text-rose-300 animate-pulse' : 'text-[#34D399]' }}">
                                {{ $budgetSummary['is_over_budget_today'] ? 'Melebihi Batas!' : 'Aman Hari Ini' }}
                            </span>
                        </div>

                        <div class="mt-2.5 h-2 w-full overflow-hidden rounded-full bg-[#0b1016] p-0.5">
                            <div
                                class="h-full rounded-full transition-all duration-700 ease-out {{ $budgetSummary['is_over_budget_today'] ? 'bg-gradient-to-r from-rose-500 to-amber-500' : 'bg-gradient-to-r from-[#34D399] to-teal-300 shadow-[0_0_8px_rgba(52,211,153,0.45)]' }}"
                                style="width: {{ $budgetSpendRatio }}%"
                            ></div>
                        </div>

                        @if ($budgetSummary['is_over_budget_today'])
                            <p class="mt-2 text-xs font-medium text-rose-300">
                                Pengeluaran hari ini (Rp {{ number_format($budgetSummary['pengeluaran_hari_ini'], 0, ',', '.') }}) melewati jatah harian. Jatah besok ikut terpotong!
                            </p>
                        @else
                            <p class="mt-2 text-xs text-slate-400">
                                Keluar hari ini: <strong class="text-slate-200">Rp {{ number_format($budgetSummary['pengeluaran_hari_ini'], 0, ',', '.') }}</strong>
                                • Sisa aman: <strong class="text-[#34D399]">Rp {{ number_format(max(0, $budgetSummary['jatah_hari_ini'] - $budgetSummary['pengeluaran_hari_ini']), 0, ',', '.') }}</strong>
                            </p>
                        @endif

                        <div class="mt-3 grid grid-cols-3 gap-2 border-t border-white/[0.06] pt-2.5 text-xs">
                            <div>
                                <span class="block text-[11px] text-slate-400">Dana Bebas</span>
                                <span class="font-semibold {{ ($budgetSummary['available_balance'] ?? $budgetSummary['sisa_saldo']) < 0 ? 'text-rose-400' : 'text-white' }}">Rp {{ number_format($budgetSummary['available_balance'] ?? $budgetSummary['sisa_saldo'], 0, ',', '.') }}</span>
                            </div>
                            <div>
                                <span class="block text-[11px] text-slate-400">Total Masuk</span>
                                <span class="font-semibold text-[#34D399]">+Rp {{ number_format($budgetSummary['total_income'], 0, ',', '.') }}</span>
                            </div>
                            <div>
                                <span class="block text-[11px] text-slate-400">Sisa Siklus</span>
                                <span class="font-semibold text-white">{{ $budgetSummary['sisa_hari'] }} hari</span>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="switchFinanceTab('bills')"
                            class="clay-subcard mt-3 flex w-full items-center justify-between rounded-xl px-3.5 py-2 text-[11px] hover:border-amber-400/40 transition cursor-pointer"
                        >
                            <span class="inline-flex items-center gap-1.5 text-slate-300">
                                <i class="fa-solid fa-file-invoice-dollar text-amber-400"></i>
                                <span>Tagihan Terkunci</span>
                            </span>
                            <span class="font-mono font-bold {{ ($budgetSummary['locked_bills_total'] ?? 0) > 0 ? 'text-amber-300' : 'text-slate-400' }}">
                                {{ ($budgetSummary['locked_bills_total'] ?? 0) > 0 ? '−Rp ' . number_format($budgetSummary['locked_bills_total'], 0, ',', '.') : 'Rp 0' }}
                            </span>
                        </button>
                    </div>

                    {{-- Quick Input Tactile Clay Triggers --}}
                    <div class="mt-3 grid grid-cols-3 gap-2.5">
                        <button type="button" @click="openQuick('expense')" class="clay-pill inline-flex items-center justify-center gap-1.5 rounded-full border-rose-500/30 py-2 text-xs font-semibold text-rose-300 cursor-pointer"><i class="fa-solid fa-minus text-[10px]"></i><span>Keluar</span></button>
                        <button type="button" @click="openQuick('income')" class="clay-pill inline-flex items-center justify-center gap-1.5 rounded-full border-emerald-500/30 py-2 text-xs font-semibold text-[#34D399] cursor-pointer"><i class="fa-solid fa-plus text-[10px]"></i><span>Masuk</span></button>
                        <button type="button" @click="openQuick('wishlist')" class="clay-pill inline-flex items-center justify-center gap-1.5 rounded-full border-amber-400/30 py-2 text-xs font-semibold text-amber-300 cursor-pointer"><i class="fa-solid fa-hourglass-half text-[10px]"></i><span>Wishlist</span></button>
                    </div>

                    {{-- Quick Transaction Inline Form --}}
                    <form
                        x-cloak
                        x-show="quickOpen"
                        x-transition
                        method="POST"
                        action="{{ route('transactions.store') }}"
                        class="clay-inset mt-3 rounded-2xl p-3.5 space-y-2.5"
                    >
                        @csrf
                        <div class="flex items-center justify-between">
                            <div class="flex gap-1.5">
                                <button type="button" @click="txType = 'expense'" :class="txType === 'expense' ? 'bg-rose-600 text-white' : 'clay-pill text-slate-400'" class="rounded-full px-3 py-1 text-xs font-semibold cursor-pointer">Keluar</button>
                                <button type="button" @click="txType = 'income'" :class="txType === 'income' ? 'clay-pill-mint font-bold' : 'clay-pill text-slate-400'" class="rounded-full px-3 py-1 text-xs font-semibold cursor-pointer">Masuk</button>
                                <button type="button" @click="txType = 'wishlist'" :class="txType === 'wishlist' ? 'bg-amber-400 text-slate-950 font-bold' : 'clay-pill text-slate-400'" class="rounded-full px-3 py-1 text-xs font-semibold cursor-pointer">Wishlist 48j</button>
                            </div>
                            <button type="button" @click="quickOpen = false" class="text-xs text-slate-400 hover:text-white cursor-pointer">Tutup</button>
                        </div>

                        <input type="hidden" name="type" :value="txType">

                        <input x-ref="amountInput" x-model="amount" type="number" name="amount" min="1" required inputmode="numeric" placeholder="Nominal (Rp)..." class="clay-inset w-full rounded-xl px-3.5 py-2.5 text-sm text-white placeholder:text-slate-500 focus:border-emerald-400/60 focus:outline-none">

                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" @click="addChip(10000)" class="clay-pill rounded-full px-2.5 py-0.5 text-[11px] text-slate-300 cursor-pointer">+10rb</button>
                            <button type="button" @click="addChip(25000)" class="clay-pill rounded-full px-2.5 py-0.5 text-[11px] text-slate-300 cursor-pointer">+25rb</button>
                            <button type="button" @click="addChip(50000)" class="clay-pill rounded-full px-2.5 py-0.5 text-[11px] text-slate-300 cursor-pointer">+50rb</button>
                            <button type="button" @click="addChip(100000)" class="clay-pill rounded-full px-2.5 py-0.5 text-[11px] text-slate-300 cursor-pointer">+100rb</button>
                        </div>

                        <input x-model="note" type="text" name="note" required maxlength="255" :placeholder="txType === 'wishlist' ? 'Barang impulsif apa?' : 'Catatan transaksi...'" class="clay-inset w-full rounded-xl px-3.5 py-2.5 text-sm text-white placeholder:text-slate-500 focus:border-emerald-400/60 focus:outline-none">

                        <button type="submit" class="clay-pill-white w-full rounded-full px-4 py-2 text-xs font-bold cursor-pointer">
                            Simpan Transaksi
                        </button>
                    </form>

                    {{-- Wishlist & Riwayat Scroll Stage --}}
                    <div class="mt-4 flex-1 max-h-[300px] overflow-y-auto custom-scroll space-y-4 border-t border-slate-800/80 pt-3.5 pr-1">
                        <div>
                            <div class="mb-2 flex items-center justify-between">
                                <h3 class="text-xs font-semibold uppercase tracking-wider text-amber-300">Wishlist Tahan Dulu (48 Jam)</h3>
                                <span class="text-xs text-slate-400">{{ $wishlistItems->count() }} item</span>
                            </div>

                            @if ($wishlistItems->isEmpty())
                                <p class="rounded-xl border border-dashed border-slate-700/80 px-3 py-4 text-center text-xs text-slate-500">
                                    Belum ada wishlist impulsif. Mantap!
                                </p>
                            @else
                                <div class="space-y-2">
                                    @foreach ($wishlistItems as $item)
                                        @php
                                            $unlockMs = $item->unlock_at?->getTimestampMs() ?? 0;
                                            $serverUnlocked = $item->isUnlocked();
                                        @endphp
                                        <div x-data="wishlistCountdown({{ $unlockMs }}, @js($serverUnlocked))" class="rounded-xl border border-slate-700/60 bg-[#101722]/85 p-3">
                                            <div class="flex items-start justify-between gap-2">
                                                <div>
                                                    <p class="text-sm font-semibold text-white">{{ $item->note }}</p>
                                                    <p class="text-xs font-medium text-amber-300">Rp {{ number_format($item->amount, 0, ',', '.') }}</p>
                                                </div>
                                                <span :class="unlocked ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-400/15 text-amber-300'" class="shrink-0 rounded-full px-2.5 py-0.5 font-mono text-[11px] font-semibold" x-text="label"></span>
                                            </div>

                                            <div class="mt-2.5 flex items-center gap-2">
                                                <form method="POST" action="{{ route('transactions.purchase', $item) }}" class="flex-1">
                                                    @csrf
                                                    <button
                                                        type="submit"
                                                        @if (! $serverUnlocked) disabled @endif
                                                        :disabled="!unlocked"
                                                        :class="unlocked ? 'bg-white text-slate-950 hover:bg-slate-100 cursor-pointer' : 'bg-slate-800 text-slate-500 cursor-not-allowed opacity-60'"
                                                        class="btn-framer inline-flex w-full items-center justify-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold"
                                                    >
                                                        <span x-show="!unlocked" class="inline-flex items-center gap-1.5"><i class="fa-solid fa-lock text-[10px]"></i><span>Beli Sekarang (Terkunci)</span></span>
                                                        <span x-show="unlocked" x-cloak class="inline-flex items-center gap-1.5"><i class="fa-solid fa-check text-[10px]"></i><span>Beli Sekarang</span></span>
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('transactions.destroy', $item) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn-framer rounded-full border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-slate-300 hover:text-rose-300 cursor-pointer">Batal</button>
                                                </form>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        @if ($recentTransactions->isNotEmpty())
                            <div class="border-t border-slate-800/80 pt-3">
                                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Riwayat Terbaru</h3>
                                <div class="space-y-1.5">
                                    @foreach ($recentTransactions as $tx)
                                        <div class="flex items-center justify-between gap-2 rounded-xl bg-[#101722]/75 px-3 py-2 text-xs">
                                            <div class="min-w-0">
                                                <span class="truncate block font-medium text-slate-200">{{ $tx->note }}</span>
                                                <span class="text-[11px] text-slate-500">{{ $tx->created_at?->diffForHumans() }}</span>
                                            </div>
                                            <div class="flex items-center gap-2 shrink-0">
                                                <span class="font-semibold {{ $tx->type === \App\Enums\TransactionType::Income ? 'text-emerald-400' : 'text-rose-400' }}">
                                                    {{ $tx->type === \App\Enums\TransactionType::Income ? '+' : '-' }}Rp {{ number_format($tx->amount, 0, ',', '.') }}
                                                </span>
                                                <form method="POST" action="{{ route('transactions.destroy', $tx) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" title="Hapus" class="text-slate-500 hover:text-rose-400 cursor-pointer">×</button>
                                                </form>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- Modal Atur Siklus --}}
                    <div x-cloak x-show="cycleModalOpen" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm">
                        <div @click.outside="cycleModalOpen = false" class="w-full max-w-md rounded-2xl border border-slate-700 bg-[#182230] p-5 shadow-2xl">
                            <div class="mb-4 flex items-center justify-between">
                                <h3 class="text-base font-bold text-white">Mulai Siklus Budget Baru</h3>
                                <button type="button" @click="cycleModalOpen = false" class="text-slate-400 hover:text-white cursor-pointer" aria-label="Tutup modal"><i class="fa-solid fa-xmark"></i></button>
                            </div>
                            <form method="POST" action="{{ route('budget-cycles.store') }}" class="space-y-3">
                                @csrf
                                <div>
                                    <label class="block text-xs text-slate-400 mb-1">Total Budget Siklus (Rp)</label>
                                    <input type="number" name="total_budget" min="1000" required value="{{ $activeCycle?->total_budget ?? 350000 }}" class="w-full rounded-xl border border-slate-700 bg-[#101722] px-3 py-2 text-sm text-white">
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs text-slate-400 mb-1">Tanggal Mulai</label>
                                        <input type="date" name="start_date" required value="{{ today()->toDateString() }}" class="w-full rounded-xl border border-slate-700 bg-[#101722] px-3 py-2 text-sm text-white">
                                    </div>
                                    <div>
                                        <label class="block text-xs text-slate-400 mb-1">Tanggal Selesai</label>
                                        <input type="date" name="end_date" required value="{{ today()->addDays(6)->toDateString() }}" class="w-full rounded-xl border border-slate-700 bg-[#101722] px-3 py-2 text-sm text-white">
                                    </div>
                                </div>
                                <button type="submit" class="btn-framer btn-sheen w-full rounded-full bg-white px-4 py-2.5 text-sm font-bold text-slate-950 hover:bg-slate-100 cursor-pointer">
                                    Aktifkan Siklus Baru
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- RIGHT (7 COLS): ANALITIK, SIMULATOR, M-BANKING & TIMELINE KEUANGAN --}}
                <div
                    data-motion-reveal
                    data-delay="90"
                    class="clay-card framer-card xl:col-span-7 flex h-full flex-col rounded-3xl p-5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/[0.06] pb-3.5">
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wider text-amber-400">Intelijen Keuangan</span>
                            <h2 class="text-base font-bold text-white">Analitik, Simulator, m-Banking, Timeline &amp; Tagihan</h2>
                        </div>

                        <div
                            x-pill="financeTab"
                            class="clay-inset relative flex flex-wrap gap-1 rounded-full p-1 text-xs font-semibold"
                        >
                            <div data-layout-pill aria-hidden="true" class="pointer-events-none absolute left-0 top-0 z-0 rounded-full bg-white shadow-md opacity-0"></div>
                            <button type="button" data-pill-value="analytics" @click="switchFinanceTab('analytics')" :class="financeTab === 'analytics' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 inline-flex items-center gap-1.5 rounded-full px-3 py-1 transition-colors cursor-pointer"><i class="fa-solid fa-chart-column text-[11px]"></i><span>Analitik</span></button>
                            <button type="button" data-pill-value="simulator" @click="switchFinanceTab('simulator')" :class="financeTab === 'simulator' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 inline-flex items-center gap-1.5 rounded-full px-3 py-1 transition-colors cursor-pointer"><i class="fa-solid fa-calculator text-[11px]"></i><span>Simulator</span></button>
                            <button type="button" data-pill-value="mbanking" @click="switchFinanceTab('mbanking')" :class="financeTab === 'mbanking' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 inline-flex items-center gap-1.5 rounded-full px-3 py-1 transition-colors cursor-pointer"><i class="fa-solid fa-building-columns text-[11px]"></i><span>m-Banking</span></button>
                            <button type="button" data-pill-value="timeline" @click="switchFinanceTab('timeline')" :class="financeTab === 'timeline' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 inline-flex items-center gap-1.5 rounded-full px-3 py-1 transition-colors cursor-pointer"><i class="fa-regular fa-calendar-days text-[11px]"></i><span>Timeline</span></button>
                            <button type="button" data-pill-value="bills" @click="switchFinanceTab('bills')" :class="financeTab === 'bills' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 inline-flex items-center gap-1.5 rounded-full px-3 py-1 transition-colors cursor-pointer"><i class="fa-solid fa-file-invoice-dollar text-[11px]"></i><span>Tagihan ({{ $lockedBills->where('is_paid', false)->count() }})</span></button>
                        </div>
                    </div>

                    <div class="mt-4 flex-1 overflow-y-auto custom-scroll pr-1">
                        {{-- SKELETON TRANSISI TAB INTELIJEN KEUANGAN --}}
                        <div x-cloak x-show="financeTabSwitching" aria-label="Memuat tab keuangan" class="skeleton-card space-y-4">
                            <div class="flex items-center justify-between gap-2">
                                <div class="skeleton h-4 w-48 rounded-md"></div>
                                <div class="skeleton skeleton-delay-1 h-3.5 w-28 rounded-full"></div>
                            </div>
                            <div class="rounded-2xl border border-slate-800/80 bg-[#101722]/70 p-4">
                                <div class="grid h-36 grid-cols-7 items-end gap-2.5 pt-2">
                                    <div class="skeleton h-16 rounded-t-xl"></div>
                                    <div class="skeleton skeleton-delay-1 h-24 rounded-t-xl"></div>
                                    <div class="skeleton skeleton-delay-2 h-14 rounded-t-xl"></div>
                                    <div class="skeleton skeleton-delay-3 h-28 rounded-t-xl"></div>
                                    <div class="skeleton skeleton-delay-1 h-20 rounded-t-xl"></div>
                                    <div class="skeleton skeleton-delay-2 h-32 rounded-t-xl"></div>
                                    <div class="skeleton skeleton-delay-3 h-22 rounded-t-xl"></div>
                                </div>
                            </div>
                            <div class="grid grid-cols-3 gap-2.5">
                                <div class="skeleton h-16 rounded-xl"></div>
                                <div class="skeleton skeleton-delay-1 h-16 rounded-xl"></div>
                                <div class="skeleton skeleton-delay-2 h-16 rounded-xl"></div>
                            </div>
                        </div>

                        {{-- TAB: ANALITIK --}}
                        <div x-show="!financeTabSwitching && financeTab === 'analytics'" x-data="budgetAnalyticsChart(@js($budgetAnalytics))" class="space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-white">Tren Pengeluaran vs Jatah Aman</h3>
                                <div class="flex items-center gap-3 text-[11px] font-semibold">
                                    <span class="inline-flex items-center gap-1 text-emerald-300"><span class="h-2 w-2 rounded-full bg-emerald-400"></span> Aman</span>
                                    <span class="inline-flex items-center gap-1 text-rose-300"><span class="h-2 w-2 rounded-full bg-rose-400"></span> Overlimit</span>
                                    <span class="inline-flex items-center gap-1 text-amber-300"><span class="h-0.5 w-3 bg-amber-400"></span> Batas Aman</span>
                                </div>
                            </div>

                            <div class="rounded-xl border border-slate-800 bg-[#101722]/85 px-3.5 py-2.5 text-xs">
                                <template x-if="selectedDay">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-white" x-text="selectedDay.label"></span>
                                            <span :class="selectedDay.is_future ? 'bg-slate-800 text-slate-300' : (selectedDay.is_over ? 'bg-rose-500/20 text-rose-300' : 'bg-emerald-500/20 text-emerald-300')" class="rounded-full px-2 py-0.5 text-[10px] font-semibold" x-text="selectedDay.is_future ? 'Proyeksi' : (selectedDay.is_over ? 'Overlimit' : 'Aman')"></span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-3 font-mono text-[11px]">
                                            <span class="text-slate-400">Keluar: <strong class="text-white" x-text="formatRp(selectedDay.expense)"></strong></span>
                                            <span class="text-slate-400">Batas: <strong class="text-amber-300" x-text="formatRp(selectedDay.safe_limit)"></strong></span>
                                        </div>
                                    </div>
                                </template>
                                <template x-if="!selectedDay">
                                    <span class="text-slate-500">Belum ada siklus budget aktif.</span>
                                </template>
                            </div>

                            <div class="rounded-2xl border border-slate-800 bg-[#101722]/75 p-4">
                                @if ($budgetAnalytics['daily_series'] === [])
                                    <div class="flex h-44 items-center justify-center text-xs text-slate-500">Buat siklus budget aktif untuk memantau grafik harian.</div>
                                @else
                                    <div class="relative flex h-44 items-end gap-2 pt-3">
                                        <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-3 bottom-6 flex flex-col justify-between">
                                            <div class="border-t border-dashed border-slate-800"></div>
                                            <div class="border-t border-dashed border-slate-800"></div>
                                        </div>
                                        <template x-for="(day, idx) in analytics.daily_series" :key="day.date">
                                            <button type="button" @mouseenter="activeDate = day.date" @click="activeDate = day.date" class="group relative flex h-full flex-1 flex-col items-center justify-end cursor-pointer focus:outline-none">
                                                <div class="relative flex w-full flex-1 items-end justify-center px-0.5 pb-1">
                                                    <div class="pointer-events-none absolute inset-x-1 z-10 border-t-2 border-dashed border-amber-400/80" :style="`bottom: ${calcHeight(Math.max(0, day.safe_limit))}%`"></div>
                                                    <div
                                                        class="analytics-bar-rise w-full max-w-[34px] rounded-t-lg transition-all duration-500"
                                                        :class="day.is_future ? 'border border-dashed border-slate-700 bg-slate-800/30' : (day.is_over ? 'bg-gradient-to-t from-rose-600/85 to-rose-400' : (day.expense > 0 ? 'bg-gradient-to-t from-emerald-600/80 to-emerald-400' : 'bg-slate-800'))"
                                                        :style="`height: ${day.is_future ? Math.max(10, calcHeight(Math.max(0, day.safe_limit))) : Math.max(day.expense > 0 ? 12 : 6, calcHeight(day.expense))}%; animation-delay: ${idx * 65}ms`"
                                                    ></div>
                                                </div>
                                                <span class="mt-1 text-[10px] font-semibold" :class="activeDate === day.date ? 'text-amber-300' : (day.is_today ? 'text-emerald-400' : 'text-slate-500')" x-text="day.short_day"></span>
                                            </button>
                                        </template>
                                    </div>
                                @endif
                            </div>

                            <div class="grid grid-cols-3 gap-2.5 text-xs">
                                <div class="rounded-xl border border-slate-800 bg-[#101722]/75 p-3">
                                    <span class="block text-[11px] text-slate-400">Rata-rata / Hari</span>
                                    <span class="mt-0.5 block font-bold text-white">Rp {{ number_format($budgetAnalytics['avg_daily_expense'], 0, ',', '.') }}</span>
                                </div>
                                <div class="rounded-xl border border-slate-800 bg-[#101722]/75 p-3">
                                    <span class="block text-[11px] text-slate-400">Proyeksi Akhir</span>
                                    <span class="mt-0.5 block font-bold {{ $budgetAnalytics['projected_end_balance'] >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                                        {{ $budgetAnalytics['projected_end_balance'] >= 0 ? '+' : '-' }}Rp {{ number_format(abs($budgetAnalytics['projected_end_balance']), 0, ',', '.') }}
                                    </span>
                                </div>
                                <div class="rounded-xl border border-slate-800 bg-[#101722]/75 p-3">
                                    <span class="block text-[11px] text-slate-400">Ditahan Wishlist</span>
                                    <span class="mt-0.5 block font-bold text-amber-300">Rp {{ number_format($budgetAnalytics['wishlist_total'], 0, ',', '.') }}</span>
                                </div>
                            </div>

                            @if ($budgetAnalytics['top_expenses'] !== [])
                                <div class="border-t border-slate-800/80 pt-3 space-y-2">
                                    <span class="block text-xs font-semibold uppercase tracking-wider text-slate-400">Top Pengeluaran Siklus Ini</span>
                                    @foreach ($budgetAnalytics['top_expenses'] as $leak)
                                        <div class="space-y-1">
                                            <div class="flex items-center justify-between text-xs">
                                                <span class="truncate font-medium text-slate-200">{{ $leak['note'] }}</span>
                                                <span class="font-mono text-[11px] text-slate-300">Rp {{ number_format($leak['amount'], 0, ',', '.') }} ({{ $leak['percent'] }}%)</span>
                                            </div>
                                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-800">
                                                <div class="h-full rounded-full bg-gradient-to-r from-amber-400 to-rose-400" style="width: {{ max(4, $leak['percent']) }}%"></div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        {{-- TAB: SIMULATOR --}}
                        <div x-cloak x-show="!financeTabSwitching && financeTab === 'simulator'" x-data="spendingSimulator({{ $budgetSummary['available_balance'] ?? $budgetSummary['sisa_saldo'] }}, {{ $budgetSummary['sisa_hari'] }}, {{ $budgetSummary['jatah_hari_ini'] }}, {{ $budgetSummary['pengeluaran_hari_ini'] }})" class="space-y-3.5">
                            <div class="flex items-center justify-between">
                                <h3 class="text-sm font-bold text-white">Kalau Beli Ini, Jatah Besok Jadi Berapa?</h3>
                                <button type="button" x-show="simAmount > 0" x-cloak @click="resetSim()" class="text-xs text-slate-400 hover:text-white cursor-pointer">Reset</button>
                            </div>

                            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                <input x-model.number="simAmount" type="number" min="0" step="1000" inputmode="numeric" placeholder="Rencana harga (Rp)" class="w-full rounded-xl border border-slate-700 bg-[#101722] px-3.5 py-2.5 text-sm font-semibold text-white placeholder:text-slate-500 focus:border-amber-400 focus:outline-none">
                                <input x-model="simNote" type="text" maxlength="120" placeholder="Nama barang (opsional)" class="w-full rounded-xl border border-slate-700 bg-[#101722] px-3.5 py-2.5 text-sm text-white placeholder:text-slate-500 focus:border-amber-400 focus:outline-none">
                            </div>

                            <div class="flex flex-wrap gap-1.5">
                                <button type="button" @click="addSim(15000)" class="btn-framer rounded-full bg-slate-800 px-3 py-1 text-xs text-slate-200 hover:bg-slate-700 cursor-pointer">+15rb</button>
                                <button type="button" @click="addSim(25000)" class="btn-framer rounded-full bg-slate-800 px-3 py-1 text-xs text-slate-200 hover:bg-slate-700 cursor-pointer">+25rb</button>
                                <button type="button" @click="addSim(50000)" class="btn-framer rounded-full bg-slate-800 px-3 py-1 text-xs text-slate-200 hover:bg-slate-700 cursor-pointer">+50rb</button>
                                <button type="button" @click="addSim(100000)" class="btn-framer rounded-full bg-slate-800 px-3 py-1 text-xs text-slate-200 hover:bg-slate-700 cursor-pointer">+100rb</button>
                                @foreach ($wishlistItems->take(2) as $wish)
                                    <button type="button" @click="loadWishlist({{ $wish->amount }}, @js($wish->note))" class="btn-framer rounded-full border border-amber-400/35 bg-amber-400/10 px-3 py-1 text-xs font-semibold text-amber-300 hover:bg-amber-400/20 cursor-pointer">
                                        Tes: {{ \Illuminate\Support\Str::limit($wish->note, 18) }}
                                    </button>
                                @endforeach
                            </div>

                            <div
                                class="rounded-2xl border p-4 transition-colors"
                                :class="{
                                    'border-slate-800 bg-[#101722]/75': !hasInput,
                                    'border-emerald-500/40 bg-emerald-950/20': hasInput && verdict === 'safe',
                                    'border-amber-400/40 bg-amber-950/20': hasInput && verdict === 'caution',
                                    'border-rose-500/45 bg-rose-950/25': hasInput && verdict === 'danger',
                                }"
                            >
                                <div class="grid grid-cols-2 gap-4 text-xs">
                                    <div>
                                        <span class="block text-slate-400">Jatah Harian Baru</span>
                                        <div class="mt-1 flex items-baseline gap-2">
                                            <span class="text-xl font-extrabold" :class="{ 'text-slate-200': !hasInput, 'text-emerald-400': hasInput && verdict === 'safe', 'text-amber-300': hasInput && verdict === 'caution', 'text-rose-400': hasInput && verdict === 'danger' }" x-text="formatRp(projectedDaily)"></span>
                                            <span x-show="hasInput && dailyDelta !== 0" class="font-mono text-xs font-semibold text-rose-400" x-text="`(${formatRp(dailyDelta)})`"></span>
                                        </div>
                                    </div>
                                    <div>
                                        <span class="block text-slate-400" x-text="sisaHari > 1 ? 'Proyeksi Jatah Besok' : 'Sisa Saldo Siklus'"></span>
                                        <span class="mt-1 block text-xl font-extrabold" :class="projectedTomorrow < 0 ? 'text-rose-400' : 'text-white'" x-text="formatRp(sisaHari > 1 ? projectedTomorrow : projectedBalance)"></span>
                                    </div>
                                </div>

                                <p class="mt-2.5 text-xs font-medium" :class="verdictTextClass" x-text="verdictMessage"></p>

                                <div x-cloak x-show="hasInput" class="mt-3.5 flex flex-wrap gap-2">
                                    <form method="POST" action="{{ route('transactions.store') }}" class="flex-1">
                                        @csrf
                                        <input type="hidden" name="type" value="wishlist">
                                        <input type="hidden" name="amount" :value="Math.max(1, Number(simAmount || 0))">
                                        <input type="hidden" name="note" :value="simNote.trim() || 'Barang hasil simulasi'">
                                        <button type="submit" class="btn-framer inline-flex w-full items-center justify-center gap-1.5 rounded-full border border-amber-400/40 bg-amber-400/15 px-3 py-2 text-xs font-bold text-amber-200 hover:bg-amber-400/25 cursor-pointer"><i class="fa-solid fa-hourglass-half text-[11px]"></i><span>Tahan ke Wishlist 48j</span></button>
                                    </form>
                                    <form method="POST" action="{{ route('transactions.store') }}" class="flex-1">
                                        @csrf
                                        <input type="hidden" name="type" value="expense">
                                        <input type="hidden" name="amount" :value="Math.max(1, Number(simAmount || 0))">
                                        <input type="hidden" name="note" :value="simNote.trim() || 'Belanja disimulasikan'">
                                        <button type="submit" class="btn-framer inline-flex w-full items-center justify-center gap-1.5 rounded-full border border-slate-700 bg-slate-800 px-3 py-2 text-xs font-semibold text-slate-200 hover:bg-slate-700 cursor-pointer"><i class="fa-solid fa-minus text-[10px]"></i><span>Tetap Catat Keluar</span></button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        {{-- TAB: M-BANKING SURVIVAL ADVISOR --}}
                        <div x-cloak x-show="!financeTabSwitching && financeTab === 'mbanking'" x-data="mbankingSurvivalAdvisor({{ (int) ($activeCycle?->mbanking_balance ?? $budgetSummary['sisa_saldo']) }}, {{ (int) $budgetAnalytics['avg_daily_expense'] }}, {{ (int) $budgetSummary['sisa_saldo'] }}, {{ (int) $newJobsCount }}, {{ (int) ($budgetSummary['locked_bills_total'] ?? 0) }})" class="space-y-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-white">Estimasi Daya Tahan Saldo m-Banking</h3>
                                <span class="rounded-full border px-2.5 py-0.5 text-[11px] font-bold" :class="adviceBadgeClass" x-text="advice.mode"></span>
                            </div>

                            <div class="rounded-2xl border border-slate-800 bg-[#101722]/85 p-3.5 space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="text-xs font-semibold text-slate-300">Sisa Uang di m-Banking Sekarang (Rp)</label>
                                    <button type="button" @click="balance = Math.max(0, sisaSaldoSiklus)" class="text-xs font-medium text-amber-400 hover:text-amber-300 cursor-pointer">Pakai Sisa Siklus</button>
                                </div>
                                <input x-model.number="balance" type="number" min="0" step="5000" inputmode="numeric" placeholder="Contoh: 250000" class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3.5 py-2.5 text-base font-bold text-white focus:border-emerald-400 focus:outline-none">
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" @click="balance = 100000" class="btn-framer rounded-full bg-slate-800 px-3 py-1 text-xs text-slate-300 hover:bg-slate-700 cursor-pointer">100rb</button>
                                    <button type="button" @click="balance = 250000" class="btn-framer rounded-full bg-slate-800 px-3 py-1 text-xs text-slate-300 hover:bg-slate-700 cursor-pointer">250rb</button>
                                    <button type="button" @click="balance = 500000" class="btn-framer rounded-full bg-slate-800 px-3 py-1 text-xs text-slate-300 hover:bg-slate-700 cursor-pointer">500rb</button>
                                    <button type="button" @click="balance = 1000000" class="btn-framer rounded-full bg-slate-800 px-3 py-1 text-xs text-slate-300 hover:bg-slate-700 cursor-pointer">1jt</button>
                                </div>

                                <div class="pt-1">
                                    <div class="mb-1 flex items-center justify-between text-xs">
                                        <span class="text-slate-400">Simulasi rata-rata habis per hari:</span>
                                        <span class="font-mono font-bold text-amber-300" x-text="`${formatRp(customDaily)}/hr`"></span>
                                    </div>
                                    <input x-model.number="customDaily" type="range" min="15000" max="150000" step="5000" class="w-full accent-amber-400 cursor-pointer">
                                </div>

                                <div x-show="lockedBillsTotal > 0" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-400/30 bg-amber-400/10 px-3 py-2 text-[11px]">
                                    <span class="text-amber-200">Dipotong tagihan terkunci: <strong x-text="formatRp(lockedBillsTotal)"></strong></span>
                                    <span class="font-mono font-bold text-emerald-300" x-text="`Dana Bebas: ${formatRp(netBalance)}`"></span>
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-2.5 text-xs">
                                <div class="rounded-xl border border-slate-800 bg-[#101722]/75 p-3">
                                    <span class="block text-[11px] text-slate-400">Batas Aman 7 Hari</span>
                                    <span class="mt-0.5 block text-base font-extrabold text-emerald-400" x-text="`${formatRp(weeklyMaxPerDay)}/hr`"></span>
                                </div>
                                <div class="rounded-xl border border-slate-800 bg-[#101722]/75 p-3">
                                    <span class="block text-[11px] text-slate-400">Gaya Nyata</span>
                                    <span class="mt-0.5 block text-base font-extrabold" :class="paceDays >= 7 ? 'text-emerald-400' : 'text-rose-400'" x-text="`±${paceDays} hari`"></span>
                                    <span class="text-[10px] text-slate-500" x-text="`~${runOutDate(paceDays)}`"></span>
                                </div>
                                <div class="rounded-xl border border-slate-800 bg-[#101722]/75 p-3">
                                    <span class="block text-[11px] text-slate-400">Simulasi</span>
                                    <span class="mt-0.5 block text-base font-extrabold" :class="customDays >= 7 ? 'text-sky-300' : 'text-amber-300'" x-text="`±${customDays} hari`"></span>
                                    <span class="text-[10px] text-slate-500" x-text="`~${runOutDate(customDays)}`"></span>
                                </div>
                            </div>

                            <div class="rounded-2xl border p-3.5 space-y-2.5" :class="adviceCardClass">
                                <p class="text-xs font-semibold leading-relaxed" x-text="advice.headline"></p>
                                <div class="grid grid-cols-3 gap-2 text-center text-xs">
                                    <div class="rounded-xl bg-[#101722]/80 px-2 py-2">
                                        <span class="block text-[10px] text-slate-400" x-text="advice.split[0].label"></span>
                                        <span class="font-bold text-white" x-text="`${formatRp(advice.split[0].amount)}/hr`"></span>
                                    </div>
                                    <div class="rounded-xl bg-[#101722]/80 px-2 py-2">
                                        <span class="block text-[10px] text-slate-400" x-text="advice.split[1].label"></span>
                                        <span class="font-bold text-white" x-text="`${formatRp(advice.split[1].amount)}/hr`"></span>
                                    </div>
                                    <div class="rounded-xl bg-[#101722]/80 px-2 py-2">
                                        <span class="block text-[10px] text-slate-400" x-text="advice.split[2].label"></span>
                                        <span class="font-bold text-emerald-300" x-text="`${formatRp(advice.split[2].amount)}/hr`"></span>
                                    </div>
                                </div>
                                <ul class="space-y-1 text-[11px] text-slate-300">
                                    <template x-for="(tip, idx) in advice.tips" :key="idx">
                                        <li class="flex items-start gap-1.5"><span class="text-amber-400">•</span><span x-text="tip"></span></li>
                                    </template>
                                </ul>
                            </div>

                            <div class="flex gap-2">
                                <button type="button" @click="saveBalance(false)" :disabled="saving" class="btn-framer inline-flex flex-1 items-center justify-center gap-1.5 rounded-full border border-slate-700 bg-slate-800 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-700 cursor-pointer"><i class="fa-solid fa-floppy-disk text-xs"></i><span x-text="saving ? 'Menyimpan...' : 'Simpan Saldo'"></span></button>
                                <button type="button" @click="saveBalance(true)" :disabled="saving || balance < 1000" class="btn-framer btn-sheen inline-flex flex-1 items-center justify-center gap-1.5 rounded-full bg-white px-3 py-2 text-xs font-bold text-slate-950 hover:bg-slate-100 cursor-pointer"><i class="fa-solid fa-arrows-rotate text-xs"></i><span>Jadikan Budget 7 Hari</span></button>
                            </div>
                        </div>

                        {{-- TAB: TIMELINE KEUANGAN & SIKLUS --}}
                        <div x-cloak x-show="!financeTabSwitching && financeTab === 'timeline'" x-transition.opacity class="space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-bold text-white">Timeline Siklus &amp; Arus Kas</h3>
                                    <p class="text-[11px] text-slate-400">
                                        Jejak pengeluaran, pemasukan, &amp; kunci wishlist 48 jam dalam siklus aktif.
                                    </p>
                                </div>
                                @if ($activeCycle)
                                    <span class="rounded-full border border-amber-400/30 bg-amber-400/10 px-3 py-1 font-mono text-[11px] font-semibold text-amber-300">
                                        {{ $activeCycle->start_date->format('d M') }} → {{ $activeCycle->end_date->format('d M') }}
                                    </span>
                                @endif
                            </div>

                            {{-- Horizontal Cycle Horizon Timeline --}}
                            @if ($budgetAnalytics['daily_series'] !== [])
                                <div class="rounded-2xl border border-slate-800 bg-[#101722]/85 p-3.5 space-y-2.5">
                                    <div class="flex items-center justify-between text-[11px]">
                                        <span class="font-semibold text-slate-300">Horizon Hari Siklus</span>
                                        <span class="text-slate-400">Budget: <strong class="text-white">Rp {{ number_format($budgetSummary['total_budget'], 0, ',', '.') }}</strong></span>
                                    </div>
                                    <div class="relative flex items-center justify-between gap-1 pt-1">
                                        <div aria-hidden="true" class="pointer-events-none absolute inset-x-3 top-3.5 h-0.5 bg-slate-800"></div>
                                        @foreach ($budgetAnalytics['daily_series'] as $dayPoint)
                                            <div class="relative z-10 flex flex-1 flex-col items-center gap-1.5 text-center">
                                                <span
                                                    class="flex h-5 w-5 items-center justify-center rounded-full border text-[9px] font-bold transition {{ $dayPoint['is_today'] ? 'border-amber-300 bg-amber-400 text-slate-950 shadow-[0_0_12px_rgba(251,191,36,0.75)]' : ($dayPoint['is_future'] ? 'border-slate-700 bg-slate-900 text-slate-500' : ($dayPoint['is_over'] ? 'border-rose-400 bg-rose-500 text-white' : 'border-emerald-400 bg-emerald-500 text-slate-950')) }}"
                                                >
                                                    @if ($dayPoint['is_today'])
                                                        <i class="fa-solid fa-circle text-[6px]"></i>
                                                    @elseif ($dayPoint['is_future'])
                                                        <i class="fa-regular fa-circle text-[8px]"></i>
                                                    @elseif ($dayPoint['is_over'])
                                                        <i class="fa-solid fa-exclamation text-[8px]"></i>
                                                    @else
                                                        <i class="fa-solid fa-check text-[8px]"></i>
                                                    @endif
                                                </span>
                                                <span class="text-[10px] font-semibold {{ $dayPoint['is_today'] ? 'text-amber-300' : 'text-slate-400' }}">
                                                    {{ $dayPoint['short_day'] }}
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            {{-- Chronological Cashflow & Wishlist Rail --}}
                            <div class="relative pl-6 space-y-3">
                                <div aria-hidden="true" class="pointer-events-none absolute left-2.5 top-2 bottom-2 w-0.5 rounded-full bg-gradient-to-b from-amber-400/70 via-emerald-400/50 to-slate-800"></div>

                                @forelse ($financeTimeline as $event)
                                    @php
                                        $isWishlist = $event->type === \App\Enums\TransactionType::Wishlist;
                                        $isIncome = $event->type === \App\Enums\TransactionType::Income;
                                    @endphp
                                    <div class="relative rounded-xl border {{ $isWishlist ? 'border-amber-400/30 bg-amber-950/15' : ($isIncome ? 'border-emerald-500/30 bg-emerald-950/15' : 'border-slate-800 bg-[#101722]/85') }} px-3.5 py-2.5">
                                        <span
                                            aria-hidden="true"
                                            class="absolute -left-[1.22rem] top-3.5 h-3 w-3 rounded-full border-2 border-[#182230] {{ $isWishlist ? 'bg-amber-400 shadow-[0_0_10px_rgba(251,191,36,0.7)]' : ($isIncome ? 'bg-emerald-400' : 'bg-rose-400') }}"
                                        ></span>
                                        <div class="flex items-start justify-between gap-2 text-xs">
                                            <div class="min-w-0">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold {{ $isWishlist ? 'bg-amber-400/20 text-amber-300' : ($isIncome ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300') }}">
                                                        @if ($isWishlist)
                                                            <i class="fa-solid fa-hourglass-half text-[9px]"></i>
                                                            <span>Wishlist Lock 48j</span>
                                                        @elseif ($isIncome)
                                                            <i class="fa-solid fa-plus text-[9px]"></i>
                                                            <span>Pemasukan</span>
                                                        @else
                                                            <i class="fa-solid fa-minus text-[9px]"></i>
                                                            <span>Pengeluaran</span>
                                                        @endif
                                                    </span>
                                                    <span class="text-[10px] text-slate-500">{{ $event->created_at?->diffForHumans() }}</span>
                                                </div>
                                                <p class="mt-1 font-semibold text-white truncate">{{ $event->note }}</p>
                                            </div>
                                            <span class="font-mono text-xs font-bold shrink-0 {{ $isWishlist ? 'text-amber-300' : ($isIncome ? 'text-emerald-400' : 'text-rose-400') }}">
                                                {{ $isIncome ? '+' : ($isWishlist ? '' : '−') }}Rp {{ number_format($event->amount, 0, ',', '.') }}
                                            </span>
                                        </div>
                                    </div>
                                @empty
                                    <div class="rounded-xl border border-dashed border-slate-700/70 px-4 py-6 text-center text-xs text-slate-500">
                                        Belum ada aktivitas keuangan dalam siklus aktif.
                                    </div>
                                @endforelse
                            </div>
                        </div>

                        <div x-show="!financeTabSwitching && financeTab === 'bills'" x-cloak class="mt-4 space-y-4">
                            <div class="rounded-2xl border border-amber-500/30 bg-amber-950/15 p-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-amber-300">
                                            <i class="fa-solid fa-file-invoice-dollar"></i>
                                            <span>Tagihan Terkunci (Anti-Kepake Jajan)</span>
                                        </p>
                                        <p class="mt-1 text-xs leading-relaxed text-slate-300">
                                            Tagihan belum dibayar otomatis dipotong dari <strong class="text-slate-100">Dana Bebas</strong> &amp; <strong class="text-slate-100">m-Banking Survival</strong> agar jatah harian tidak palsu.
                                        </p>
                                    </div>
                                    <div class="rounded-xl border border-amber-500/30 bg-slate-950/70 px-3.5 py-2 text-right">
                                        <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Total Dikunci</p>
                                        <p class="text-base font-extrabold text-amber-300">Rp {{ number_format($lockedBillsTotal, 0, ',', '.') }}</p>
                                    </div>
                                </div>
                            </div>

                            <form method="POST" action="{{ route('locked-bills.store') }}" class="rounded-2xl border border-slate-800 bg-slate-950/60 p-4">
                                @csrf
                                <p class="mb-3 text-xs font-semibold text-slate-200">
                                    <i class="fa-solid fa-lock mr-1.5 text-amber-300"></i>Kunci Tagihan Baru
                                </p>
                                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-12">
                                    <input
                                        type="text"
                                        name="title"
                                        required
                                        maxlength="120"
                                        placeholder="Nama tagihan (Kosan / WiFi)"
                                        class="sm:col-span-5 rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                                    >
                                    <input
                                        type="number"
                                        name="amount"
                                        required
                                        min="1000"
                                        step="1000"
                                        placeholder="Nominal (Rp)"
                                        class="sm:col-span-3 rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                                    >
                                    <input
                                        type="number"
                                        name="due_day"
                                        min="1"
                                        max="31"
                                        title="Tanggal jatuh tempo (1-31, opsional)"
                                        placeholder="Tgl (ops.)"
                                        class="sm:col-span-2 rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                                    >
                                    <button type="submit" class="sm:col-span-2 inline-flex items-center justify-center gap-1.5 rounded-xl bg-indigo-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-indigo-500 cursor-pointer">
                                        <i class="fa-solid fa-plus"></i>
                                        <span>Kunci</span>
                                    </button>
                                </div>
                            </form>

                            <div class="space-y-2.5">
                                @forelse ($lockedBills as $bill)
                                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-3.5 transition {{ $bill->is_paid ? 'border-emerald-500/20 bg-emerald-950/15' : 'border-amber-500/25 bg-slate-900/75' }}">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $bill->is_paid ? 'bg-emerald-500/15 text-emerald-300' : 'bg-amber-500/15 text-amber-300' }}">
                                                    <i class="fa-solid {{ $bill->is_paid ? 'fa-check' : 'fa-lock' }}"></i>
                                                    <span>{{ $bill->is_paid ? 'Lunas' : 'Terkunci' }}</span>
                                                </span>
                                                @if ($bill->due_day)
                                                    <span class="text-[11px] text-slate-400">
                                                        <i class="fa-regular fa-calendar mr-1"></i>Tgl {{ $bill->due_day }}
                                                    </span>
                                                @endif
                                                @if ($bill->is_paid && $bill->paid_at)
                                                    <span class="text-[11px] text-slate-500">Dibayar {{ $bill->paid_at->diffForHumans() }}</span>
                                                @endif
                                            </div>
                                            <p class="mt-1 truncate text-sm font-semibold {{ $bill->is_paid ? 'text-slate-400 line-through' : 'text-slate-100' }}">
                                                {{ $bill->title }}
                                            </p>
                                            <p class="text-xs font-bold {{ $bill->is_paid ? 'text-emerald-400/80' : 'text-amber-300' }}">
                                                Rp {{ number_format($bill->amount, 0, ',', '.') }}
                                            </p>
                                        </div>

                                        <div class="flex items-center gap-2">
                                            @if (!$bill->is_paid)
                                                <form method="POST" action="{{ route('locked-bills.pay', $bill) }}">
                                                    @csrf
                                                    <button type="submit" title="Catat sebagai Pengeluaran & buka kuncinya sekaligus" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600/90 px-3 py-2 text-xs font-semibold text-white transition hover:bg-emerald-500 cursor-pointer">
                                                        <i class="fa-solid fa-check"></i>
                                                        <span>Bayar &amp; Catat Keluar</span>
                                                    </button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('locked-bills.reopen', $bill) }}">
                                                    @csrf
                                                    <button type="submit" title="Kunci kembali untuk siklus berikutnya" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-800/80 px-3 py-2 text-xs font-semibold text-slate-200 transition hover:bg-slate-700 cursor-pointer">
                                                        <i class="fa-solid fa-rotate-right"></i>
                                                        <span>Buka Lagi</span>
                                                    </button>
                                                </form>
                                            @endif

                                            <form method="POST" action="{{ route('locked-bills.destroy', $bill) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" aria-label="Hapus tagihan {{ $bill->title }}" class="inline-flex h-8 w-8 items-center justify-center rounded-xl border border-rose-500/25 bg-rose-500/10 text-xs text-rose-300 transition hover:bg-rose-500/20 cursor-pointer">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                @empty
                                    <div class="rounded-2xl border border-dashed border-slate-700/70 px-4 py-6 text-center text-xs text-slate-400">
                                        Belum ada tagihan terkunci. Masukkan tagihan rutin seperti Kosan, WiFi, atau Listrik agar dananya aman terpisah.
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ================================================================ --}}
            {{-- VIEW 3: DASHBOARD WHATSAPP (REPLY QUEUE + WAHA 2-ARAH + CHATBOT) --}}
            {{-- ================================================================ --}}
            <section
                x-ref="section_whatsapp"
                x-show="activeSection === 'whatsapp'"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-3"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-data="replyQueueManager(@js($initialReplies), @js(url('/api/whatsapp/webhook')), @js($initialBotSettings), @js($initialChatbotRules))"
                @hustle:section-changed.window="if ($event.detail === 'whatsapp') { checkWahaStatus(); refreshQueue(false); }"
                class="grid grid-cols-1 gap-5 xl:grid-cols-12 items-stretch"
            >
                {{-- LEFT (7 COLS): REPLY QUEUE WORKSPACE --}}
                <div
                    data-motion-reveal
                    data-delay="20"
                    class="clay-card framer-card xl:col-span-7 flex h-full flex-col rounded-3xl p-5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wider text-amber-400">Anti-Lupa Chat</span>
                            <div class="flex items-center gap-2">
                                <h2 class="text-base font-bold text-white">Reply Queue</h2>
                                <span x-show="botSettings.bot_enabled" x-cloak class="clay-pill inline-flex items-center gap-1 rounded-full border-amber-400/35 px-2.5 py-0.5 text-[10px] font-bold text-amber-300">
                                    <i class="fa-solid fa-robot"></i>
                                    <span x-text="botSettings.afk_mode ? 'Bot + AFK ON' : 'Bot ON'"></span>
                                </span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="refreshQueue(true)" :disabled="syncingQueue" class="clay-pill inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold text-slate-200 hover:text-white disabled:opacity-60 cursor-pointer"><i class="fa-solid fa-rotate-right text-[11px]" :class="syncingQueue ? 'fa-spin' : ''"></i><span x-text="syncingQueue ? 'Sync...' : 'Sync'"></span></button>
                            <span class="clay-pill inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold text-white">
                                <span x-show="items.length > 0" class="h-1.5 w-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                                <span x-text="items.length"></span> antre
                            </span>
                        </div>
                    </div>

                    {{-- Quick-Dump Input --}}
                    <form @submit.prevent="addItem()" action="{{ route('reply-queues.store') }}" method="POST" class="mt-3.5 space-y-2.5">
                        @csrf
                        <div class="flex flex-col gap-2.5 sm:flex-row">
                            <input x-model="contactName" name="contact_name" type="text" required placeholder="Nama orang / grup + Enter..." class="clay-inset flex-1 rounded-2xl px-4 py-2.5 text-sm text-white placeholder:text-slate-500 focus:border-emerald-400/50 focus:outline-none">
                            <input x-show="platform === 'WhatsApp'" x-model="phoneNumber" name="phone_number" type="text" inputmode="tel" placeholder="No. WA (0812...)" class="clay-inset sm:w-44 rounded-2xl px-3.5 py-2.5 text-xs text-white placeholder:text-slate-500 focus:border-emerald-400/50 focus:outline-none">
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <select x-model="platform" name="platform" class="clay-pill rounded-full px-3.5 py-1.5 text-xs font-semibold text-slate-200 focus:outline-none cursor-pointer">
                                    <option value="WhatsApp" class="bg-[#161D26]">WhatsApp</option>
                                    <option value="Discord" class="bg-[#161D26]">Discord</option>
                                    <option value="Telegram" class="bg-[#161D26]">Telegram</option>
                                    <option value="Email" class="bg-[#161D26]">Email</option>
                                </select>
                                <button type="button" @click="priority = priority === 'client' ? 'normal' : 'client'" :class="priority === 'client' ? 'border-rose-500/45 text-rose-300' : 'text-slate-200'" class="clay-pill inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold cursor-pointer">
                                    <i x-show="priority === 'client'" class="fa-solid fa-fire text-[11px]"></i>
                                    <span x-text="priority === 'client' ? 'Klien' : 'Normal'"></span>
                                </button>
                            </div>
                            <button type="submit" :disabled="submitting" class="clay-pill-white rounded-full px-4 py-1.5 text-xs font-bold cursor-pointer">+ Catat Chat</button>
                        </div>
                    </form>

                    {{-- Filter Pills with Recessed Clay Tray --}}
                    <div
                        x-pill="queueFilter"
                        class="clay-inset relative mt-3.5 inline-flex w-fit flex-wrap gap-1 rounded-full p-1"
                    >
                        <div
                            data-layout-pill
                            aria-hidden="true"
                            :class="queueFilter === 'client' ? 'bg-rose-500' : (queueFilter === 'direct' ? 'bg-emerald-500' : 'bg-white')"
                            class="pointer-events-none absolute left-0 top-0 z-0 rounded-full shadow-md transition-colors duration-200 opacity-0"
                        ></div>
                        <button type="button" data-pill-value="all" @click="queueFilter = 'all'" :class="queueFilter === 'all' ? 'text-slate-950' : 'text-slate-300 hover:text-white'" class="relative z-10 rounded-full px-3 py-1 text-xs font-semibold transition-colors cursor-pointer">Semua (<span x-text="items.length"></span>)</button>
                        <button type="button" data-pill-value="client" @click="queueFilter = 'client'" :class="queueFilter === 'client' ? 'text-white' : 'text-slate-300 hover:text-white'" class="relative z-10 rounded-full px-3 py-1 text-xs font-semibold transition-colors cursor-pointer">Klien (<span x-text="items.filter(i => i.priority === 'client').length"></span>)</button>
                        <button type="button" data-pill-value="direct" @click="queueFilter = 'direct'" :class="queueFilter === 'direct' ? 'text-slate-950' : 'text-slate-300 hover:text-white'" class="relative z-10 rounded-full px-3 py-1 text-xs font-semibold transition-colors cursor-pointer">Bisa Balas Langsung</button>
                    </div>

                    {{-- Scrollable Queue List --}}
                    <div class="mt-3.5 flex-1 min-h-[280px] max-h-[440px] overflow-y-auto custom-scroll space-y-2 pr-1">
                        {{-- Skeleton Loading Saat Sync Antrean --}}
                        <div x-cloak x-show="syncingQueue" aria-label="Menyinkronkan antrean chat" class="space-y-2">
                            @for ($s = 0; $s < 3; $s++)
                                <div class="skeleton-card rounded-xl border border-slate-700/50 bg-[#101722]/85 px-3.5 py-3 flex items-center justify-between gap-3" style="--skel-delay: {{ $s * 85 }}ms;">
                                    <div class="flex-1 min-w-0 space-y-2">
                                        <div class="flex items-center gap-2">
                                            <div class="skeleton h-4 w-12 rounded-full"></div>
                                            <div class="skeleton skeleton-delay-1 h-4 w-36 rounded-md"></div>
                                        </div>
                                        <div class="skeleton skeleton-delay-2 h-3 w-52 max-w-full rounded-md"></div>
                                        <div class="skeleton skeleton-delay-3 h-2.5 w-28 rounded-full"></div>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <div class="skeleton skeleton-delay-2 h-7 w-14 rounded-full"></div>
                                        <div class="skeleton skeleton-delay-3 h-8 w-8 rounded-full"></div>
                                    </div>
                                </div>
                            @endfor
                        </div>

                        <div x-show="!syncingQueue" class="space-y-2">
                        <template x-if="filteredQueue.length === 0">
                            <div class="flex h-full min-h-[240px] items-center justify-center rounded-2xl border border-dashed border-slate-700/70 px-4 py-8 text-center text-xs text-slate-500">
                                Inbox aman! Tidak ada antrean chat pada filter ini.
                            </div>
                        </template>

                        <template x-for="item in filteredQueue" :key="item.id">
                            <div :class="item.priority === 'client' ? 'border-rose-500/35 bg-gradient-to-br from-[#2a1f28] to-[#19151c]' : ''" class="clay-subcard rounded-2xl px-4 py-3 transition">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span x-show="item.priority === 'client'" class="clay-pill rounded-full border-rose-500/40 px-2.5 py-0.5 text-[10px] font-bold uppercase text-rose-300">KLIEN</span>
                                            <span class="truncate text-sm font-semibold text-white" x-text="item.contact_name"></span>
                                        </div>
                                        <p x-show="item.last_message" class="mt-0.5 truncate text-xs italic text-slate-300/90" x-text="`“${item.last_message}”`"></p>
                                        <p class="mt-0.5 text-[11px] text-slate-400">
                                            <span x-text="item.platform"></span>
                                            <template x-if="item.phone_number"><span x-text="` • +${item.phone_number}`"></span></template>
                                            <span x-text="` • ${item.created_human}`"></span>
                                        </p>
                                    </div>

                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button" x-show="item.can_direct_reply" @click="toggleInlineReply(item.id)" :class="replyingId === item.id ? 'clay-pill-white font-bold' : 'clay-pill border-amber-400/35 text-amber-300'" class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-[11px] font-semibold cursor-pointer"><i class="fa-regular fa-comment-dots text-[11px]"></i><span>Balas</span></button>
                                        <a x-show="item.whatsapp_url" :href="item.whatsapp_url" target="_blank" rel="noopener noreferrer" class="clay-pill inline-flex items-center gap-1 rounded-full border-emerald-500/30 px-2.5 py-1 text-[11px] font-semibold text-[#34D399]"><span>WA</span><i class="fa-solid fa-arrow-up-right-from-square text-[9px]"></i></a>
                                        <a x-show="!item.whatsapp_url && item.platform === 'WhatsApp'" href="https://web.whatsapp.com" target="_blank" rel="noopener noreferrer" class="clay-pill inline-flex items-center gap-1 rounded-full px-3 py-1 text-[11px] font-medium text-slate-200 hover:text-white"><span>WA Web</span><i class="fa-solid fa-arrow-up-right-from-square text-[9px]"></i></a>
                                        <button type="button" @click="markReplied(item.id)" title="Tandai sudah dibalas" class="clay-pill-mint inline-flex h-8 w-8 items-center justify-center rounded-full cursor-pointer"><i class="fa-solid fa-check text-xs"></i></button>
                                    </div>
                                </div>

                                <div x-cloak x-show="replyingId === item.id" x-transition class="mt-2.5 border-t border-slate-800 pt-2.5 space-y-2">
                                    <div class="flex flex-wrap gap-1.5">
                                        <button type="button" @click="replyDraft = 'Siap, sebentar ya saya cek dulu!'" class="rounded-full bg-slate-800 px-2.5 py-0.5 text-[10px] text-slate-300 hover:bg-slate-700 cursor-pointer">Siap, sebentar ya</button>
                                        <button type="button" @click="replyDraft = 'Oke, sudah saya terima. Lanjut saya kerjakan!'" class="rounded-full bg-slate-800 px-2.5 py-0.5 text-[10px] text-slate-300 hover:bg-slate-700 cursor-pointer">Oke, lanjut dikerjakan</button>
                                        <button type="button" @click="replyDraft = 'Halo, bisa kirim detail kebutuhannya biar saya estimasi?'" class="rounded-full bg-slate-800 px-2.5 py-0.5 text-[10px] text-slate-300 hover:bg-slate-700 cursor-pointer">Minta detail proyek</button>
                                    </div>
                                    <form @submit.prevent="sendWhatsAppReply(item)" class="flex gap-2">
                                        <input x-model="replyDraft" type="text" required placeholder="Ketik balasan WA langsung dari web..." class="flex-1 rounded-full border border-slate-700 bg-slate-900 px-3.5 py-1.5 text-xs text-white placeholder:text-slate-500 focus:border-amber-400 focus:outline-none">
                                        <button type="submit" :disabled="sendingReply" class="btn-framer btn-sheen rounded-full bg-white px-4 py-1.5 text-xs font-bold text-slate-950 hover:bg-slate-100 disabled:opacity-50 cursor-pointer" x-text="sendingReply ? 'Mengirim...' : 'Kirim WA'"></button>
                                    </form>
                                </div>
                            </div>
                        </template>
                        </div>
                    </div>
                </div>

                {{-- RIGHT (5 COLS): WAHA BRIDGE, QR & CHATBOT CONSOLE --}}
                <div
                    data-motion-reveal
                    data-delay="90"
                    class="clay-card framer-card xl:col-span-5 flex h-full flex-col rounded-3xl p-5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/[0.06] pb-3.5">
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wider text-amber-400">WhatsApp 2-Arah &amp; Bot</span>
                            <h2 class="text-base font-bold text-white">Koneksi WAHA &amp; Chatbot</h2>
                        </div>
                        <span
                            :class="{
                                'border-emerald-500/35 text-[#34D399]': wahaStatus.status === 'WORKING',
                                'border-amber-400/35 text-amber-300': wahaStatus.status === 'SCAN_QR_CODE' || wahaStatus.status === 'STARTING',
                                'border-rose-500/35 text-rose-300': wahaStatus.status === 'OFFLINE' || wahaStatus.status === 'ERROR',
                                'text-slate-300': wahaStatus.status === 'STOPPED',
                            }"
                            class="clay-pill rounded-full px-3 py-1 text-[11px] font-bold"
                            x-text="wahaStatus.status"
                        ></span>
                    </div>

                    <div
                        x-pill="waTab"
                        class="clay-inset relative mt-3.5 grid grid-cols-3 gap-1 rounded-full p-1 text-xs font-semibold"
                    >
                        <div data-layout-pill aria-hidden="true" class="pointer-events-none absolute left-0 top-0 z-0 rounded-full bg-white shadow-md opacity-0"></div>
                        <button type="button" data-pill-value="waha" @click="waTab = 'waha'" :class="waTab === 'waha' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 rounded-full py-1.5 transition-colors cursor-pointer">Koneksi QR</button>
                        <button type="button" data-pill-value="chatbot" @click="waTab = 'chatbot'" :class="waTab === 'chatbot' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 rounded-full py-1.5 transition-colors cursor-pointer">Chatbot (<span x-text="botRules.length"></span>)</button>
                        <button type="button" data-pill-value="macrodroid" @click="waTab = 'macrodroid'" :class="waTab === 'macrodroid' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 rounded-full py-1.5 transition-colors cursor-pointer">MacroDroid</button>
                    </div>

                    <div class="mt-4 flex-1 max-h-[520px] overflow-y-auto custom-scroll pr-1">
                        {{-- TAB: WAHA --}}
                        <div x-show="waTab === 'waha'" class="space-y-3 text-xs">
                            <div class="clay-inset rounded-2xl p-4 space-y-3">
                                <p class="text-[11px] text-slate-400" x-text="wahaStatus.error || (wahaStatus.me?.id ? `Terhubung sebagai +${String(wahaStatus.me.id).split('@')[0]}` : 'WAHA Bridge siap di port 3000.')"></p>
                                <div class="flex flex-wrap gap-2.5">
                                    <button type="button" @click="checkWahaStatus()" class="clay-pill inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold text-white cursor-pointer"><i class="fa-solid fa-rotate-right text-[11px]"></i><span>Cek Status</span></button>
                                    <button type="button" @click="startWahaSession()" :disabled="startingWaha" class="clay-pill-white rounded-full px-4 py-1.5 text-xs font-bold disabled:opacity-50 cursor-pointer" x-text="startingWaha ? 'Menyalakan...' : 'Mulai & Tampilkan QR'"></button>
                                </div>

                                <div x-cloak x-show="wahaStatus.status === 'STARTING' || startingWaha" aria-label="Menyiapkan QR WhatsApp" class="skeleton-card rounded-2xl border border-amber-400/30 bg-[#101722]/90 p-4 flex flex-col items-center gap-3 text-center">
                                    <div class="relative flex h-44 w-44 flex-col justify-between rounded-2xl border border-slate-700/70 bg-slate-900/90 p-3">
                                        <div class="flex justify-between">
                                            <div class="skeleton h-8 w-8 rounded-lg"></div>
                                            <div class="skeleton skeleton-delay-1 h-8 w-8 rounded-lg"></div>
                                        </div>
                                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl border border-amber-400/30 bg-amber-400/10 text-2xl text-amber-300 animate-pulse">
                                            <i class="fa-brands fa-whatsapp"></i>
                                        </div>
                                        <div class="flex items-end justify-between gap-2">
                                            <div class="skeleton skeleton-delay-2 h-8 w-8 rounded-lg"></div>
                                            <div class="skeleton skeleton-delay-3 h-4 flex-1 rounded-md"></div>
                                        </div>
                                    </div>
                                    <div class="space-y-1.5 w-full max-w-xs">
                                        <div class="skeleton skeleton-delay-2 mx-auto h-3 w-40 rounded-full"></div>
                                        <p class="text-[11px] text-amber-200/90">Menyiapkan sesi WhatsApp Web... QR akan muncul otomatis dalam beberapa detik.</p>
                                    </div>
                                </div>

                                <div x-cloak x-show="qrUrl && wahaStatus.status === 'SCAN_QR_CODE'" class="space-y-3">
                                    <div class="flex flex-col items-center gap-2 rounded-2xl bg-white p-5 text-center">
                                        <img :src="qrUrl" alt="QR WhatsApp WAHA" class="h-52 w-52 object-contain" style="image-rendering: pixelated;">
                                        <span class="text-xs font-semibold text-slate-900">WhatsApp HP → Perangkat Tertaut → Scan QR ini.</span>
                                    </div>

                                    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-3 space-y-2">
                                        <span class="block font-semibold text-slate-200">Alternatif Tanpa Kamera (Kode 8-Digit):</span>
                                        <form @submit.prevent="requestPairingCode()" class="flex gap-2">
                                            <input x-model="pairingPhone" type="text" inputmode="tel" required placeholder="No. WA (0812...)" class="flex-1 rounded-full border border-slate-700 bg-[#101722] px-3 py-1.5 text-xs text-white">
                                            <button type="submit" :disabled="requestingCode" class="btn-framer rounded-full bg-amber-400 px-3 py-1.5 text-xs font-bold text-slate-950 cursor-pointer" x-text="requestingCode ? '...' : 'Minta Kode'"></button>
                                        </form>
                                        <div x-cloak x-show="pairingCode" class="rounded-xl border border-emerald-500/40 bg-emerald-950/30 p-2.5 text-center">
                                            <span class="block text-[10px] text-emerald-300">Masukkan kode di HP:</span>
                                            <span class="font-mono text-lg font-extrabold tracking-widest text-white" x-text="pairingCode"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- TAB: CHATBOT --}}
                        <div x-cloak x-show="waTab === 'chatbot'" class="space-y-3 text-xs">
                            <div class="grid grid-cols-2 gap-2">
                                <label class="flex items-center justify-between rounded-xl border border-slate-800 bg-[#101722]/85 px-3 py-2 cursor-pointer">
                                    <span class="font-semibold text-slate-200">Chatbot ON</span>
                                    <input type="checkbox" x-model="botSettings.bot_enabled" @change="saveBotSettings()" class="h-4 w-4 accent-amber-400">
                                </label>
                                <label class="flex items-center justify-between rounded-xl border border-slate-800 bg-[#101722]/85 px-3 py-2 cursor-pointer">
                                    <span class="font-semibold text-slate-200">Mode AFK</span>
                                    <input type="checkbox" x-model="botSettings.afk_mode" @change="saveBotSettings()" class="h-4 w-4 accent-amber-400">
                                </label>
                                <label class="flex items-center justify-between rounded-xl border border-slate-800 bg-[#101722]/85 px-3 py-2 cursor-pointer">
                                    <span class="font-semibold text-slate-200">Abaikan Grup</span>
                                    <input type="checkbox" x-model="botSettings.ignore_groups" @change="saveBotSettings()" class="h-4 w-4 accent-emerald-400">
                                </label>
                                <div class="flex items-center justify-between rounded-xl border border-slate-800 bg-[#101722]/85 px-3 py-2">
                                    <span class="font-semibold text-slate-200">Cooldown (m)</span>
                                    <input type="number" min="0" max="1440" x-model.number="botSettings.cooldown_minutes" @change="saveBotSettings()" class="w-14 rounded-lg border border-slate-700 bg-slate-900 px-1.5 py-0.5 text-center text-white">
                                </div>
                            </div>

                            <div class="space-y-2">
                                <template x-for="rule in botRules" :key="rule.id">
                                    <div class="rounded-xl border border-slate-800 bg-[#101722]/85 p-3 space-y-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-bold text-white" x-text="rule.name"></span>
                                                <span class="rounded-full bg-amber-400/15 px-2 py-0.5 text-[10px] font-semibold text-amber-300" x-text="rule.trigger_label"></span>
                                                <span class="text-[10px] text-slate-500" x-text="`${rule.hit_count}x`"></span>
                                            </div>
                                            <div class="flex items-center gap-1.5">
                                                <button type="button" @click="toggleRule(rule)" :class="rule.is_active ? 'bg-emerald-500/20 text-emerald-300' : 'bg-slate-800 text-slate-400'" class="rounded-full px-2 py-0.5 text-[10px] font-bold cursor-pointer" x-text="rule.is_active ? 'ON' : 'OFF'"></button>
                                                <button type="button" @click="deleteRule(rule.id)" class="text-slate-500 hover:text-rose-400 cursor-pointer" aria-label="Hapus rule"><i class="fa-solid fa-xmark"></i></button>
                                            </div>
                                        </div>
                                        <p x-show="rule.keywords" class="text-[11px] font-mono text-amber-300/90" x-text="rule.keywords"></p>
                                        <p class="text-[11px] text-slate-300 whitespace-pre-line" x-text="rule.reply_text"></p>
                                    </div>
                                </template>
                            </div>

                            <form @submit.prevent="addRule()" class="rounded-xl border border-dashed border-slate-700 bg-[#101722]/60 p-3 space-y-2">
                                <span class="font-semibold text-white block">+ Tambah Rule Baru</span>
                                <div class="grid grid-cols-2 gap-2">
                                    <input x-model="newRule.name" type="text" required placeholder="Nama rule" class="rounded-xl border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs text-white">
                                    <select x-model="newRule.trigger_type" class="rounded-xl border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs text-white">
                                        <option value="keyword">Kata Kunci</option>
                                        <option value="afk">Mode AFK</option>
                                        <option value="all">Semua Chat</option>
                                    </select>
                                </div>
                                <input x-show="newRule.trigger_type === 'keyword'" x-model="newRule.keywords" type="text" placeholder="Keyword dipisah koma..." class="w-full rounded-xl border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs text-white">
                                <textarea x-model="newRule.reply_text" rows="2" required placeholder="Balasan otomatis (pakai {name})..." class="w-full rounded-xl border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs text-white"></textarea>
                                <button type="submit" class="btn-framer rounded-full bg-white px-4 py-1.5 text-xs font-bold text-slate-950 cursor-pointer">Simpan Rule</button>
                            </form>
                        </div>

                        {{-- TAB: MACRODROID + ANIMATED PIPELINE TIMELINE --}}
                        <div x-cloak x-show="waTab === 'macrodroid'" class="space-y-3 text-xs">
                            {{-- Animated Signal Flow Timeline --}}
                            <div class="rounded-xl border border-slate-800 bg-[#101722]/85 p-3.5 space-y-3">
                                <span class="block text-[11px] font-bold uppercase tracking-wider text-amber-400">Timeline Alur Notifikasi → Web</span>
                                <div class="grid grid-cols-3 items-center gap-2 text-center text-[10px]">
                                    <div class="rounded-lg border border-slate-800 bg-slate-900/90 p-2">
                                        <span class="block text-sm text-amber-300"><i class="fa-solid fa-mobile-screen-button"></i></span>
                                        <span class="mt-1 block font-bold text-white">Notif HP</span>
                                        <span class="text-slate-400">Trigger WA</span>
                                    </div>
                                    <div class="relative flex flex-col items-center justify-center">
                                        <div class="relative h-1 w-full overflow-hidden rounded-full bg-slate-800">
                                            <div class="animate-packet h-full w-1/2 rounded-full bg-gradient-to-r from-amber-400 to-emerald-400"></div>
                                        </div>
                                        <span class="mt-1 font-mono text-[9px] text-amber-300">POST JSON</span>
                                    </div>
                                    <div class="rounded-lg border border-emerald-500/35 bg-emerald-950/20 p-2">
                                        <span class="block text-sm text-emerald-400"><i class="fa-solid fa-bolt"></i></span>
                                        <span class="mt-1 block font-bold text-emerald-300">Queue + Bot</span>
                                        <span class="text-slate-400" x-text="`${items.length} antre`"></span>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-xl border border-slate-800 bg-[#101722]/85 p-3.5 space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-white">Webhook Endpoint (POST)</span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $whatsappWebhookConfigured ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' }}">
                                        {{ $whatsappWebhookConfigured ? 'Token Aktif' : 'Belum Diset' }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <code class="flex-1 overflow-x-auto rounded-lg bg-slate-900 px-2.5 py-1.5 text-[11px] text-amber-300" x-text="webhookUrl"></code>
                                    <button type="button" @click="copyWebhookUrl()" class="btn-framer rounded-full bg-white px-3 py-1.5 text-[11px] font-bold text-slate-950 cursor-pointer">Copy</button>
                                </div>
                                <pre class="overflow-x-auto rounded-lg bg-slate-900 p-2.5 text-[11px] text-emerald-300">Header: X-Webhook-Token (dari .env)
Query Params:
  contact_name = [not_title]
  message      = [notification]
  priority     = normal</pre>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ================================================================ --}}
            {{-- VIEW 4: DASHBOARD FREELANCE (RADAR + PITCH STUDIO & PIPELINE)   --}}
            {{-- ================================================================ --}}
            <section
                id="freelance-radar"
                x-ref="section_freelance"
                x-show="activeSection === 'freelance'"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-3"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-data="freelanceRadar(@js($initialJobs), {{ $dealJobsCount }}, @js($lastSyncedAt), @js($initialRadarSettings))"
                @hustle:section-changed.window="if ($event.detail === 'freelance') { triggerAutoCheckIfDue(); }"
                class="space-y-5"
            >
                {{-- ROW 1: 4 TACTILE 3D MATTE CLAY METRIC CARDS --}}
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4 items-stretch">
                    <button
                        type="button"
                        @click="filterStatus = 'all'; filterMatchOnly = false"
                        class="clay-kpi-mint framer-card flex h-full min-h-[104px] items-center justify-between gap-3 rounded-3xl px-5 py-4 text-left cursor-pointer"
                    >
                        <div class="min-w-0">
                            <span class="block text-xs font-semibold text-emerald-200/85 whitespace-nowrap">Total Radar</span>
                            <span class="mt-1 block text-3xl font-extrabold tracking-tight text-white tabular-nums" x-text="jobs.length"></span>
                            <span class="mt-0.5 block text-[11px] text-emerald-300/75 truncate">Web Multi-Source Active</span>
                        </div>
                        <div class="clay-icon-badge flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-emerald-400/20 bg-[#172b2c] text-lg text-[#34D399]">
                            <i class="fa-solid fa-bullseye"></i>
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="filterMatchOnly = !filterMatchOnly; filterStatus = 'all'"
                        class="clay-kpi-bronze framer-card flex h-full min-h-[104px] items-center justify-between gap-3 rounded-3xl px-5 py-4 text-left cursor-pointer"
                    >
                        <div class="min-w-0">
                            <span class="block text-xs font-semibold text-amber-200/85 whitespace-nowrap">Match Skill</span>
                            <span class="mt-1 block text-3xl font-extrabold tracking-tight text-white tabular-nums" x-text="superMatchCount"></span>
                            <span class="mt-0.5 block text-[11px] text-amber-300/75 truncate">Sesuai skill target</span>
                        </div>
                        <div class="clay-icon-badge flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-amber-400/25 bg-[#2d231b] text-lg text-amber-400">
                            <i class="fa-solid fa-star"></i>
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="filterStatus = 'applied'; filterMatchOnly = false"
                        class="clay-kpi-cyan framer-card flex h-full min-h-[104px] items-center justify-between gap-3 rounded-3xl px-5 py-4 text-left cursor-pointer"
                    >
                        <div class="min-w-0">
                            <span class="block text-xs font-semibold text-sky-200/85 whitespace-nowrap">Sudah Apply</span>
                            <span class="mt-1 block text-3xl font-extrabold tracking-tight text-white tabular-nums" x-text="countByStatus('applied')"></span>
                            <span class="mt-0.5 block text-[11px] text-sky-300/75 truncate">Proses lamaran</span>
                        </div>
                        <div class="clay-icon-badge flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-sky-400/20 bg-[#162834] text-lg text-[#34D399]">
                            <i class="fa-solid fa-check"></i>
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="filterStatus = 'interview'; filterMatchOnly = false"
                        class="clay-kpi-gold framer-card flex h-full min-h-[104px] items-center justify-between gap-3 rounded-3xl px-5 py-4 text-left cursor-pointer"
                    >
                        <div class="min-w-0">
                            <span class="block text-xs font-semibold text-yellow-200/85 whitespace-nowrap">Interview</span>
                            <span class="mt-1 block text-3xl font-extrabold tracking-tight text-white tabular-nums" x-text="countByStatus('interview')"></span>
                            <span class="mt-0.5 block text-[11px] text-yellow-300/75 truncate">Menunggu respon</span>
                        </div>
                        <div class="clay-icon-badge flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-amber-400/20 bg-[#29241b] text-lg text-amber-300">
                            <i class="fa-solid fa-user-group"></i>
                        </div>
                    </button>
                </div>

                {{-- ROW 2: RADAR FEED (7 COLS) + FUNNEL & 3D DONUT CHART (5 COLS) --}}
                <div class="grid grid-cols-1 gap-5 xl:grid-cols-12 items-stretch">
                {{-- LEFT (7 COLS): FREELANCE RADAR FEED --}}
                <div
                    data-motion-reveal
                    data-delay="20"
                    class="clay-card framer-card xl:col-span-7 flex h-full flex-col rounded-3xl p-5"
                >
                    <div class="space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-400 whitespace-nowrap">Multi-Source Web Monitor</span>
                                <span class="clay-pill inline-flex items-center gap-1 rounded-full border-emerald-500/30 px-2.5 py-0.5 text-[10px] font-semibold text-[#34D399] whitespace-nowrap shrink-0">
                                    <span class="h-1.5 w-1.5 rounded-full" :class="realtimeOn ? 'bg-[#34D399] animate-pulse' : 'bg-slate-500'"></span>
                                    <span x-text="realtimeOn ? `Live (${nextSyncIn}d)` : 'Manual'"></span>
                                </span>
                            </div>
                            <span class="text-[11px] text-slate-400 whitespace-nowrap" x-text="`Update: ${lastSyncedLabel}`"></span>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2.5">
                            <h2 class="text-lg font-bold text-white whitespace-nowrap">Freelance Radar</h2>

                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    @click="toggleRealtime()"
                                    :class="realtimeOn ? 'border-emerald-500/40 text-[#34D399]' : 'text-slate-400'"
                                    class="clay-pill inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-semibold whitespace-nowrap cursor-pointer"
                                >
                                    <i class="fa-solid fa-tower-broadcast text-[10px]"></i>
                                    <span x-text="realtimeOn ? 'Auto-Monitor ON' : 'Auto-Monitor OFF'"></span>
                                </button>

                                <button
                                    type="button"
                                    x-show="notifSupported"
                                    @click="enableBrowserNotifications()"
                                    :class="notifGranted ? 'border-sky-400/40 text-sky-300' : 'text-slate-300 hover:text-white'"
                                    class="clay-pill inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-semibold whitespace-nowrap cursor-pointer"
                                >
                                    <i class="fa-solid fa-bell text-[10px]"></i>
                                    <span x-text="notifGranted ? 'Notif Aktif' : 'Notif Live'"></span>
                                </button>

                                <form method="POST" action="{{ route('jobs.fetch') }}" @submit.prevent="manualScan()">
                                    @csrf
                                    <button type="submit" :disabled="fetching" class="clay-pill inline-flex items-center gap-1.5 rounded-full border-white/15 px-3.5 py-1.5 text-[11px] font-bold text-white hover:border-white/30 whitespace-nowrap disabled:opacity-60 cursor-pointer">
                                        <i class="fa-solid fa-arrows-rotate text-[10px]" :class="fetching ? 'fa-spin' : ''"></i>
                                        <span x-text="fetching ? 'Scanning Web...' : 'Scan Web Live'"></span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- Search + Sliding Status Filter Pills --}}
                    <div class="mt-3.5 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div
                                x-pill="filterStatus"
                                class="clay-inset relative inline-flex w-fit flex-wrap gap-1 rounded-full p-1"
                            >
                                <div
                                    data-layout-pill
                                    aria-hidden="true"
                                    :class="{
                                        'bg-white': filterStatus === 'all',
                                        'bg-amber-400': filterStatus === 'new',
                                        'bg-sky-400': filterStatus === 'applied',
                                        'bg-emerald-400': filterStatus === 'interview',
                                    }"
                                    class="pointer-events-none absolute left-0 top-0 z-0 rounded-full shadow-md transition-colors duration-200 opacity-0"
                                ></div>
                                <button type="button" data-pill-value="all" @click="filterStatus = 'all'" :class="filterStatus === 'all' ? 'text-slate-950' : 'text-slate-300 hover:text-white'" class="relative z-10 rounded-full px-3 py-1 text-[11px] font-semibold whitespace-nowrap transition-colors cursor-pointer">Semua (<span x-text="jobs.length"></span>)</button>
                                <button type="button" data-pill-value="new" @click="filterStatus = 'new'" :class="filterStatus === 'new' ? 'text-slate-950' : 'text-slate-300 hover:text-white'" class="relative z-10 rounded-full px-3 py-1 text-[11px] font-semibold whitespace-nowrap transition-colors cursor-pointer">New (<span x-text="countByStatus('new')"></span>)</button>
                                <button type="button" data-pill-value="applied" @click="filterStatus = 'applied'" :class="filterStatus === 'applied' ? 'text-slate-950' : 'text-slate-300 hover:text-white'" class="relative z-10 rounded-full px-3 py-1 text-[11px] font-semibold whitespace-nowrap transition-colors cursor-pointer">Applied (<span x-text="countByStatus('applied')"></span>)</button>
                                <button type="button" data-pill-value="interview" @click="filterStatus = 'interview'" :class="filterStatus === 'interview' ? 'text-slate-950' : 'text-slate-300 hover:text-white'" class="relative z-10 rounded-full px-3 py-1 text-[11px] font-semibold whitespace-nowrap transition-colors cursor-pointer">Interview (<span x-text="countByStatus('interview')"></span>)</button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="filterMatchOnly = !filterMatchOnly"
                                :class="filterMatchOnly ? 'border-amber-400/50 text-amber-200' : 'text-slate-300 hover:text-white'"
                                class="clay-pill inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold whitespace-nowrap shrink-0 cursor-pointer"
                            >
                                <i class="fa-solid fa-star text-[10px] text-amber-400"></i>
                                <span>Match Skill (<span x-text="superMatchCount"></span>)</span>
                            </button>
                            <div class="relative flex-1 min-w-[180px]">
                                <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[11px] text-slate-500"></i>
                                <input x-model="searchQuery" type="text" placeholder="Filter keyword (laravel, api...)" class="clay-inset w-full rounded-full py-1.5 pl-8 pr-3.5 text-xs text-white placeholder:text-slate-500 focus:border-emerald-400/50 focus:outline-none">
                            </div>
                        </div>
                    </div>

                    {{-- Multi-Source Web Clay Pills --}}
                    <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            @click="filterSource = 'all'"
                            :class="filterSource === 'all' ? 'border-emerald-400/50 text-[#34D399]' : 'text-slate-400 hover:text-slate-200'"
                            class="clay-pill rounded-full px-3 py-1 text-[11px] font-semibold cursor-pointer"
                        >
                            Semua Sumber
                        </button>
                        <template x-for="src in availableSources" :key="src">
                            <button
                                type="button"
                                @click="filterSource = src"
                                :class="filterSource === src ? 'border-emerald-400/50 text-[#34D399]' : 'text-slate-400 hover:text-slate-200'"
                                class="clay-pill rounded-full px-3 py-1 text-[11px] font-medium cursor-pointer"
                            >
                                <span x-text="src"></span>
                                <span class="ml-1 font-mono text-[10px] opacity-75" x-text="`(${countBySource(src)})`"></span>
                            </button>
                        </template>
                    </div>

                    {{-- Follow-Up Applied Reminder Banner --}}
                    <div x-cloak x-show="followUpJobs.length > 0" class="mt-3 rounded-xl border border-amber-400/35 bg-amber-500/10 p-3 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-1.5 text-xs font-bold text-amber-300">
                                <i class="fa-solid fa-bell"></i>
                                <span x-text="`Follow-Up Reminder: ${followUpJobs.length} proyek Applied belum di-follow-up (>= ${radarSettings.follow_up_after_days} hari)`"></span>
                            </span>
                            <button type="button" @click="filterStatus = 'applied'" class="text-[11px] font-semibold text-amber-200 hover:underline cursor-pointer">Lihat Applied</button>
                        </div>
                        <div class="space-y-1.5 max-h-28 overflow-y-auto custom-scroll pr-1">
                            <template x-for="fJob in followUpJobs" :key="`fu-${fJob.id}`">
                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-[#101722]/85 px-2.5 py-1.5 text-[11px]">
                                    <div class="min-w-0 flex-1">
                                        <span class="truncate block font-semibold text-white" x-text="fJob.title"></span>
                                        <span class="text-[10px] text-amber-300" x-text="`Applied ${fJob.days_since_applied} hari lalu • ${fJob.source}`"></span>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button" @click="copyFollowUp(fJob)" class="btn-framer rounded-full bg-white px-2.5 py-1 text-[10px] font-bold text-slate-950 cursor-pointer">Copy Follow-Up</button>
                                        <button type="button" @click="snoozeFollowUp(fJob)" class="btn-framer rounded-full border border-slate-700 bg-slate-800 px-2.5 py-1 text-[10px] text-slate-300 hover:text-white cursor-pointer">Tandai Beres</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Scrollable Job List --}}
                    <div class="mt-3.5 flex-1 min-h-[280px] max-h-[450px] overflow-y-auto custom-scroll space-y-3 pr-1">
                        {{-- Indikator Halus Saat Background Polling Berjalan --}}
                        <div x-cloak x-show="fetching && !manualScanning && filteredJobs.length > 0" class="flex items-center gap-2.5 rounded-xl border border-sky-500/25 bg-sky-500/10 px-3 py-2 text-[11px] text-sky-200">
                            <i class="fa-solid fa-arrows-rotate fa-spin text-[10px] text-sky-300"></i>
                            <span>Memeriksa lowongan terbaru dari 7 sumber...</span>
                            <div class="skeleton ml-auto h-2 w-20 rounded-full"></div>
                        </div>

                        {{-- Skeleton Cards Saat Manual Scan / Empty Fetching --}}
                        <div x-cloak x-show="manualScanning || (fetching && filteredJobs.length === 0)" aria-label="Memindai lowongan freelance" class="space-y-3">
                            @for ($j = 0; $j < 3; $j++)
                                <div class="skeleton-card rounded-xl border border-slate-700/50 bg-[#101722]/85 p-3.5 space-y-3" style="--skel-delay: {{ $j * 85 }}ms;">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <div class="skeleton h-5 w-24 rounded-full"></div>
                                            <div class="skeleton skeleton-delay-1 h-5 w-20 rounded-full"></div>
                                        </div>
                                        <div class="skeleton skeleton-delay-2 h-3 w-16 rounded-full"></div>
                                    </div>
                                    <div class="space-y-1.5">
                                        <div class="skeleton skeleton-delay-1 h-4 w-5/6 rounded-md"></div>
                                        <div class="skeleton skeleton-delay-2 h-3.5 w-2/3 rounded-md"></div>
                                    </div>
                                    <div class="flex flex-wrap gap-1.5">
                                        <div class="skeleton skeleton-delay-1 h-5 w-14 rounded-full"></div>
                                        <div class="skeleton skeleton-delay-2 h-5 w-16 rounded-full"></div>
                                        <div class="skeleton skeleton-delay-3 h-5 w-12 rounded-full"></div>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 border-t border-slate-800 pt-3">
                                        <div class="skeleton skeleton-delay-2 h-7 w-36 rounded-full"></div>
                                        <div class="flex items-center gap-2">
                                            <div class="skeleton skeleton-delay-2 h-7 w-16 rounded-full"></div>
                                            <div class="skeleton skeleton-delay-3 h-7 w-24 rounded-full"></div>
                                        </div>
                                    </div>
                                </div>
                            @endfor
                        </div>

                        <div x-show="!(manualScanning || (fetching && filteredJobs.length === 0))" class="space-y-3">
                        <template x-if="filteredJobs.length === 0">
                            <div class="flex h-full min-h-[240px] items-center justify-center rounded-2xl border border-dashed border-slate-700/70 px-4 py-8 text-center text-xs text-slate-500">
                                <span>Belum ada proyek cocok. Klik <strong>Scan Web Live</strong> untuk tarik lowongan terbaru dari Freelancer.com, RemoteOK, Remotive, Jobicy, Himalayas &amp; WeWorkRemotely.</span>
                            </div>
                        </template>

                        <template x-for="job in filteredJobs" :key="job.id">
                            <article
                                :class="newlyDetectedIds.includes(job.external_id) ? 'border-emerald-400/60 bg-emerald-950/15 shadow-[0_0_24px_-10px_rgba(52,211,153,0.45)]' : (job.is_super_match ? 'border-amber-400/35 bg-[#111c2b]' : 'border-slate-700/60 bg-[#101722]/85')"
                                class="rounded-xl border p-3.5 hover:border-slate-500 transition"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span :class="sourceBadgeClass(job.source)" class="rounded-full border px-2.5 py-0.5 text-[11px] font-semibold" x-text="job.source"></span>
                                        <span x-show="newlyDetectedIds.includes(job.external_id)" class="rounded-full bg-emerald-400 px-2 py-0.5 text-[10px] font-extrabold text-slate-950 animate-pulse">LIVE BARU</span>
                                        <span x-show="job.is_fresh" class="rounded-full bg-emerald-500/20 border border-emerald-500/40 px-2.5 py-0.5 text-[11px] font-bold text-emerald-300">BARU (&lt; 6 Jam)</span>
                                        <span x-show="job.is_super_match" class="inline-flex items-center gap-1 rounded-full bg-amber-400/15 border border-amber-400/40 px-2 py-0.5 text-[10px] font-bold text-amber-300">
                                            <i class="fa-solid fa-star text-[9px]"></i>
                                            <span x-text="`Match (${job.match_score})`"></span>
                                        </span>
                                        <span x-show="job.wa_alerted" class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 border border-emerald-500/30 px-2 py-0.5 text-[10px] font-semibold text-emerald-300">
                                            <i class="fa-brands fa-whatsapp text-[10px]"></i>
                                            <span>WA Sent</span>
                                        </span>
                                        <span x-show="job.needs_follow_up" class="inline-flex items-center gap-1 rounded-full bg-rose-500/15 border border-rose-500/35 px-2 py-0.5 text-[10px] font-bold text-rose-300">
                                            <i class="fa-solid fa-clock text-[9px]"></i>
                                            <span x-text="`Follow-Up (${job.days_since_applied}h)`"></span>
                                        </span>
                                    </div>
                                    <span class="text-[11px] text-slate-500" x-text="job.posted_human"></span>
                                </div>

                                <h3 class="mt-2 text-sm font-bold leading-snug text-white" x-text="job.title"></h3>

                                <div x-show="job.matched_skills && job.matched_skills.length > 0" class="mt-2 flex flex-wrap items-center gap-1">
                                    <span class="text-[10px] font-semibold text-amber-300 mr-0.5">Skill cocok:</span>
                                    <template x-for="skill in job.matched_skills" :key="`ms-${job.id}-${skill}`">
                                        <span class="rounded-full border border-amber-400/30 bg-amber-400/10 px-2 py-0.5 text-[10px] font-semibold text-amber-200" x-text="skill"></span>
                                    </template>
                                </div>

                                <div x-show="job.tags.length > 0" class="mt-1.5 flex flex-wrap gap-1">
                                    <template x-for="tag in job.tags" :key="tag">
                                        <span class="rounded-full bg-slate-800 px-2.5 py-0.5 text-[10px] font-medium text-slate-300" x-text="tag"></span>
                                    </template>
                                </div>

                                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 pt-3">
                                    <button type="button" @click="copyPitchAndApply(job)" class="btn-framer btn-sheen inline-flex items-center gap-1.5 rounded-full bg-white px-3.5 py-1.5 text-xs font-bold text-slate-950 hover:bg-slate-100 cursor-pointer">
                                        <i class="fa-solid fa-paper-plane text-[11px]"></i>
                                        <span>Copy Pitch &amp; Apply</span>
                                    </button>
                                    <div class="flex items-center gap-2">
                                        <a :href="job.url" target="_blank" rel="noopener noreferrer" class="btn-framer inline-flex items-center gap-1 rounded-full border border-slate-700 px-3 py-1 text-xs text-slate-300 hover:bg-slate-800"><span>Buka</span><i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i></a>
                                        <select :value="job.status" @change="changeStatus(job, $event.target.value)" aria-label="Ubah status lowongan" class="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200 cursor-pointer">
                                            <option value="new">New</option>
                                            <option value="applied">Applied</option>
                                            <option value="interview">Interview</option>
                                            <option value="deal">Deal</option>
                                            <option value="ignored">Ignored</option>
                                        </select>
                                    </div>
                                </div>
                            </article>
                        </template>
                        </div>
                    </div>
                </div>

                {{-- RIGHT (5 COLS): PIPELINE TIMELINE + 3D DONUT CHART & FILTER WA --}}
                <div
                    data-motion-reveal
                    data-delay="90"
                    class="clay-card framer-card xl:col-span-5 flex h-full flex-col rounded-3xl p-5 space-y-4"
                >
                    <div class="space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-amber-400 whitespace-nowrap">Pipeline &amp; Alert WA</span>
                            <span
                                :class="radarSettings.whatsapp_alerts_enabled ? 'border-emerald-500/40 text-[#34D399]' : 'text-slate-400'"
                                class="clay-pill inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-bold whitespace-nowrap shrink-0"
                            >
                                <i class="fa-brands fa-whatsapp"></i>
                                <span x-text="radarSettings.whatsapp_alerts_enabled ? 'Alert ON' : 'Alert OFF'"></span>
                            </span>
                        </div>
                        <h2 class="text-lg font-bold text-white whitespace-nowrap truncate">Funnel Proyek &amp; Pitch Studio</h2>
                    </div>

                    <div
                        x-pill="rightPanelTab"
                        class="clay-inset relative grid grid-cols-2 gap-1 rounded-full p-1 text-xs font-semibold"
                    >
                        <div data-layout-pill aria-hidden="true" class="pointer-events-none absolute left-0 top-0 z-0 rounded-full bg-white shadow-md opacity-0"></div>
                        <button type="button" data-pill-value="pipeline" @click="rightPanelTab = 'pipeline'" :class="rightPanelTab === 'pipeline' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 inline-flex items-center justify-center gap-1.5 rounded-full py-1.5 transition-colors cursor-pointer">
                            <i class="fa-solid fa-layer-group text-[11px]"></i>
                            <span>Pipeline &amp; Pitch</span>
                        </button>
                        <button type="button" data-pill-value="settings" @click="rightPanelTab = 'settings'" :class="rightPanelTab === 'settings' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 inline-flex items-center justify-center gap-1.5 rounded-full py-1.5 transition-colors cursor-pointer">
                            <i class="fa-solid fa-sliders text-[11px]"></i>
                            <span>Filter &amp; Alert WA</span>
                        </button>
                    </div>

                    {{-- SUBTAB 1: PIPELINE TIMELINE + 3D DONUT CHART & PITCH STUDIO --}}
                    <div x-show="rightPanelTab === 'pipeline'" class="flex-1 flex flex-col justify-between space-y-4">
                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-12 items-center">
                            {{-- 4-Stage Pipeline Timeline --}}
                            <div class="sm:col-span-7 relative pl-5 space-y-2 text-xs">
                                <div aria-hidden="true" class="pointer-events-none absolute left-2 top-2 bottom-2 w-0.5 rounded-full bg-gradient-to-b from-amber-400 via-sky-400 to-[#34D399]"></div>

                                <button type="button" @click="filterStatus = 'new'" class="clay-inset relative flex w-full items-center justify-between rounded-xl px-3 py-2 text-left hover:border-amber-400/40 transition cursor-pointer">
                                    <span aria-hidden="true" class="absolute -left-[1.08rem] h-2.5 w-2.5 rounded-full bg-amber-400 shadow-[0_0_8px_rgba(251,191,36,0.75)]"></span>
                                    <span class="font-semibold text-slate-200">1. Radar Masuk</span>
                                    <span class="font-mono font-extrabold text-amber-300" x-text="countByStatus('new')"></span>
                                </button>
                                <button type="button" @click="filterStatus = 'applied'" class="clay-inset relative flex w-full items-center justify-between rounded-xl px-3 py-2 text-left hover:border-sky-400/40 transition cursor-pointer">
                                    <span aria-hidden="true" class="absolute -left-[1.08rem] h-2.5 w-2.5 rounded-full bg-sky-400"></span>
                                    <span class="font-semibold text-slate-200">2. Sudah Apply</span>
                                    <span class="font-mono font-extrabold text-sky-300" x-text="countByStatus('applied')"></span>
                                </button>
                                <button type="button" @click="filterStatus = 'interview'" class="clay-inset relative flex w-full items-center justify-between rounded-xl px-3 py-2 text-left hover:border-emerald-400/40 transition cursor-pointer">
                                    <span aria-hidden="true" class="absolute -left-[1.08rem] h-2.5 w-2.5 rounded-full bg-[#34D399]"></span>
                                    <span class="font-semibold text-slate-200">3. Interview</span>
                                    <span class="font-mono font-extrabold text-[#34D399]" x-text="countByStatus('interview')"></span>
                                </button>
                                <div class="clay-inset relative flex w-full items-center justify-between rounded-xl px-3 py-2">
                                    <span aria-hidden="true" class="absolute -left-[1.08rem] h-2.5 w-2.5 rounded-full bg-white"></span>
                                    <span class="font-semibold text-white">4. Deal Selesai</span>
                                    <span class="font-mono font-extrabold text-white" x-text="dealCount"></span>
                                </div>
                            </div>

                            {{-- Tactile 3D Clay Donut Chart --}}
                            <div class="sm:col-span-5 flex flex-col items-center justify-center">
                                <div
                                    :style="funnelDonutStyle"
                                    class="relative flex h-28 w-28 items-center justify-center rounded-full shadow-[8px_10px_20px_rgba(6,10,15,0.65),-4px_-4px_10px_rgba(45,58,75,0.25),inset_2px_2px_4px_rgba(255,255,255,0.22)]"
                                >
                                    <div class="clay-card flex h-16 w-16 flex-col items-center justify-center rounded-full text-center">
                                        <span class="text-base font-extrabold leading-none text-white" x-text="jobs.length"></span>
                                        <span class="mt-0.5 text-[9px] font-semibold uppercase tracking-wider text-slate-400">Proyek</span>
                                    </div>
                                </div>
                                <div class="mt-2.5 flex items-center gap-2 text-[9px] text-slate-400">
                                    <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-[#34D399]"></span>New</span>
                                    <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-sky-400"></span>Apply</span>
                                    <span class="inline-flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-amber-400"></span>Intv</span>
                                </div>
                            </div>
                        </div>

                        <div class="clay-inset flex-1 flex flex-col justify-between rounded-2xl p-3.5 space-y-3">
                            <div class="space-y-2">
                                <span class="block text-xs font-bold text-white">Gaya Template Pitch</span>
                                <div
                                    x-pill="pitchTone"
                                    class="relative grid grid-cols-3 gap-1 rounded-full bg-slate-900 p-1 text-[11px] font-semibold"
                                >
                                    <div data-layout-pill aria-hidden="true" class="pointer-events-none absolute left-0 top-0 z-0 rounded-full bg-white shadow-md opacity-0"></div>
                                    <button type="button" data-pill-value="direct" @click="pitchTone = 'direct'" :class="pitchTone === 'direct' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 rounded-full py-1 transition-colors cursor-pointer">Direct</button>
                                    <button type="button" data-pill-value="laravel" @click="pitchTone = 'laravel'" :class="pitchTone === 'laravel' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 rounded-full py-1 transition-colors cursor-pointer">Laravel</button>
                                    <button type="button" data-pill-value="short" @click="pitchTone = 'short'" :class="pitchTone === 'short' ? 'text-slate-950' : 'text-slate-400 hover:text-white'" class="relative z-10 rounded-full py-1 transition-colors cursor-pointer">Singkat</button>
                                </div>
                            </div>

                            <p class="rounded-lg border border-slate-800 bg-slate-900/70 p-3 text-[11px] leading-relaxed text-slate-300" x-text="previewPitch"></p>

                            <button type="button" @click="copySamplePitch()" class="btn-framer inline-flex w-full items-center justify-center gap-1.5 rounded-full border border-slate-700 bg-slate-800 py-2 text-xs font-semibold text-white hover:bg-slate-700 cursor-pointer">
                                <i class="fa-solid fa-copy text-[11px]"></i>
                                <span>Copy Preview Template</span>
                            </button>
                        </div>
                    </div>

                    {{-- SUBTAB 2: SKILL TARGET, BLACKLIST & WHATSAPP ALERT SETTINGS --}}
                    <form
                        x-cloak
                        x-show="rightPanelTab === 'settings'"
                        @submit.prevent="saveRadarSettings()"
                        class="flex-1 flex flex-col justify-between space-y-3 text-xs"
                    >
                        <div class="space-y-3 overflow-y-auto custom-scroll pr-1">
                            <div>
                                <label class="block text-[11px] font-semibold text-amber-300 mb-1">Target Skill Pribadi (pisahkan koma)</label>
                                <textarea x-model="radarSettings.target_keywords" rows="2" placeholder="laravel, php, mysql, rest api, backend..." class="w-full rounded-xl border border-slate-700 bg-[#101722] px-3 py-2 text-xs text-white placeholder:text-slate-500 focus:border-amber-400 focus:outline-none"></textarea>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-rose-300 mb-1">Blacklist Kata Kunci (otomatis disaring)</label>
                                <input x-model="radarSettings.blocked_keywords" type="text" placeholder="commission only, unpaid, crypto..." class="w-full rounded-xl border border-slate-700 bg-[#101722] px-3 py-2 text-xs text-white placeholder:text-slate-500 focus:border-rose-400 focus:outline-none">
                            </div>

                            <div class="rounded-xl border border-slate-800 bg-[#101722]/85 p-3 space-y-2.5">
                                <label class="flex items-center justify-between cursor-pointer">
                                    <span class="inline-flex items-center gap-1.5 font-semibold text-white">
                                        <i class="fa-brands fa-whatsapp text-emerald-400"></i>
                                        <span>Alert WA Proyek Baru (WAHA)</span>
                                    </span>
                                    <input type="checkbox" x-model="radarSettings.whatsapp_alerts_enabled" class="h-4 w-4 accent-emerald-400">
                                </label>

                                <div>
                                    <label class="block text-[11px] text-slate-400 mb-1">Nomor WhatsApp Tujuan (0812... / 62812...)</label>
                                    <input x-model="radarSettings.alert_phone_number" type="text" inputmode="tel" placeholder="081234567890" class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white placeholder:text-slate-500 focus:border-emerald-400 focus:outline-none">
                                </div>

                                <div class="grid grid-cols-3 gap-2">
                                    <div>
                                        <label class="block text-[10px] text-slate-400 mb-1">Segar (&lt; Jam)</label>
                                        <input x-model.number="radarSettings.only_fresh_under_hours" type="number" min="1" max="48" class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2 py-1.5 text-center text-white">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] text-slate-400 mb-1">Min Skill</label>
                                        <input x-model.number="radarSettings.min_match_score" type="number" min="1" max="5" class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2 py-1.5 text-center text-white">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] text-slate-400 mb-1">Follow-Up (Hr)</label>
                                        <input x-model.number="radarSettings.follow_up_after_days" type="number" min="1" max="30" class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2 py-1.5 text-center text-white">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="flex gap-2 pt-1">
                            <button type="submit" :disabled="savingSettings" class="clay-pill-white inline-flex flex-1 items-center justify-center gap-1.5 rounded-full px-3 py-2 text-xs font-bold disabled:opacity-50 cursor-pointer">
                                <i class="fa-solid fa-floppy-disk text-[11px]"></i>
                                <span x-text="savingSettings ? 'Menyimpan...' : 'Simpan Filter'"></span>
                            </button>
                            <button type="button" @click="sendTestRadarAlert()" :disabled="testingAlert" class="clay-pill inline-flex items-center justify-center gap-1.5 rounded-full border-emerald-500/35 px-3 py-2 text-xs font-semibold text-[#34D399] disabled:opacity-50 cursor-pointer">
                                <i class="fa-brands fa-whatsapp text-xs"></i>
                                <span x-text="testingAlert ? 'Mengirim...' : 'Test WA'"></span>
                            </button>
                        </div>
                    </form>
                </div>
                </div>
            </section>
            </div>
        </main>
    </div>

    {{-- FLOATING BACK-TO-TOP SMOOTH SCROLL PILL --}}
    <button
        id="scroll-top-pill"
        type="button"
        @click="window.HustleMotion?.scrollTo(0, { duration: 760 })"
        aria-label="Kembali ke atas"
        class="scroll-top-pill fixed bottom-20 right-4 z-30 lg:bottom-6 lg:right-6 inline-flex items-center gap-1.5 rounded-full border border-amber-400/35 bg-[#151e2b]/95 px-3.5 py-2 text-xs font-bold text-amber-300 shadow-2xl backdrop-blur-xl hover:bg-amber-400 hover:text-slate-950 cursor-pointer"
    >
        <i class="fa-solid fa-arrow-up text-xs"></i>
        <span class="hidden sm:inline">Ke Atas</span>
    </button>

    {{-- MOBILE BOTTOM NAVIGATION BAR (PWA FRIENDLY) --}}
    <nav class="fixed inset-x-0 bottom-0 z-40 grid grid-cols-5 border-t border-slate-800 bg-[#131c28]/95 px-1 py-1.5 backdrop-blur-xl lg:hidden">
        <button type="button" @click="navigate('portal', '{{ route('dashboard.index') }}')" :class="activeSection === 'portal' ? 'text-amber-400' : 'text-slate-400'" class="flex flex-col items-center gap-1 py-1 text-[10px] font-semibold">
            <i class="fa-solid fa-house text-sm"></i><span>Portal</span>
        </button>
        <button type="button" @click="navigate('keuangan', '{{ route('dashboard.keuangan') }}')" :class="activeSection === 'keuangan' ? 'text-amber-400' : 'text-slate-400'" class="flex flex-col items-center gap-1 py-1 text-[10px] font-semibold">
            <i class="fa-solid fa-wallet text-sm"></i><span>Keuangan</span>
        </button>
        <button type="button" @click="navigate('whatsapp', '{{ route('dashboard.whatsapp') }}')" :class="activeSection === 'whatsapp' ? 'text-amber-400' : 'text-slate-400'" class="flex flex-col items-center gap-1 py-1 text-[10px] font-semibold">
            <i class="fa-brands fa-whatsapp text-sm"></i><span>WA</span>
        </button>
        <button type="button" @click="navigate('freelance', '{{ route('dashboard.freelance') }}')" :class="activeSection === 'freelance' ? 'text-amber-400' : 'text-slate-400'" class="flex flex-col items-center gap-1 py-1 text-[10px] font-semibold">
            <i class="fa-solid fa-briefcase text-sm"></i><span>Freelance</span>
        </button>
        <button type="button" @click="openGabutFromAnywhere()" class="flex flex-col items-center gap-1 py-1 text-[10px] font-semibold text-amber-300">
            <i class="fa-solid fa-dice text-sm"></i><span>Gabut</span>
        </button>
    </nav>

    {{-- CTRL+K COMMAND PALETTE MODAL --}}
    <div
        x-cloak
        x-show="commandOpen"
        x-transition.opacity
        class="fixed inset-0 z-50 flex items-start justify-center bg-black/75 p-4 pt-20 backdrop-blur-sm"
    >
        <div @click.outside="commandOpen = false" class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-700 bg-[#182230] shadow-2xl">
            <div class="flex items-center gap-2.5 border-b border-slate-800 px-4 py-3">
                <i class="fa-solid fa-magnifying-glass text-xs text-slate-400"></i>
                <input x-ref="cmdInput" x-model="commandQuery" type="text" placeholder="Ketik perintah atau pindah dashboard..." class="flex-1 bg-transparent text-sm text-white placeholder:text-slate-500 focus:outline-none">
                <kbd class="rounded bg-slate-800 px-1.5 py-0.5 text-[10px] text-slate-400">ESC</kbd>
            </div>
            <div class="max-h-80 overflow-y-auto custom-scroll p-2 space-y-1 text-xs">
                <button type="button" @click="navigate('portal', '{{ route('dashboard.index') }}'); commandOpen = false" class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-left text-slate-200 hover:bg-slate-800 cursor-pointer">
                    <span class="inline-flex items-center gap-2.5"><i class="fa-solid fa-house w-4 text-center text-amber-400"></i><span>Buka Beranda Portal</span></span><span class="text-slate-500">/</span>
                </button>
                <button type="button" @click="navigate('keuangan', '{{ route('dashboard.keuangan') }}'); commandOpen = false" class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-left text-slate-200 hover:bg-slate-800 cursor-pointer">
                    <span class="inline-flex items-center gap-2.5"><i class="fa-solid fa-wallet w-4 text-center text-emerald-400"></i><span>Buka Dashboard Keuangan (Safe-to-Spend &amp; m-Banking)</span></span><span class="text-slate-500">/keuangan</span>
                </button>
                <button type="button" @click="navigate('whatsapp', '{{ route('dashboard.whatsapp') }}'); commandOpen = false" class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-left text-slate-200 hover:bg-slate-800 cursor-pointer">
                    <span class="inline-flex items-center gap-2.5"><i class="fa-brands fa-whatsapp w-4 text-center text-emerald-400"></i><span>Buka Dashboard WhatsApp (Reply Queue &amp; Chatbot)</span></span><span class="text-slate-500">/whatsapp</span>
                </button>
                <button type="button" @click="navigate('freelance', '{{ route('dashboard.freelance') }}'); commandOpen = false" class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-left text-slate-200 hover:bg-slate-800 cursor-pointer">
                    <span class="inline-flex items-center gap-2.5"><i class="fa-solid fa-briefcase w-4 text-center text-sky-400"></i><span>Buka Dashboard Freelance (Radar Proyek)</span></span><span class="text-slate-500">/freelance</span>
                </button>
                <button type="button" @click="commandOpen = false; openGabutFromAnywhere()" class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-left font-semibold text-amber-300 hover:bg-amber-400/10 cursor-pointer">
                    <span class="inline-flex items-center gap-2.5"><i class="fa-solid fa-dice w-4 text-center text-amber-300"></i><span>Putar Activity Gabut Sekarang</span></span><span class="text-amber-400">Spin</span>
                </button>

                <button type="button" @click="openSecurityModal()" class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-left font-semibold text-indigo-300 hover:bg-indigo-500/10 cursor-pointer">
                    <span class="inline-flex items-center gap-2.5"><i class="fa-solid fa-shield-halved w-4 text-center text-indigo-300"></i><span>Pengaturan PIN Keamanan</span></span><span class="text-indigo-400" x-text="pinEnabled ? 'Aktif' : 'Atur'"></span>
                </button>

                <form x-show="pinEnabled" method="POST" action="{{ route('security.lock') }}" @submit="try { sessionStorage.removeItem('hustleos_boot_v4'); sessionStorage.removeItem('hustleos_tab_unlocked');; } catch (_) {}">
                    @csrf
                    <button type="submit" class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-left font-semibold text-teal-300 hover:bg-teal-500/10 cursor-pointer">
                        <span class="inline-flex items-center gap-2.5"><i class="fa-solid fa-bolt w-4 text-center text-teal-300"></i><span>Putar Intro Hustle -&gt; Lock</span></span><span class="text-teal-400">Lock</span>
                    </button>
                </form>

                <template x-for="hit in commandMatches" :key="hit.key">
                    <button type="button" @click="navigate(hit.section, hit.url); commandOpen = false" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-slate-300 hover:bg-slate-800 cursor-pointer">
                        <span class="inline-flex min-w-0 items-center gap-2.5">
                            <i :class="hit.icon" class="w-4 shrink-0 text-center"></i>
                            <span class="truncate" x-text="hit.label"></span>
                        </span>
                        <span class="shrink-0 text-[10px] text-slate-500" x-text="hit.tag"></span>
                    </button>
                </template>
            </div>
        </div>
    </div>

    {{-- Modal Pengaturan PIN Keamanan --}}
    <div
        x-show="securityModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 p-4 backdrop-blur-sm"
        @click.self="securityModalOpen = false"
    >
        <div class="w-full max-w-md rounded-3xl border border-slate-700/80 bg-slate-900 p-5 shadow-2xl">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-indigo-300">
                        <i class="fa-solid fa-shield-halved"></i>
                        <span>Kunci Keamanan Aplikasi</span>
                    </p>
                    <h3 class="mt-1 text-base font-bold text-slate-100">Atur PIN Dashboard (4-6 Digit)</h3>
                </div>
                <button type="button" @click="securityModalOpen = false" class="inline-flex h-8 w-8 items-center justify-center rounded-xl border border-slate-700 text-slate-400 hover:bg-slate-800 hover:text-slate-100 cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="mt-3 flex items-center justify-between rounded-2xl border px-3.5 py-2.5 text-xs" :class="pinEnabled ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300' : 'border-slate-700 bg-slate-950/60 text-slate-400'">
                <span class="inline-flex items-center gap-2 font-semibold">
                    <i class="fa-solid" :class="pinEnabled ? 'fa-lock' : 'fa-lock-open'"></i>
                    <span x-text="pinEnabled ? 'Proteksi PIN Sedang Aktif' : 'Belum Menggunakan Kunci PIN'"></span>
                </span>
                <form x-show="pinEnabled" method="POST" action="{{ route('security.lock') }}" @submit="try { sessionStorage.removeItem('hustleos_boot_v4'); sessionStorage.removeItem('hustleos_tab_unlocked');; } catch (_) {}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1 rounded-lg bg-slate-800 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:bg-slate-700 cursor-pointer">
                        <i class="fa-solid fa-lock"></i>
                        <span>Intro &amp; Kunci</span>
                    </button>
                </form>
            </div>

            <form @submit.prevent="savePinSettings()" class="mt-4 space-y-3">
                <div x-show="pinEnabled">
                    <label class="mb-1 block text-xs font-medium text-slate-300">PIN Saat Ini</label>
                    <input
                        type="password"
                        inputmode="numeric"
                        maxlength="6"
                        x-model="securityForm.current_pin"
                        placeholder="Masukkan PIN yang aktif sekarang"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    >
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300" x-text="pinEnabled ? 'PIN Baru (4-6 Angka)' : 'Buat PIN Baru (4-6 Angka)'"></label>
                    <input
                        type="password"
                        inputmode="numeric"
                        minlength="4"
                        maxlength="6"
                        required
                        x-model="securityForm.pin"
                        placeholder="Minimal 4 digit angka"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    >
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">Konfirmasi PIN Baru</label>
                    <input
                        type="password"
                        inputmode="numeric"
                        minlength="4"
                        maxlength="6"
                        required
                        x-model="securityForm.pin_confirmation"
                        placeholder="Ketik ulang PIN baru"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    >
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-2">
                    <button
                        type="submit"
                        :disabled="savingPin"
                        class="inline-flex flex-1 items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-indigo-500 disabled:opacity-50 cursor-pointer"
                    >
                        <i class="fa-solid fa-check"></i>
                        <span x-text="savingPin ? 'Menyimpan...' : (pinEnabled ? 'Perbarui PIN' : 'Aktifkan PIN')"></span>
                    </button>

                    <button
                        x-show="pinEnabled"
                        type="button"
                        @click="disablePinSettings()"
                        :disabled="savingPin"
                        class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-rose-500/35 bg-rose-500/10 px-3.5 py-2.5 text-xs font-semibold text-rose-300 transition hover:bg-rose-500/20 disabled:opacity-50 cursor-pointer"
                    >
                        <i class="fa-solid fa-lock-open"></i>
                        <span>Matikan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function formatRupiah(val) {
        const num = Number(val || 0);
        const sign = num < 0 ? '-' : '';
        return `${sign}Rp ${Math.abs(num).toLocaleString('id-ID')}`;
    }

    function spaceWorkspace(config) {
        return {
            activeSection: config.initialSection || 'portal',
            doneRoutines: Number(config.doneRoutines || 0),
            totalRoutines: Number(config.totalRoutines || 3),
            replyCount: Number(config.replyCount || 0),
            newJobsCount: Number(config.newJobsCount || 0),
            replies: config.replies || [],
            jobs: config.jobs || [],
            mobileSidebar: false,
            commandOpen: false,
            commandQuery: '',
            pinEnabled: Boolean(config.pinEnabled),
            securityModalOpen: false,
            savingPin: false,
            securityForm: { current_pin: '', pin: '', pin_confirmation: '' },
            sectionSwitching: false,
            switchTimer: null,
            toast: { visible: false, message: '', type: 'success', timer: null },
            deferredPrompt: null,
            canInstallPwa: false,
            clockWib: '',
            init() {
                this.updateClock();
                setInterval(() => this.updateClock(), 1000);
                window.addEventListener('pageshow', () => {
                    this.sectionSwitching = false;
                });

                this.$watch('commandOpen', (open) => {
                    document.documentElement.dataset.modalLock = (open || this.securityModalOpen) ? 'true' : 'false';
                    if (open) {
                        this.$nextTick(() => this.$refs.cmdInput?.focus());
                    }
                });

                this.$watch('securityModalOpen', (open) => {
                    document.documentElement.dataset.modalLock = (open || this.commandOpen) ? 'true' : 'false';
                    if (!open) {
                        this.securityForm = { current_pin: '', pin: '', pin_confirmation: '' };
                    }
                });

                this.$watch('activeSection', (section) => {
                    window.dispatchEvent(new CustomEvent('hustle:section-changed', { detail: section }));
                    this.$nextTick(() => {
                        const target = this.$refs[`section_${section}`];
                        window.HustleMotion?.replayVisibleSection(target);
                        window.HustleMotion?.refreshTelemetry();
                    });
                });

                window.addEventListener('jobs-updated', (e) => {
                    if (Array.isArray(e.detail?.jobs)) {
                        this.jobs = e.detail.jobs;
                    }
                });

                window.addEventListener('popstate', () => {
                    const p = window.location.pathname;
                    if (p === '/keuangan') this.activeSection = 'keuangan';
                    else if (p === '/whatsapp') this.activeSection = 'whatsapp';
                    else if (p === '/freelance') this.activeSection = 'freelance';
                    else this.activeSection = 'portal';
                });

                window.addEventListener('beforeinstallprompt', (event) => {
                    event.preventDefault();
                    this.deferredPrompt = event;
                    this.canInstallPwa = true;
                });
                window.addEventListener('appinstalled', () => {
                    this.canInstallPwa = false;
                    this.deferredPrompt = null;
                });
            },
            get routinePercent() {
                if (!this.totalRoutines) return 0;
                return Math.round((this.doneRoutines / this.totalRoutines) * 100);
            },
            get sectionMeta() {
                const map = {
                    portal: { title: 'Portal Ekosistem', crumb: 'Beranda' },
                    keuangan: { title: 'Dashboard Keuangan', crumb: 'Safe-to-Spend & m-Banking' },
                    whatsapp: { title: 'Dashboard WhatsApp', crumb: 'Reply Queue & Chatbot' },
                    freelance: { title: 'Dashboard Freelance', crumb: 'Radar Proyek' },
                };
                return map[this.activeSection] || map.portal;
            },
            get commandMatches() {
                const q = this.commandQuery.trim().toLowerCase();
                if (!q) return [];
                const out = [];
                this.replies.forEach(r => {
                    if (String(r.contact_name || '').toLowerCase().includes(q)) {
                        out.push({ key: `r-${r.id}`, icon: 'fa-brands fa-whatsapp text-emerald-400', label: r.contact_name, tag: 'WhatsApp', section: 'whatsapp', url: '{{ route('dashboard.whatsapp') }}' });
                    }
                });
                this.jobs.forEach(j => {
                    if (String(j.title || '').toLowerCase().includes(q)) {
                        out.push({ key: `j-${j.id}`, icon: 'fa-solid fa-briefcase text-sky-400', label: j.title, tag: 'Freelance', section: 'freelance', url: '{{ route('dashboard.freelance') }}' });
                    }
                });
                return out.slice(0, 6);
            },
            navigate(section, url) {
                const isChanged = this.activeSection !== section;
                this.mobileSidebar = false;
                if (url && window.location.pathname !== new URL(url, window.location.origin).pathname) {
                    window.history.pushState({}, '', url);
                }
                if (window.HustleMotion) {
                    window.HustleMotion.scrollTo(0, { duration: 480 });
                } else {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
                if (isChanged) {
                    clearTimeout(this.switchTimer);
                    this.sectionSwitching = true;
                    this.activeSection = section;
                    this.switchTimer = setTimeout(() => {
                        this.sectionSwitching = false;
                        this.$nextTick(() => {
                            const target = this.$refs[`section_${section}`];
                            window.HustleMotion?.replayVisibleSection(target);
                            window.HustleMotion?.refreshTelemetry();
                        });
                    }, 420);
                    return;
                }
                this.activeSection = section;
            },
            openGabutFromAnywhere() {
                if (this.activeSection === 'portal') {
                    this.navigate('keuangan', '{{ route('dashboard.keuangan') }}');
                }
                this.mobileSidebar = false;
                this.$nextTick(() => {
                    window.dispatchEvent(new CustomEvent('trigger-gabut'));
                    if (window.HustleMotion) {
                        window.HustleMotion.scrollTo('#activity-gabut-bar', { offset: -84, duration: 640 });
                    } else {
                        document.getElementById('activity-gabut-bar')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                });
            },
            updateClock() {
                const now = new Date();
                const formatted = now.toLocaleTimeString('id-ID', {
                    timeZone: 'Asia/Jakarta',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: false,
                }).replaceAll('.', ':');
                this.clockWib = `${formatted} WIB`;
            },
            spotlight(event) {
                const card = event.currentTarget;
                const rect = card.getBoundingClientRect();
                card.style.setProperty('--mx', `${event.clientX - rect.left}px`);
                card.style.setProperty('--my', `${event.clientY - rect.top}px`);
            },
            async installPwa() {
                if (!this.deferredPrompt) return;
                this.deferredPrompt.prompt();
                await this.deferredPrompt.userChoice;
                this.deferredPrompt = null;
                this.canInstallPwa = false;
            },
            openSecurityModal() {
                this.commandOpen = false;
                this.securityModalOpen = true;
            },
            async savePinSettings() {
                if (this.savingPin) return;
                this.savingPin = true;
                try {
                    const response = await fetch('{{ route('security.pin.update') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken(),
                        },
                        body: JSON.stringify(this.securityForm),
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                        throw new Error(firstError || data.message || 'Gagal menyimpan PIN.');
                    }
                    this.pinEnabled = Boolean(data.pin_enabled);
                    if (this.pinEnabled) {
                        try {
                            window.sessionStorage.setItem('hustleos_tab_unlocked', '1');
                            window.sessionStorage.setItem('hustleos_boot_v4', '1');
                        } catch (_) {}
                    }
                    this.securityModalOpen = false;
                    this.showToast(data.message || 'PIN keamanan aktif.', 'success');
                } catch (e) {
                    this.showToast(e.message || 'Gagal menyimpan PIN.', 'error');
                } finally {
                    this.savingPin = false;
                }
            },
            async disablePinSettings() {
                if (this.savingPin) return;
                this.savingPin = true;
                try {
                    const response = await fetch('{{ route('security.pin.disable') }}', {
                        method: 'DELETE',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken(),
                        },
                        body: JSON.stringify({ current_pin: this.securityForm.current_pin }),
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                        throw new Error(firstError || data.message || 'Gagal menonaktifkan PIN.');
                    }
                    this.pinEnabled = Boolean(data.pin_enabled);
                    if (!this.pinEnabled) {
                        try {
                            window.sessionStorage.removeItem('hustleos_tab_unlocked');
                        } catch (_) {}
                    }
                    this.securityModalOpen = false;
                    this.showToast(data.message || 'PIN keamanan dinonaktifkan.', 'success');
                } catch (e) {
                    this.showToast(e.message || 'Gagal menonaktifkan PIN.', 'error');
                } finally {
                    this.savingPin = false;
                }
            },
            showToast(message, type = 'success') {
                clearTimeout(this.toast.timer);
                this.toast = { visible: true, message, type, timer: null };
                this.toast.timer = setTimeout(() => {
                    this.toast.visible = false;
                }, 3200);
            }
        };
    }

    function routineBoard(initialDone, total) {
        return {
            doneCount: initialDone,
            totalCount: total,
            get progressPercent() {
                if (!this.totalCount) return 0;
                return Math.round((this.doneCount / this.totalCount) * 100);
            }
        };
    }

    function wishlistCountdown(unlockAtMs, initialUnlocked) {
        return {
            unlockAtMs,
            unlocked: initialUnlocked,
            label: initialUnlocked ? 'Siap Dibeli' : 'Menghitung...',
            intervalId: null,
            init() {
                this.tick();
                if (!this.unlocked) {
                    this.intervalId = setInterval(() => this.tick(), 1000);
                }
            },
            tick() {
                const diffSeconds = Math.max(0, Math.floor((this.unlockAtMs - Date.now()) / 1000));
                if (diffSeconds <= 0) {
                    this.unlocked = true;
                    this.label = 'Siap Dibeli';
                    if (this.intervalId) {
                        clearInterval(this.intervalId);
                        this.intervalId = null;
                    }
                    return;
                }
                const hrs = Math.floor(diffSeconds / 3600);
                const mins = Math.floor((diffSeconds % 3600) / 60);
                const secs = diffSeconds % 60;
                this.label = `${String(hrs).padStart(2, '0')}j ${String(mins).padStart(2, '0')}m ${String(secs).padStart(2, '0')}d`;
            }
        };
    }

    function activityRoulette(initialNewJobsCount, candidates = []) {
        return {
            spinning: false,
            newJobsCount: Number(initialNewJobsCount || 0),
            candidates,
            rollingTitle: 'Menyiapkan opsi...',
            result: null,
            smartNudge: initialNewJobsCount > 0 ? `Ada ${initialNewJobsCount} proyek baru! Apply minimal 1 proyek dulu (15 menit)` : null,
            totalSeconds: 0,
            secondsLeft: 0,
            timerRunning: false,
            timerInterval: null,
            init() {
                if (Array.isArray(this.candidates) && this.candidates.length > 0 && !this.result) {
                    const preferred = this.newJobsCount > 0
                        ? (this.candidates.find(c => c.category === 'apply_job') || this.candidates[0])
                        : this.candidates[0];
                    this.applyActivityResult(preferred, this.smartNudge);
                }
            },
            get formattedTimer() {
                const mins = Math.floor(this.secondsLeft / 60);
                const secs = this.secondsLeft % 60;
                return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
            },
            get timerProgress() {
                if (!this.totalSeconds) return 0;
                return Math.min(100, Math.round(((this.totalSeconds - this.secondsLeft) / this.totalSeconds) * 100));
            },
            pickFallbackActivity() {
                if (!Array.isArray(this.candidates) || this.candidates.length === 0) {
                    return null;
                }
                const pool = [];
                this.candidates.forEach(item => {
                    const weight = (this.newJobsCount > 0 && item.category === 'apply_job') ? 4 : 1;
                    for (let i = 0; i < weight; i += 1) {
                        pool.push(item);
                    }
                });
                return pool[Math.floor(Math.random() * pool.length)] || this.candidates[0];
            },
            applyActivityResult(activity, nudge) {
                if (!activity) return;
                this.result = activity;
                this.smartNudge = nudge ?? (this.newJobsCount > 0 ? `Ada ${this.newJobsCount} proyek baru! Apply minimal 1 proyek dulu (15 menit)` : null);
                this.totalSeconds = Number(activity.duration_mins || 15) * 60;
                this.secondsLeft = this.totalSeconds;
            },
            async spin() {
                if (this.spinning) return;
                this.spinning = true;
                this.stopTimer();
                const titles = this.candidates.length > 0 ? this.candidates.map(c => c.title) : ['Ngoding fitur web', 'Latihan chord gitar'];
                let idx = 0;
                const reelTimer = setInterval(() => {
                    this.rollingTitle = titles[idx % titles.length];
                    idx += 1;
                }, 80);

                const controller = new AbortController();
                const timeoutId = setTimeout(() => controller.abort(), 2800);

                try {
                    const [response] = await Promise.all([
                        fetch('{{ route('activities.spin') }}', {
                            headers: { 'Accept': 'application/json' },
                            signal: controller.signal,
                        }),
                        new Promise(resolve => setTimeout(resolve, 620))
                    ]);
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}`);
                    }
                    const data = await response.json();
                    if (data.activity) {
                        this.newJobsCount = Number(data.new_jobs_count ?? this.newJobsCount);
                        this.applyActivityResult(data.activity, data.smart_nudge);
                    } else {
                        throw new Error('Aktivitas kosong');
                    }
                } catch (_) {
                    const fallback = this.pickFallbackActivity();
                    if (fallback) {
                        this.applyActivityResult(fallback, null);
                    } else {
                        window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal memutar roulette.', type: 'error' } }));
                    }
                } finally {
                    clearTimeout(timeoutId);
                    clearInterval(reelTimer);
                    this.spinning = false;
                }
            },
            toggleTimer() {
                if (this.timerRunning) {
                    this.stopTimer();
                    return;
                }
                if (this.secondsLeft <= 0 && this.result) {
                    this.totalSeconds = Number(this.result.duration_mins || 15) * 60;
                    this.secondsLeft = this.totalSeconds;
                }
                this.timerRunning = true;
                this.timerInterval = setInterval(() => {
                    if (this.secondsLeft > 0) this.secondsLeft -= 1;
                    if (this.secondsLeft === 0) {
                        this.stopTimer();
                        window.dispatchEvent(new CustomEvent('toast', {
                            detail: { message: `Selesai! Klaim reward +${this.result?.reward_mins || 0} menit main game!`, type: 'success' }
                        }));
                    }
                }, 1000);
            },
            stopTimer() {
                this.timerRunning = false;
                if (this.timerInterval) {
                    clearInterval(this.timerInterval);
                    this.timerInterval = null;
                }
            },
            resetTimer() {
                this.stopTimer();
                if (this.result) {
                    this.totalSeconds = Number(this.result.duration_mins || 15) * 60;
                    this.secondsLeft = this.totalSeconds;
                }
            }
        };
    }

    function replyQueueManager(initialItems, webhookUrl, initialBotSettings, initialRules) {
        return {
            items: initialItems,
            queueFilter: 'all',
            webhookUrl,
            waTab: 'waha',
            wahaStatus: { reachable: false, status: 'OFFLINE', me: null, error: null },
            qrUrl: '',
            startingWaha: false,
            syncingQueue: false,
            pairingPhone: '',
            pairingCode: '',
            requestingCode: false,
            replyingId: null,
            replyDraft: '',
            sendingReply: false,
            botSettings: initialBotSettings,
            botRules: initialRules,
            newRule: { name: '', trigger_type: 'keyword', keywords: '', reply_text: '' },
            contactName: '',
            phoneNumber: '',
            platform: 'WhatsApp',
            priority: 'normal',
            submitting: false,
            init() {
                if (this.isWhatsappTabActive()) {
                    this.checkWahaStatus();
                }
                let tick = 0;
                setInterval(() => {
                    if (document.visibilityState !== 'visible') return;
                    tick += 1;
                    const onWa = this.isWhatsappTabActive();
                    if (onWa || tick % 3 === 0) {
                        this.refreshQueue(false);
                    }
                    if (onWa && (this.wahaStatus.status === 'STARTING' || this.wahaStatus.status === 'SCAN_QR_CODE')) {
                        this.checkWahaStatus();
                    }
                }, 7000);
            },
            isWhatsappTabActive() {
                return window.location.pathname === '/whatsapp';
            },
            get filteredQueue() {
                if (this.queueFilter === 'client') return this.items.filter(i => i.priority === 'client');
                if (this.queueFilter === 'direct') return this.items.filter(i => i.can_direct_reply);
                return this.items;
            },
            syncReplyBadge() {
                window.dispatchEvent(new CustomEvent('reply-sync', { detail: { count: this.items.length } }));
            },
            toggleInlineReply(id) {
                if (this.replyingId === id) {
                    this.replyingId = null;
                    this.replyDraft = '';
                    return;
                }
                this.replyingId = id;
                this.replyDraft = '';
            },
            async sendWhatsAppReply(item) {
                const msg = this.replyDraft.trim();
                if (!msg || this.sendingReply) return;
                this.sendingReply = true;
                try {
                    const response = await fetch(`/reply-queues/${item.id}/send-whatsapp`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: JSON.stringify({ message: msg }),
                    });
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.message || 'Gagal mengirim pesan WhatsApp.');
                    this.items = this.items.filter(row => row.id !== item.id);
                    this.syncReplyBadge();
                    this.replyingId = null;
                    this.replyDraft = '';
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: data.message, type: 'success' } }));
                } catch (e) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: e.message || 'WAHA belum aktif.', type: 'error' } }));
                } finally {
                    this.sendingReply = false;
                }
            },
            async checkWahaStatus() {
                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), 3000);
                try {
                    const prevStatus = this.wahaStatus.status;
                    const response = await fetch('{{ route('whatsapp.session') }}', {
                        headers: { 'Accept': 'application/json' },
                        signal: controller.signal,
                    });
                    if (!response.ok) return;
                    this.wahaStatus = await response.json();
                    if (this.wahaStatus.status === 'SCAN_QR_CODE') {
                        this.qrUrl = `{{ route('whatsapp.qr') }}?t=${Date.now()}`;
                    } else if (this.wahaStatus.status === 'WORKING') {
                        this.qrUrl = '';
                        this.pairingCode = '';
                        if (prevStatus !== 'WORKING' && prevStatus !== 'OFFLINE') {
                            window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'WhatsApp berhasil terhubung!', type: 'success' } }));
                        }
                    } else {
                        this.qrUrl = '';
                    }
                } catch (_) {
                } finally {
                    clearTimeout(timer);
                }
            },
            async startWahaSession() {
                if (this.startingWaha) return;
                this.startingWaha = true;
                this.pairingCode = '';
                this.wahaStatus.status = 'STARTING';
                try {
                    const response = await fetch('{{ route('whatsapp.session.start') }}', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    });
                    const data = await response.json();
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: data.message, type: response.ok ? 'success' : 'error' } }));
                    setTimeout(() => this.checkWahaStatus(), 2000);
                } catch (_) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal memulai sesi WAHA.', type: 'error' } }));
                } finally {
                    this.startingWaha = false;
                }
            },
            async requestPairingCode() {
                if (this.requestingCode || !this.pairingPhone.trim()) return;
                this.requestingCode = true;
                try {
                    const response = await fetch('{{ route('whatsapp.pairing-code') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: JSON.stringify({ phone_number: this.pairingPhone.trim() }),
                    });
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.message || 'Gagal meminta kode pairing.');
                    this.pairingCode = data.code || '';
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: data.message, type: 'success' } }));
                } catch (e) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: e.message || 'Gagal meminta kode pairing.', type: 'error' } }));
                } finally {
                    this.requestingCode = false;
                }
            },
            async saveBotSettings() {
                try {
                    const response = await fetch('{{ route('chatbot.settings') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: JSON.stringify(this.botSettings),
                    });
                    if (!response.ok) throw new Error();
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Pengaturan chatbot disimpan.', type: 'success' } }));
                } catch (_) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal menyimpan pengaturan chatbot.', type: 'error' } }));
                }
            },
            async addRule() {
                try {
                    const response = await fetch('{{ route('chatbot.rules.store') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: JSON.stringify(this.newRule),
                    });
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.message || 'Gagal menambah rule.');
                    this.botRules.push(data.rule);
                    this.newRule = { name: '', trigger_type: 'keyword', keywords: '', reply_text: '' };
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Rule chatbot ditambahkan!', type: 'success' } }));
                } catch (e) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: e.message || 'Gagal menambah rule.', type: 'error' } }));
                }
            },
            async toggleRule(rule) {
                try {
                    const response = await fetch(`/chatbot/rules/${rule.id}/toggle`, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    });
                    if (!response.ok) return;
                    const data = await response.json();
                    rule.is_active = !!data.is_active;
                } catch (_) {}
            },
            async deleteRule(id) {
                try {
                    const response = await fetch(`/chatbot/rules/${id}`, {
                        method: 'DELETE',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    });
                    if (!response.ok) return;
                    this.botRules = this.botRules.filter(r => r.id !== id);
                } catch (_) {}
            },
            sortItems() {
                this.items.sort((a, b) => {
                    if (a.priority === b.priority) return b.id - a.id;
                    return a.priority === 'client' ? -1 : 1;
                });
            },
            async refreshQueue(notify = false) {
                if (notify) {
                    this.syncingQueue = true;
                }
                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), 2800);
                try {
                    const requests = [
                        fetch('{{ route('reply-queues.index') }}', {
                            headers: { 'Accept': 'application/json' },
                            signal: controller.signal,
                        }),
                    ];
                    if (notify) {
                        requests.push(new Promise(resolve => setTimeout(resolve, 520)));
                    }
                    const [response] = await Promise.all(requests);
                    if (!response.ok) return;
                    const data = await response.json();
                    if (Array.isArray(data.items)) {
                        this.items = data.items;
                        this.syncReplyBadge();
                    }
                    if (notify) {
                        window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Antrean chat disinkronkan.', type: 'success' } }));
                    }
                } catch (_) {
                } finally {
                    clearTimeout(timer);
                    this.syncingQueue = false;
                }
            },
            async copyWebhookUrl() {
                try {
                    await navigator.clipboard.writeText(this.webhookUrl);
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'URL webhook disalin!', type: 'success' } }));
                } catch (_) {}
            },
            async addItem() {
                const name = this.contactName.trim();
                if (!name || this.submitting) return;
                this.submitting = true;
                try {
                    const response = await fetch('{{ route('reply-queues.store') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: JSON.stringify({
                            contact_name: name,
                            phone_number: this.platform === 'WhatsApp' ? this.phoneNumber.trim() : null,
                            platform: this.platform,
                            priority: this.priority,
                        }),
                    });
                    if (!response.ok) throw new Error();
                    const data = await response.json();
                    this.items.push(data.item);
                    this.sortItems();
                    this.syncReplyBadge();
                    this.contactName = '';
                    this.phoneNumber = '';
                    this.priority = 'normal';
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Chat masuk antrean balas.', type: 'success' } }));
                } catch (_) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal menambahkan chat.', type: 'error' } }));
                } finally {
                    this.submitting = false;
                }
            },
            async markReplied(id) {
                try {
                    const response = await fetch(`/reply-queues/${id}/reply`, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    });
                    if (!response.ok) throw new Error();
                    this.items = this.items.filter(item => item.id !== id);
                    this.syncReplyBadge();
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Mantap! Chat sudah dibalas.', type: 'success' } }));
                } catch (_) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal memperbarui status chat.', type: 'error' } }));
                }
            }
        };
    }

    function freelanceRadar(initialJobs, initialDealCount = 0, initialLastSyncedAt = null, initialRadarSettings = null) {
        const storedMonitor = window.localStorage?.getItem('hustle_freelance_realtime');
        return {
            jobs: initialJobs,
            dealCount: Number(initialDealCount || 0),
            rightPanelTab: 'pipeline',
            filterStatus: 'all',
            filterSource: 'all',
            filterMatchOnly: false,
            searchQuery: '',
            pitchTone: 'direct',
            fetching: false,
            manualScanning: false,
            savingSettings: false,
            testingAlert: false,
            radarSettings: initialRadarSettings || {
                target_keywords: 'laravel, php, mysql, rest api, backend, fullstack, tailwind, alpine, react, web',
                blocked_keywords: 'commission only, unpaid, crypto, gambling',
                whatsapp_alerts_enabled: false,
                alert_phone_number: '',
                only_fresh_under_hours: 2,
                min_match_score: 1,
                follow_up_after_days: 3,
            },
            realtimeOn: storedMonitor === null ? true : storedMonitor === 'true',
            nextSyncIn: 60,
            lastSyncedAt: initialLastSyncedAt,
            lastSyncedLabel: initialLastSyncedAt ? 'Baru saja' : 'Menunggu scan',
            newlyDetectedIds: [],
            notifSupported: typeof window !== 'undefined' && 'Notification' in window,
            notifGranted: typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted',
            init() {
                this.triggerAutoCheckIfDue();

                setInterval(() => {
                    if (!this.realtimeOn || document.visibilityState !== 'visible') return;
                    if (window.location.pathname !== '/freelance') return;
                    if (this.fetching) return;

                    this.nextSyncIn -= 1;
                    if (this.nextSyncIn <= 0) {
                        this.nextSyncIn = 60;
                        this.syncFromWeb(false);
                    }
                }, 1000);
            },
            triggerAutoCheckIfDue() {
                if (!this.realtimeOn || this.fetching) return;
                const stale = !this.lastSyncedAt || ((Date.now() - new Date(this.lastSyncedAt).getTime()) > 55000);
                if (stale && window.location.pathname === '/freelance') {
                    this.nextSyncIn = 60;
                    this.syncFromWeb(false);
                }
            },
            toggleRealtime() {
                this.realtimeOn = !this.realtimeOn;
                window.localStorage?.setItem('hustle_freelance_realtime', String(this.realtimeOn));
                if (this.realtimeOn) {
                    this.nextSyncIn = 60;
                    this.syncFromWeb(false);
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Realtime Monitor aktif (scan tiap 60 detik).', type: 'success' } }));
                }
            },
            async enableBrowserNotifications() {
                if (!this.notifSupported) return;
                const perm = await Notification.requestPermission();
                this.notifGranted = perm === 'granted';
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: {
                        message: this.notifGranted ? 'Notifikasi desktop diaktifkan untuk lowongan baru!' : 'Izin notifikasi ditolak browser.',
                        type: this.notifGranted ? 'success' : 'warning'
                    }
                }));
            },
            get availableSources() {
                const counts = {};
                this.jobs.forEach(j => {
                    counts[j.source] = (counts[j.source] || 0) + 1;
                });
                return Object.keys(counts);
            },
            get superMatchCount() {
                return this.jobs.filter(job => job.is_super_match).length;
            },
            get followUpJobs() {
                return this.jobs.filter(job => job.needs_follow_up);
            },
            countBySource(src) {
                return this.jobs.filter(job => job.source === src).length;
            },
            sourceBadgeClass(source) {
                const s = String(source || '').toLowerCase();
                if (s.includes('freelancer')) return 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35';
                if (s.includes('reddit')) return 'bg-orange-500/15 text-orange-300 border-orange-500/30';
                if (s.includes('remotive')) return 'bg-indigo-500/15 text-indigo-300 border-indigo-500/35';
                if (s.includes('jobicy')) return 'bg-amber-400/15 text-amber-300 border-amber-400/35';
                if (s.includes('himalayas')) return 'bg-cyan-500/15 text-cyan-300 border-cyan-500/35';
                if (s.includes('weworkremotely')) return 'bg-rose-500/15 text-rose-300 border-rose-500/35';
                return 'bg-sky-500/15 text-sky-300 border-sky-500/30';
            },
            get filteredJobs() {
                const q = this.searchQuery.trim().toLowerCase();
                return this.jobs.filter(job => {
                    if (this.filterStatus !== 'all' && job.status !== this.filterStatus) return false;
                    if (this.filterSource !== 'all' && job.source !== this.filterSource) return false;
                    if (this.filterMatchOnly && !job.is_super_match) return false;
                    if (!q) return true;
                    const haystack = `${job.title} ${job.source} ${(job.tags || []).join(' ')} ${(job.matched_skills || []).join(' ')}`.toLowerCase();
                    return haystack.includes(q);
                });
            },
            get previewPitch() {
                return this.buildPitch({ title: '[Judul Proyek]' });
            },
            countByStatus(status) {
                return this.jobs.filter(job => job.status === status).length;
            },
            get funnelDonutStyle() {
                const n = this.countByStatus('new');
                const a = this.countByStatus('applied');
                const i = this.countByStatus('interview');
                const d = Number(this.dealCount || 0);
                const total = n + a + i + d;
                if (total <= 0) {
                    return 'background: conic-gradient(#243141 0deg 360deg);';
                }
                const p1 = (n / total) * 360;
                const p2 = p1 + (a / total) * 360;
                const p3 = p2 + (i / total) * 360;
                return `background: conic-gradient(#34d399 0deg ${p1}deg, #38bdf8 ${p1}deg ${p2}deg, #fbbf24 ${p2}deg ${p3}deg, #f8fafc ${p3}deg 360deg);`;
            },
            async copyFollowUp(job) {
                const followUpText = `Hi! Just following up politely on my earlier application for "${job.title}". Still very interested and available to start right away if you're currently reviewing candidates. Happy to share any quick demos or answer questions!`;
                try {
                    await this.copyToClipboard(followUpText);
                } catch (_) {}
                window.open(job.url, '_blank', 'noopener,noreferrer');
                await this.snoozeFollowUp(job, 'Pesan follow-up disalin & pengingat di-reset!');
            },
            async snoozeFollowUp(job, customMsg = null) {
                try {
                    const response = await fetch(`/jobs/${job.id}/follow-up`, {
                        method: 'PATCH',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    });
                    if (!response.ok) throw new Error();
                    job.needs_follow_up = false;
                    job.days_since_applied = 0;
                    window.dispatchEvent(new CustomEvent('toast', {
                        detail: { message: customMsg || 'Follow-up ditandai selesai.', type: 'success' }
                    }));
                } catch (_) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal memperbarui follow-up.', type: 'error' } }));
                }
            },
            async saveRadarSettings() {
                if (this.savingSettings) return;
                this.savingSettings = true;
                try {
                    const response = await fetch('{{ route('freelance-radar.settings') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: JSON.stringify(this.radarSettings),
                    });
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.message || 'Gagal menyimpan filter.');
                    if (data.settings) {
                        this.radarSettings = data.settings;
                    }
                    if (Array.isArray(data.jobs)) {
                        this.jobs = data.jobs;
                        window.dispatchEvent(new CustomEvent('jobs-updated', { detail: { jobs: data.jobs } }));
                    }
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: data.message, type: 'success' } }));
                } catch (e) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: e.message || 'Gagal menyimpan pengaturan.', type: 'error' } }));
                } finally {
                    this.savingSettings = false;
                }
            },
            async sendTestRadarAlert() {
                if (this.testingAlert) return;
                this.testingAlert = true;
                try {
                    await this.saveRadarSettings();
                    const response = await fetch('{{ route('freelance-radar.test-alert') }}', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    });
                    const data = await response.json();
                    window.dispatchEvent(new CustomEvent('toast', {
                        detail: { message: data.message || 'Selesai', type: response.ok ? 'success' : 'error' }
                    }));
                } catch (_) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal mengirim test WA alert.', type: 'error' } }));
                } finally {
                    this.testingAlert = false;
                }
            },
            manualScan() {
                this.nextSyncIn = 60;
                this.manualScanning = true;
                this.syncFromWeb(true);
            },
            async syncFromWeb(force = false) {
                if (this.fetching) return;
                this.fetching = true;
                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), 14000);

                try {
                    const url = `{{ route('jobs.live') }}?force=${force ? '1' : '0'}`;
                    const response = await fetch(url, {
                        headers: { 'Accept': 'application/json' },
                        signal: controller.signal,
                    });
                    if (!response.ok) throw new Error(`HTTP ${response.status}`);
                    const data = await response.json();

                    if (Array.isArray(data.jobs)) {
                        this.jobs = data.jobs;
                        window.dispatchEvent(new CustomEvent('jobs-updated', { detail: { jobs: data.jobs } }));
                    }
                    this.dealCount = Number(data.deal_count ?? this.dealCount);
                    this.lastSyncedAt = data.last_synced_at || new Date().toISOString();
                    this.lastSyncedLabel = data.last_synced_human || 'Baru saja';

                    window.dispatchEvent(new CustomEvent('jobs-sync', {
                        detail: { newCount: Number(data.new_count ?? this.countByStatus('new')) }
                    }));

                    const newlyAdded = Number(data.newly_added || 0);
                    const waSent = Number(data.wa_alerts_sent || 0);
                    if (newlyAdded > 0) {
                        this.newlyDetectedIds = Array.isArray(data.newly_added_ids) ? data.newly_added_ids : [];
                        const firstTitle = data.newly_added_titles?.[0] || 'Lowongan baru ditemukan';
                        const waNote = waSent > 0 ? ` (${waSent} alert WA terkirim!)` : '';
                        window.dispatchEvent(new CustomEvent('toast', {
                            detail: { message: `+${newlyAdded} lowongan baru masuk live: ${firstTitle}${waNote}`, type: 'success' }
                        }));
                        if (this.notifGranted) {
                            try {
                                new Notification(`HustleOS: +${newlyAdded} Lowongan Freelance Baru`, {
                                    body: firstTitle,
                                    icon: '/icons/icon-192.png',
                                });
                            } catch (_) {}
                        }
                    } else if (force) {
                        const waNote = waSent > 0 ? ` • ${waSent} alert WA terkirim` : '';
                        window.dispatchEvent(new CustomEvent('toast', {
                            detail: { message: `Scan web selesai (${this.jobs.length} lowongan aktif${waNote}).`, type: 'success' }
                        }));
                    }
                } catch (_) {
                    if (force) {
                        window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Scan live timeout — coba ulang sebentar lagi.', type: 'warning' } }));
                    }
                } finally {
                    clearTimeout(timer);
                    this.fetching = false;
                    this.manualScanning = false;
                }
            },
            buildPitch(job) {
                if (this.pitchTone === 'laravel') {
                    return `Hi! Regarding "${job.title}" — I specialize in Laravel, PHP 8, MySQL, REST APIs, and Tailwind/Alpine frontends. I can deliver clean, well-tested backend & UI quickly. Would love to share relevant repositories and start right away!`;
                }
                if (this.pitchTone === 'short') {
                    return `Hi! Saw "${job.title}". I'm a Fullstack Laravel/PHP & Web Developer ready to start immediately. Happy to share my portfolio and discuss scope!`;
                }
                return `Hi! I came across your post "${job.title}" and would love to help. I'm a Web & Backend Developer experienced with Laravel, PHP, MySQL, REST APIs, and modern Tailwind/Alpine frontends. Happy to share relevant work and get started right away. Let's connect!`;
            },
            async copyToClipboard(text) {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(text);
                    return;
                }
                const textarea = document.createElement('textarea');
                textarea.value = text;
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
            },
            async copySamplePitch() {
                try {
                    await this.copyToClipboard(this.previewPitch);
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Template pitch disalin!', type: 'success' } }));
                } catch (_) {}
            },
            async copyPitchAndApply(job) {
                try {
                    await this.copyToClipboard(this.buildPitch(job));
                } catch (_) {}
                window.open(job.url, '_blank', 'noopener,noreferrer');
                await this.changeStatus(job, 'applied', 'Pitch disalin ke clipboard & status diubah ke Applied!');
            },
            async changeStatus(job, newStatus, customMessage = null) {
                try {
                    const response = await fetch(`/jobs/${job.id}/status`, {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: JSON.stringify({ status: newStatus }),
                    });
                    if (!response.ok) throw new Error();
                    if (newStatus === 'deal') this.dealCount += 1;
                    if (newStatus === 'deal' || newStatus === 'ignored') {
                        this.jobs = this.jobs.filter(item => item.id !== job.id);
                    } else {
                        job.status = newStatus;
                    }
                    window.dispatchEvent(new CustomEvent('jobs-sync', { detail: { newCount: this.countByStatus('new') } }));
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: customMessage || `Status diubah ke ${newStatus}.`, type: 'success' } }));
                } catch (_) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal mengubah status lowongan.', type: 'error' } }));
                }
            }
        };
    }

    function budgetAnalyticsChart(analytics) {
        const series = Array.isArray(analytics?.daily_series) ? analytics.daily_series : [];
        const todayEntry = series.find(d => d.is_today) || series[0] || null;
        return {
            analytics,
            activeDate: todayEntry ? todayEntry.date : null,
            get selectedDay() {
                return series.find(d => d.date === this.activeDate) || todayEntry;
            },
            calcHeight(value) {
                const max = Math.max(1, Number(this.analytics?.max_chart_value || 1));
                return Math.min(100, Math.max(0, Math.round((Number(value || 0) / max) * 100)));
            },
            formatRp(val) {
                return formatRupiah(val);
            }
        };
    }

    function spendingSimulator(sisaSaldo, sisaHari, jatahHariIni, pengeluaranHariIni) {
        return {
            sisaSaldo: Number(sisaSaldo || 0),
            sisaHari: Math.max(1, Number(sisaHari || 1)),
            jatahHariIni: Number(jatahHariIni || 0),
            pengeluaranHariIni: Number(pengeluaranHariIni || 0),
            simAmount: 0,
            simNote: '',
            get hasInput() { return Number(this.simAmount || 0) > 0; },
            get projectedBalance() { return this.sisaSaldo - Math.max(0, Number(this.simAmount || 0)); },
            get projectedDaily() { return Math.floor(this.projectedBalance / this.sisaHari); },
            get projectedTomorrow() { return this.sisaHari <= 1 ? this.projectedBalance : Math.floor(this.projectedBalance / (this.sisaHari - 1)); },
            get dailyDelta() { return this.projectedDaily - this.jatahHariIni; },
            get verdict() {
                if (!this.hasInput) return 'idle';
                if (this.projectedBalance <= 0) return 'danger';
                if ((this.pengeluaranHariIni + Number(this.simAmount || 0)) > this.projectedDaily) return 'caution';
                return 'safe';
            },
            get verdictTextClass() {
                return {
                    'text-slate-400': !this.hasInput,
                    'text-emerald-300': this.hasInput && this.verdict === 'safe',
                    'text-amber-200': this.hasInput && this.verdict === 'caution',
                    'text-rose-300': this.hasInput && this.verdict === 'danger',
                };
            },
            get verdictMessage() {
                if (!this.hasInput) return 'Masukkan nominal rencana jajan atau klik item Wishlist di atas untuk cek dampaknya.';
                if (this.verdict === 'danger') return 'Bahaya! Pengeluaran ini langsung menghabiskan atau membuat saldo siklus minus.';
                if (this.verdict === 'caution') return 'Melebihi jatah harian! Jatah besok ikut menyusut — lebih aman tahan 48 jam di Wishlist dulu.';
                return 'Masih aman terkendali! Total pengeluaran hari ini tetap berada dalam batas aman.';
            },
            addSim(amount) { this.simAmount = Math.max(0, Number(this.simAmount || 0)) + amount; },
            loadWishlist(amount, note) { this.simAmount = Number(amount || 0); this.simNote = note || ''; },
            resetSim() { this.simAmount = 0; this.simNote = ''; },
            formatRp(val) { return formatRupiah(val); }
        };
    }

    function mbankingSurvivalAdvisor(initialBalance, avgDailyExpense, sisaSaldoSiklus, newJobsCount, lockedBillsTotal = 0) {
        const baselinePace = avgDailyExpense > 0 ? avgDailyExpense : 35000;
        return {
            balance: Math.max(0, Number(initialBalance || 0)),
            avgDaily: Math.max(0, Number(avgDailyExpense || 0)),
            sisaSaldoSiklus: Number(sisaSaldoSiklus || 0),
            newJobsCount: Number(newJobsCount || 0),
            lockedBillsTotal: Math.max(0, Number(lockedBillsTotal || 0)),
            customDaily: Math.min(150000, Math.max(15000, Math.round(baselinePace / 5000) * 5000)),
            saving: false,
            get netBalance() { return Math.max(0, Number(this.balance || 0) - this.lockedBillsTotal); },
            get effectivePace() { return this.avgDaily > 0 ? this.avgDaily : 35000; },
            get weeklyMaxPerDay() { return Math.floor(this.netBalance / 7); },
            get paceDays() {
                const bal = this.netBalance;
                return bal <= 0 ? 0 : Math.floor(bal / this.effectivePace);
            },
            get customDays() {
                const bal = this.netBalance;
                const daily = Math.max(1000, Number(this.customDaily || 35000));
                return bal <= 0 ? 0 : Math.floor(bal / daily);
            },
            get tier() {
                const daily7 = this.weeklyMaxPerDay;
                if (daily7 < 25000) return 'tight';
                if (daily7 <= 55000) return 'balanced';
                return 'safe';
            },
            get adviceBadgeClass() {
                return {
                    'border-rose-500/40 bg-rose-500/15 text-rose-300': this.tier === 'tight',
                    'border-amber-400/40 bg-amber-400/15 text-amber-300': this.tier === 'balanced',
                    'border-emerald-500/40 bg-emerald-500/15 text-emerald-300': this.tier === 'safe',
                };
            },
            get adviceCardClass() {
                return {
                    'border-rose-500/35 bg-rose-950/20': this.tier === 'tight',
                    'border-amber-400/35 bg-amber-950/15': this.tier === 'balanced',
                    'border-emerald-500/35 bg-emerald-950/15': this.tier === 'safe',
                };
            },
            get advice() {
                const bal = this.netBalance;
                const daily7 = this.weeklyMaxPerDay;
                if (bal <= 0) {
                    return {
                        mode: 'Saldo Kosong',
                        headline: 'Masukkan sisa saldo m-Banking Anda untuk melihat estimasi bertahan & saran strategi 7 hari.',
                        split: [{ label: 'Makan Pokok', amount: 0 }, { label: 'Transport', amount: 0 }, { label: 'Cadangan', amount: 0 }],
                        tips: ['Cek saldo m-Banking lalu isi nominalnya di atas.'],
                    };
                }
                if (this.tier === 'tight') {
                    const makan = Math.floor(daily7 * 0.7);
                    const transport = Math.floor(daily7 * 0.2);
                    const buffer = Math.max(0, daily7 - makan - transport);
                    const tips = [
                        `Kunci makan hemat maksimal ${formatRupiah(makan)}/hari & tahan 100% wishlist selama 7 hari.`,
                        this.newJobsCount > 0 ? `Ada ${this.newJobsCount} proyek baru di Dashboard Freelance untuk kejar pemasukan cepat!` : 'Cek Dashboard Freelance untuk cari proyek cepat penambah saldo.',
                    ];
                    return {
                        mode: 'Mode Survival Ketat',
                        headline: `Saldo ${formatRupiah(bal)} pas-pasan untuk 7 hari jika pengeluaran ditekan maksimal ${formatRupiah(daily7)}/hari.`,
                        split: [{ label: 'Makan Pokok', amount: makan }, { label: 'Transport', amount: transport }, { label: 'Cadangan', amount: buffer }],
                        tips,
                    };
                }
                if (this.tier === 'balanced') {
                    const makan = Math.floor(daily7 * 0.6);
                    const jajan = Math.floor(daily7 * 0.25);
                    const tabungan = Math.max(0, daily7 - makan - jajan);
                    return {
                        mode: 'Mode Kontrol Seimbang',
                        headline: `Untuk tahan 1 minggu penuh, jaga pengeluaran maksimal ${formatRupiah(daily7)}/hari.`,
                        split: [{ label: 'Makan Harian', amount: makan }, { label: 'Transport/Kopi', amount: jajan }, { label: 'Cadangan', amount: tabungan }],
                        tips: [`Sisihkan ${formatRupiah(tabungan * 7)} di awal minggu untuk dana tak terduga.`],
                    };
                }
                const saveTarget = Math.floor(daily7 * 0.25);
                const spendCap = daily7 - saveTarget;
                const makan = Math.floor(spendCap * 0.65);
                const gayaHidup = Math.max(0, spendCap - makan);
                return {
                    mode: 'Mode Aman & Menabung',
                    headline: `Saldo ${formatRupiah(bal)} aman untuk 7 hari! Sisihkan ${formatRupiah(saveTarget * 7)} (25%) dan pakai maks ${formatRupiah(spendCap)}/hari.`,
                    split: [{ label: 'Makan & Harian', amount: makan }, { label: 'Hiburan/Kopi', amount: gayaHidup }, { label: 'Tabungan', amount: saveTarget }],
                    tips: [`Pindahkan ${formatRupiah(saveTarget * 7)} ke kantong terpisah agar tidak terpakai impulsif.`],
                };
            },
            runOutDate(days) {
                if (days <= 0) return 'hari ini';
                const target = new Date();
                target.setDate(target.getDate() + days);
                return target.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' });
            },
            formatRp(val) { return formatRupiah(val); },
            async saveBalance(syncAsBudget = false) {
                if (this.saving) return;
                this.saving = true;
                try {
                    const response = await fetch('{{ route('budget-cycles.mbanking') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: JSON.stringify({ mbanking_balance: Math.max(0, Number(this.balance || 0)), sync_as_budget: syncAsBudget }),
                    });
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.message || 'Gagal menyimpan saldo m-Banking.');
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: data.message, type: 'success' } }));
                    if (syncAsBudget) setTimeout(() => window.location.reload(), 700);
                } catch (e) {
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: e.message || 'Gagal menyimpan saldo.', type: 'error' } }));
                } finally {
                    this.saving = false;
                }
            }
        };
    }
</script>
@endsection
