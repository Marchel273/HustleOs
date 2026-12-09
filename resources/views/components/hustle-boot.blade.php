@props([
    'targetLabel' => 'ENTERING WORKSPACE',
    'forceSkip' => false,
    'requiresLock' => false,
    'lockEndpoint' => null,
    'lockScreenUrl' => null,
])

@if (! $forceSkip)
<script>
    (function () {
        try {
            var params = new URLSearchParams(window.location.search);
            var forceReplay = params.get('boot') === '1';
            var forceSkip = params.get('noboot') === '1';
            var requiresLock = @js((bool) $requiresLock);
            var tabUnlocked = window.sessionStorage.getItem('hustleos_tab_unlocked') === '1';
            var alreadyBooted = window.sessionStorage.getItem('hustleos_boot_v4') === '1';

            if (requiresLock && !tabUnlocked) {
                window.__hustleRequiresLockAfterBoot = true;
                window.__hustleShouldBoot = true;
                document.documentElement.classList.add('hustle-booting');
                return;
            }

            if (!forceSkip && (forceReplay || !alreadyBooted)) {
                window.__hustleShouldBoot = true;
                document.documentElement.classList.add('hustle-booting');
            }
        } catch (_) {}
    })();
</script>

<div
    x-data="{
        active: Boolean(window.__hustleShouldBoot),
        leaving: false,
        stage: 1,
        progress: 15,
        stageLabel: 'MATRIX IGNITION',
        requiresLockRedirect: Boolean(window.__hustleRequiresLockAfterBoot),
        targetLabel: window.__hustleRequiresLockAfterBoot ? 'ENTERING LOCK SCREEN' : @js($targetLabel),
        lockEndpoint: @js($lockEndpoint ?? route('security.lock')),
        lockScreenUrl: @js($lockScreenUrl ?? route('lock.show')),
        timers: [],
        init() {
            if (!this.active) {
                document.documentElement.classList.remove('hustle-booting', 'hustle-boot-portal');
                return;
            }
            // Tahap 2: Wordmark Flow (0.7s - 1.4s)
            this.timers.push(setTimeout(() => {
                this.stage = 2;
                this.progress = 52;
                this.stageLabel = 'WORDMARK FLOW';
            }, 700));
            // Tahap 3: Sparkle Lock (1.5s - 2.2s)
            this.timers.push(setTimeout(() => {
                this.stage = 3;
                this.progress = 85;
                this.stageLabel = 'BRAND REVEAL';
            }, 1500));
            // Tahap 4: Portal Transition (2.3s - 3.0s)
            this.timers.push(setTimeout(() => {
                this.stage = 4;
                this.progress = 100;
                this.stageLabel = this.targetLabel;
                if (!this.requiresLockRedirect) {
                    document.documentElement.classList.add('hustle-boot-portal');
                }
            }, 2300));
            this.timers.push(setTimeout(() => {
                this.dismiss();
            }, 2680));
        },
        async dismiss() {
            if (!this.active || this.leaving) return;
            this.timers.forEach(t => clearTimeout(t));
            this.timers = [];
            this.leaving = true;

            try {
                window.sessionStorage.setItem('hustleos_boot_v4', '1');
            } catch (_) {}

            if (this.requiresLockRedirect) {
                try {
                    const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                    await fetch(this.lockEndpoint, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                        },
                    });
                } catch (_) {}
                window.location.replace(this.lockScreenUrl + '?noboot=1');
                return;
            }

            document.documentElement.classList.add('hustle-boot-portal');
            setTimeout(() => {
                this.active = false;
                document.documentElement.classList.remove('hustle-booting', 'hustle-boot-portal');
                window.dispatchEvent(new CustomEvent('hustle:boot-complete'));
            }, 340);
        }
    }"
    x-show="active"
    x-cloak
    @keydown.window.escape="dismiss()"
    :class="leaving ? 'opacity-0 scale-[1.04] pointer-events-none' : 'opacity-100 scale-100'"
    class="hustle-boot-overlay fixed inset-0 z-[9999] flex flex-col items-center justify-center overflow-hidden font-sans px-6 transition-all duration-350 ease-out"
    aria-label="HustleOS Intro"
>
    {{-- Stage 4 Aurora Backdrop & Base Obsidian Surface --}}
    <div
        aria-hidden="true"
        :style="stage >= 4 && !requiresLockRedirect ? 'background-color: rgba(6, 9, 14, 0.48); backdrop-filter: blur(8px);' : 'background-color: #06090E;'"
        class="pointer-events-none absolute inset-0 transition-all duration-700"
    >
        {{-- Dua Sumber Cahaya Buram Besar (blur-[120px]) Di Balik Halftone Dot-Matrix --}}
        <div
            class="boot-center-aura absolute left-1/2 top-1/2 h-80 w-80 sm:h-[28rem] sm:w-[28rem] rounded-full bg-gradient-to-tr from-[#10B981]/55 via-[#2DD4BF]/45 to-cyan-400/20 blur-[120px]"
        ></div>
        <div
            class="boot-diagonal-spotlight absolute left-1/2 top-1/2 -ml-44 -mt-44 h-80 w-[34rem] rounded-full bg-[#E2E8F0]/35 blur-[120px]"
        ></div>
    </div>

    {{-- Lapisan Halftone Dot-Matrix Grid (6px x 6px, 1px dots rgba(255,255,255,0.22)) --}}
    <div
        aria-hidden="true"
        :class="stage >= 4 && !requiresLockRedirect ? 'opacity-0 scale-105' : 'opacity-100 scale-100'"
        class="boot-dot-matrix pointer-events-none absolute inset-0 transition-all duration-700 ease-out"
        style="background-color: transparent;"
    ></div>

    {{-- Top Telemetry Bar & Skip Control --}}
    <div class="pointer-events-none absolute inset-x-0 top-0 z-30 flex items-center justify-between px-6 py-5 sm:px-10 text-[11px] font-mono tracking-widest text-slate-300">
        <div class="flex items-center gap-2">
            <span class="h-2 w-2 rounded-full bg-[#2DD4BF] shadow-[0_0_10px_rgba(45,212,191,0.9)] animate-pulse"></span>
            <span class="font-semibold text-slate-200" x-text="'0' + stage + ' // ' + stageLabel"></span>
        </div>
        <button
            type="button"
            @click="dismiss()"
            class="pointer-events-auto inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-slate-900/80 px-3 py-1 text-[10px] font-sans font-semibold tracking-normal text-slate-200 hover:border-[#2DD4BF]/50 hover:text-white transition cursor-pointer"
        >
            <span x-text="requiresLockRedirect ? 'Lanjut Lock' : 'Lewati Intro'"></span>
            <i class="fa-solid fa-forward-step text-[9px] text-[#34D399]"></i>
        </button>
    </div>

    {{-- Subtle Technical Frame Reticles --}}
    <div aria-hidden="true" class="pointer-events-none absolute inset-4 sm:inset-7 border border-white/5 rounded-3xl z-10">
        <span class="absolute -left-px -top-px h-4 w-4 border-l-2 border-t-2 border-[#2DD4BF]/55 rounded-tl-xl"></span>
        <span class="absolute -right-px -top-px h-4 w-4 border-r-2 border-t-2 border-[#2DD4BF]/55 rounded-tr-xl"></span>
        <span class="absolute -bottom-px -left-px h-4 w-4 border-b-2 border-l-2 border-slate-500/45 rounded-bl-xl"></span>
        <span class="absolute -bottom-px -right-px h-4 w-4 border-b-2 border-r-2 border-[#34D399]/55 rounded-br-xl"></span>
    </div>

    {{-- Center Sequence Stage (Vertical Stack: Zero Overlap Between Squircle Icon & Wordmark) --}}
    <div class="relative z-20 flex flex-col items-center justify-center text-center max-w-xl w-full">
        {{-- Tahap 1+: Squircle App Icon Positioned Cleanly Above Wordmark --}}
        <div
            :class="stage >= 2 ? 'scale-95 translate-y-0 opacity-100' : 'scale-105 translate-y-4 opacity-100'"
            class="relative mb-5 flex items-center justify-center transition-all duration-500 ease-out"
        >
            <x-hustle-logo
                variant="icon"
                :animated="true"
                sizeClass="h-20 w-20 sm:h-24 sm:w-24"
                class="shadow-[0_14px_45px_-12px_rgba(45,212,191,0.45)]"
            />
            {{-- Micro Light Particles Streaking Left -> Right During Ignition --}}
            <span class="boot-particle absolute left-0 top-1/2 h-1.5 w-1.5 rounded-full bg-[#ECFEFF] shadow-[0_0_12px_#2DD4BF]" style="--p-delay: 0.06s;"></span>
            <span class="boot-particle absolute left-4 top-2/3 h-1 w-1 rounded-full bg-[#2DD4BF] shadow-[0_0_10px_#10B981]" style="--p-delay: 0.16s;"></span>
            <span class="boot-particle absolute left-8 top-1/3 h-1 w-1 rounded-full bg-white shadow-[0_0_10px_#E2E8F0]" style="--p-delay: 0.24s;"></span>
        </div>

        {{-- Tahap 2 - 4: Wordmark Flow + Orbit Ribbon + Sparkle Lock Directly Below Icon --}}
        <div class="relative flex flex-col items-center">
            <div
                class="boot-wordmark-clip relative px-4 py-1.5"
                :style="stage >= 2 ? 'clip-path: inset(-24% -16% -24% -10%); opacity: 1;' : 'clip-path: inset(-24% 100% -24% -10%); opacity: 0;'"
            >
                <x-hustle-logo
                    variant="wordmark"
                    :animated="true"
                    class="text-4xl sm:text-5xl md:text-6xl transition-all duration-500"
                    ::class="stage >= 3 ? 'drop-shadow-[0_4px_16px_rgba(45,212,191,0.18)]' : 'drop-shadow-[0_0_28px_rgba(45,212,191,0.58)]'"
                />

                {{-- Glowing Cyan-Emerald Ribbon Sweeping Underneath & Looping Letter "O" --}}
                <svg
                    x-show="stage >= 2"
                    class="pointer-events-none absolute -bottom-3 -left-2 h-12 w-[108%] overflow-visible"
                    viewBox="0 0 360 64"
                    fill="none"
                    xmlns="http://www.w3.org/2000/svg"
                    aria-hidden="true"
                >
                    <defs>
                        <linearGradient id="boot-orbit-grad" x1="0%" y1="50%" x2="100%" y2="20%">
                            <stop offset="0%" stop-color="#94A3B8" stop-opacity="0.2" />
                            <stop offset="45%" stop-color="#2DD4BF" />
                            <stop offset="80%" stop-color="#34D399" />
                            <stop offset="100%" stop-color="#ECFEFF" />
                        </linearGradient>
                    </defs>
                    <path
                        d="M12 46 C 95 54, 195 50, 255 34 C 282 26, 294 8, 272 6 C 248 4, 240 28, 266 38 C 292 48, 325 36, 348 16"
                        stroke="url(#boot-orbit-grad)"
                        stroke-width="3.2"
                        stroke-linecap="round"
                        class="boot-orbit-ribbon"
                    />
                </svg>
            </div>

            <p
                :class="stage >= 2 ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-2'"
                class="mt-5 text-xs sm:text-sm font-medium tracking-wide text-slate-400 transition-all duration-500 delay-200"
            >
                Personal Finance, WhatsApp &amp; Freelance Command Hub
            </p>
        </div>
    </div>

    {{-- Bottom Telemetry Progress Readout --}}
    <div class="pointer-events-none absolute inset-x-0 bottom-7 z-30 mx-auto w-full max-w-sm px-6 space-y-2">
        <div class="h-1 w-full overflow-hidden rounded-full bg-slate-800/80">
            <div
                class="h-full rounded-full bg-gradient-to-r from-slate-200 via-[#2DD4BF] to-[#34D399] shadow-[0_0_12px_rgba(45,212,191,0.75)] transition-all duration-500 ease-out"
                :style="'width: ' + progress + '%'"
            ></div>
        </div>
        <div class="flex items-center justify-between font-mono text-[10px] tracking-widest text-slate-300">
            <span x-text="progress + '% // ' + stageLabel"></span>
            <span class="text-slate-400">REV. 2.0</span>
        </div>
    </div>
</div>
@endif
