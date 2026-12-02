<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Request a website change') — {{ config('app.name') }}</title>
    @include('layouts.partials.head')
</head>
<body class="min-h-screen flex flex-col">
    <header class="border-b border-line bg-white/80 backdrop-blur">
        @hasSection('minimal-header')
            {{-- Pages reached from a personal link in an email (approving,
                 training, replying). The person is here to do one thing, so
                 there is nothing to wander off to. --}}
            <div class="max-w-3xl mx-auto px-4 py-3 sm:py-4">
                <span class="flex items-center gap-2.5 text-[15px] font-[650] tracking-[-0.01em] text-ink"><span class="grid size-7 shrink-0 place-items-center rounded-lg text-white" style="background: linear-gradient(140deg, #14b8a6, #0f766e); box-shadow: inset 0 -2px 0 rgb(0 0 0 / 0.12)" aria-hidden="true"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></span>{{ config('app.name') }}</span>
            </div>
        @else
            {{-- One row on a phone: the strapline drops and the actions shorten. --}}
            <div class="max-w-3xl mx-auto px-4 py-3 sm:py-4 flex items-center justify-between gap-3 sm:gap-4">
                <a href="{{ route('wizard') }}" class="flex min-w-0 items-center gap-2.5">
                    <span class="grid size-7 shrink-0 place-items-center rounded-lg text-white" style="background: linear-gradient(140deg, #14b8a6, #0f766e); box-shadow: inset 0 -2px 0 rgb(0 0 0 / 0.12)" aria-hidden="true"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></span>
                    <span class="min-w-0">
                        <span class="block truncate text-[15px] font-[650] tracking-[-0.01em] text-ink">{{ config('app.name') }}</span>
                        <span class="hidden sm:block text-xs text-ink-3">Website change request tool</span>
                    </span>
                </a>
                <nav class="flex items-center gap-1.5 sm:gap-2 shrink-0" aria-label="Main">
                    <a href="{{ route('wizard') }}" class="btn btn-primary px-3 sm:px-4"><span class="sm:hidden">New request</span><span class="hidden sm:inline">Submit a request</span></a>
                    <a href="{{ route('tracking') }}" class="btn btn-secondary px-3 sm:px-4"><span class="sm:hidden">Track</span><span class="hidden sm:inline">Track a request</span></a>
                    <a href="{{ route(auth()->check() ? 'admin.dashboard' : 'login') }}" class="btn btn-quiet px-1 sm:px-2">{{ auth()->check() ? 'Admin' : 'Sign in' }}</a>
                </nav>
            </div>
        @endif
    </header>

    <main class="flex-1 w-full max-w-3xl mx-auto py-8 px-4">
        @yield('content')
    </main>

    <footer>
        <div class="max-w-3xl mx-auto px-4 py-8 flex flex-wrap items-center justify-between gap-x-6 gap-y-2 text-sm text-ink-3">
            <p>&copy; {{ date('Y') }} {{ config('app.name') }}</p>
            <p class="flex flex-wrap gap-x-5 gap-y-1">
                <a href="{{ route('suggestions') }}" class="hover:text-ink underline underline-offset-2 decoration-line hover:decoration-ink">Content suggestions</a>
                <span>Powered by <a href="https://github.com/cinsekrap/wp-change-manager" target="_blank" class="hover:text-ink underline underline-offset-2 decoration-line hover:decoration-ink">WP Change Manager</a></span>
            </p>
        </div>
    </footer>

    @yield('scripts')
</body>
</html>
