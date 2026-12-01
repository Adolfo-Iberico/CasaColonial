<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Casa Colonial, restaurante de tradición y cocina en Urubamba.">
    <meta name="theme-color" content="#09090b">
    <title>Casa Colonial | Restaurante en Urubamba</title>

    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh bg-zinc-950 text-zinc-100 antialiased">
    <a href="#main-content" class="sr-only fixed start-4 top-4 z-50 rounded-lg bg-white px-4 py-3 font-medium text-zinc-950 shadow-lg focus:not-sr-only">
        Saltar al contenido principal
    </a>

    <div class="relative isolate flex min-h-dvh flex-col overflow-hidden">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
            <div class="absolute -left-40 -top-40 size-[30rem] rounded-full bg-amber-500/10 blur-3xl"></div>
            <div class="absolute -bottom-48 -right-32 size-[34rem] rounded-full bg-emerald-500/10 blur-3xl"></div>
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_top,rgba(161,98,7,0.12),transparent_55%)]"></div>
        </div>

        <header class="mx-auto flex w-full max-w-7xl items-center justify-between gap-4 px-5 py-5 sm:px-8">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3 rounded-lg" aria-label="Casa Colonial, inicio">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-amber-300/20 bg-amber-400/10 text-amber-200">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5M5.5 9v11h13V9M9 20v-6h6v6M8 10h.01M16 10h.01" />
                    </svg>
                </span>
                <span class="truncate text-sm font-semibold tracking-wide text-white sm:text-base">Casa Colonial <span class="font-normal text-zinc-400">| Urubamba</span></span>
            </a>

            <a href="{{ route('login') }}" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg border border-zinc-700 bg-zinc-900/70 px-4 py-2 text-sm font-semibold text-zinc-100 transition hover:border-amber-300/50 hover:bg-zinc-800">
                Ingresar
            </a>
        </header>

        <main id="main-content" tabindex="-1" class="mx-auto flex w-full max-w-7xl flex-1 items-center px-5 py-12 sm:px-8 sm:py-16">
            <section aria-labelledby="welcome-title" class="grid w-full items-center gap-12 lg:grid-cols-[minmax(0,1.1fr)_minmax(20rem,0.9fr)] lg:gap-16">
                <div class="max-w-3xl">
                    <p class="inline-flex items-center gap-2 rounded-full border border-amber-300/20 bg-amber-300/[0.06] px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.18em] text-amber-200">
                        <span class="size-1.5 rounded-full bg-emerald-400" aria-hidden="true"></span>
                        Restaurante · Urubamba, Cusco
                    </p>

                    <h1 id="welcome-title" class="mt-6 text-5xl font-semibold tracking-tight text-white sm:text-6xl lg:text-7xl">
                        Casa <span class="text-amber-200">Colonial</span>
                    </h1>
                    <p class="mt-5 max-w-2xl text-lg leading-8 text-zinc-300 sm:text-xl">
                        Tradición y cocina en una casa colonial, con balcones de madera y un ambiente que celebra la historia y la gastronomía local.
                    </p>

                    <div class="mt-9 flex flex-col gap-4 sm:flex-row sm:items-center">
                        <a href="{{ route('login') }}" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-amber-300 px-6 py-3 text-sm font-bold text-zinc-950 transition hover:bg-amber-200">
                            Acceder al sistema
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6" />
                            </svg>
                        </a>
                        <p class="text-sm text-zinc-400">Acceso para el equipo de Casa Colonial</p>
                    </div>
                </div>

                <aside aria-label="Sobre Casa Colonial" class="relative mx-auto w-full max-w-md">
                    <div aria-hidden="true" class="absolute -inset-3 rounded-[2rem] bg-gradient-to-br from-amber-300/20 via-transparent to-emerald-400/10 blur-xl"></div>
                    <div class="relative overflow-hidden rounded-3xl border border-white/10 bg-zinc-900/80 p-7 shadow-2xl shadow-black/30 sm:p-9">
                        <div class="flex items-center gap-3">
                            <span class="flex size-10 items-center justify-center rounded-xl bg-emerald-400/10 text-emerald-300">
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z" />
                                </svg>
                            </span>
                            <p class="text-sm font-semibold uppercase tracking-[0.16em] text-emerald-200">Nuestra esencia</p>
                        </div>
                        <p class="mt-6 text-2xl font-medium leading-snug text-white">
                            Un espacio para disfrutar la cocina y la historia del Valle Sagrado.
                        </p>
                        <div class="mt-8 border-t border-white/10 pt-5">
                            <p class="text-sm leading-6 text-zinc-400">
                                Una experiencia acogedora, inspirada en la arquitectura colonial y en los sabores de nuestra tierra.
                            </p>
                        </div>
                    </div>
                </aside>
            </section>
        </main>

        <footer class="mx-auto w-full max-w-7xl px-5 pb-6 sm:px-8">
            <p class="border-t border-white/10 pt-5 text-xs text-zinc-500">
                &copy; {{ now()->year }} Casa Colonial · Urubamba
            </p>
        </footer>
    </div>
</body>
</html>
