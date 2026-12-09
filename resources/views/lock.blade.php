@extends('layouts.app')

@section('content')
@if ($errors->any())
<script>
    try {
        window.sessionStorage.removeItem('hustleos_tab_unlocked');
    } catch (_) {}
</script>
@endif

<x-hustle-boot target-label="ENTERING LOCK SCREEN" :force-skip="$errors->any()" />

<div
    x-data="{
        pin: '',
        busy: false,
        error: @js($errors->first('pin') ?? ''),
        append(digit) {
            if (this.busy || this.pin.length >= 6) return;
            this.error = '';
            this.pin += String(digit);
        },
        backspace() {
            if (this.busy) return;
            this.error = '';
            this.pin = this.pin.slice(0, -1);
        },
        clear() {
            if (this.busy) return;
            this.error = '';
            this.pin = '';
        },
        submitPin() {
            if (this.busy || this.pin.length < 4) {
                if (this.pin.length < 4) {
                    this.error = 'Masukkan minimal 4 digit PIN.';
                }
                return;
            }
            this.busy = true;
            try {
                window.sessionStorage.setItem('hustleos_tab_unlocked', '1');
                window.sessionStorage.setItem('hustleos_boot_v4', '1');
            } catch (_) {}
            this.$refs.pinForm.submit();
        }
    }"
    @keydown.window="
        if (/^[0-9]$/.test($event.key)) { append($event.key); }
        else if ($event.key === 'Backspace') { $event.preventDefault(); backspace(); }
        else if ($event.key === 'Enter') { $event.preventDefault(); submitPin(); }
    "
    class="hustle-app-shell relative flex min-h-screen items-center justify-center boot-dot-matrix p-4 font-sans"
>
    <div
        data-motion-reveal
        data-framer-tilt
        data-tilt-max="1.8"
        class="framer-card relative z-10 w-full max-w-sm rounded-3xl border border-slate-700/60 bg-[#0e1521]/92 p-6 sm:p-7 text-center shadow-2xl backdrop-blur-xl space-y-5"
    >
        <div class="mx-auto flex flex-col items-center gap-2.5">
            <x-hustle-logo variant="icon" sizeClass="h-16 w-16" class="shadow-xl shadow-teal-950/50 transition-transform duration-300 ease-[cubic-bezier(0.34,1.56,0.64,1)] hover:scale-110 hover:-rotate-2" />
            <x-hustle-logo variant="wordmark" class="text-lg tracking-tight" />
        </div>

        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-white">Workspace Terkunci</h1>
            <p class="mt-1 text-xs text-slate-400">Masukkan PIN 4–6 digit untuk membuka data keuangan, WhatsApp, dan freelance Anda.</p>
        </div>

        {{-- PIN Dot Indicators --}}
        <div class="flex items-center justify-center gap-2.5 py-2">
            <template x-for="slot in 6" :key="slot">
                <span
                    :class="pin.length >= slot
                        ? 'scale-110 border-teal-400 bg-teal-400 shadow-[0_0_12px_rgba(45,212,191,0.8)]'
                        : 'border-slate-700 bg-[#101722]'"
                    class="h-3.5 w-3.5 rounded-full border-2 transition-all duration-150"
                ></span>
            </template>
        </div>

        <p x-cloak x-show="error" class="rounded-xl border border-rose-500/35 bg-rose-500/10 px-3 py-2 text-xs font-medium text-rose-300" x-text="error"></p>

        <form x-ref="pinForm" method="POST" action="{{ route('lock.unlock') }}" @submit.prevent="submitPin()">
            @csrf
            <input type="hidden" name="pin" :value="pin">

            {{-- Touch & Click Keypad --}}
            <div class="grid grid-cols-3 gap-2.5 text-base font-bold">
                <template x-for="num in [1,2,3,4,5,6,7,8,9]" :key="num">
                    <button
                        type="button"
                        @click="append(num)"
                        class="btn-framer h-12 rounded-2xl border border-slate-700/70 bg-[#101722]/90 text-white hover:border-teal-400/55 hover:bg-slate-800 cursor-pointer"
                        x-text="num"
                    ></button>
                </template>
                <button
                    type="button"
                    @click="clear()"
                    aria-label="Hapus semua"
                    class="btn-framer h-12 rounded-2xl border border-slate-800 bg-[#101722]/60 text-xs font-semibold text-slate-400 hover:text-white cursor-pointer"
                >
                    Clear
                </button>
                <button
                    type="button"
                    @click="append(0)"
                    class="btn-framer h-12 rounded-2xl border border-slate-700/70 bg-[#101722]/90 text-white hover:border-teal-400/55 hover:bg-slate-800 cursor-pointer"
                >
                    0
                </button>
                <button
                    type="button"
                    @click="backspace()"
                    aria-label="Hapus digit"
                    class="btn-framer h-12 rounded-2xl border border-slate-800 bg-[#101722]/60 text-sm text-slate-300 hover:text-white cursor-pointer"
                >
                    <i class="fa-solid fa-delete-left"></i>
                </button>
            </div>

            <button
                type="submit"
                :disabled="busy || pin.length < 4"
                class="btn-framer btn-sheen mt-4 inline-flex w-full items-center justify-center gap-2 rounded-full bg-white py-3 text-sm font-bold text-slate-950 shadow-lg hover:bg-slate-100 disabled:opacity-50 cursor-pointer"
            >
                <i class="fa-solid fa-unlock-keyhole text-xs"></i>
                <span x-text="busy ? 'Membuka...' : 'Buka Workspace'"></span>
            </button>
        </form>
    </div>
</div>
@endsection
