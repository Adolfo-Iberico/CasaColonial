<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-neutral-100 antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <a href="#main-content" class="sr-only fixed start-4 top-4 z-50 rounded-lg bg-white px-4 py-3 font-medium text-zinc-950 shadow-lg focus:not-sr-only">
            {{ __('Saltar al contenido principal') }}
        </a>

        <div class="bg-muted flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-md flex-col gap-6">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium" wire:navigate>
                    <span class="flex h-9 w-9 items-center justify-center rounded-md">
                        <x-app-logo-icon class="size-9 fill-current text-black dark:text-white" />
                    </span>

                    <span class="sr-only">Casa Colonial | Urubamba</span>
                </a>

                <div class="flex flex-col gap-6">
                    <div class="rounded-xl border bg-white dark:bg-stone-950 dark:border-stone-800 text-stone-800 shadow-xs">
                        <main id="main-content" tabindex="-1" class="px-10 py-8">{{ $slot }}</main>
                    </div>
                </div>
            </div>
        </div>
        @fluxScripts
    </body>
</html>
