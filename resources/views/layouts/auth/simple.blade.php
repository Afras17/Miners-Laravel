<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="relative min-h-screen bg-canvas text-zinc-900 antialiased dark:text-zinc-100">
        <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[36rem] mm-glow"></div>
        <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[36rem] mm-grid opacity-60"></div>

        <div class="flex min-h-svh flex-col items-center justify-center gap-8 p-6 md:p-10">
            <a href="{{ route('home') }}" class="flex flex-col items-center gap-3 rounded-lg font-medium" wire:navigate>
                <span class="flex size-11 items-center justify-center rounded-xl bg-linear-to-b from-accent to-[#3f3fb0] shadow-[inset_0_1px_0_rgb(255_255_255/0.25),0_8px_24px_-6px_var(--color-glow)]">
                    <x-app-logo-icon class="size-6 fill-current text-white" />
                </span>
                <span class="text-sm font-semibold tracking-tight text-zinc-700 dark:text-zinc-300">{{ config('app.name', 'Laravel') }}</span>
            </a>

            <div class="mm-card mm-glass w-full max-w-[400px] rounded-xl p-6 shadow-(--shadow-pop) sm:p-8">
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts(['nonce' => Vite::cspNonce()])
    </body>
</html>
