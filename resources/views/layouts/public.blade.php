<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Request a website change') — {{ config('app.name') }}</title>
    @include('layouts.partials.head')
</head>
<body class="bg-gray-50 min-h-screen flex flex-col">
    <header class="bg-white border-b border-gray-200">
        @hasSection('minimal-header')
            {{-- Pages reached from a personal link in an email (approving,
                 training, replying). The person is here to do one thing, so
                 there is nothing to wander off to. --}}
            <div class="max-w-3xl mx-auto px-4 py-3 sm:py-4">
                <span class="block text-base sm:text-lg font-semibold tracking-tight text-gray-900">{{ config('app.name') }}</span>
            </div>
        @else
            {{-- One row on a phone: the strapline drops and the actions shorten. --}}
            <div class="max-w-3xl mx-auto px-4 py-3 sm:py-5 flex items-center justify-between gap-3 sm:gap-4">
                <a href="{{ route('wizard') }}" class="block min-w-0">
                    <span class="block text-base sm:text-xl font-semibold tracking-tight text-gray-900 truncate">{{ config('app.name') }}</span>
                    <span class="hidden sm:block mt-0.5 text-sm text-gray-500">Website change request tool</span>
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

    <footer class="border-t border-gray-200 bg-white">
        <div class="max-w-3xl mx-auto px-4 py-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-2 text-sm text-gray-500">
            <p>&copy; {{ date('Y') }} {{ config('app.name') }}</p>
            <p class="flex flex-wrap gap-x-5 gap-y-1">
                <a href="{{ route('suggestions') }}" class="hover:text-gray-900 underline underline-offset-2 decoration-gray-300 hover:decoration-gray-900">Content suggestions</a>
                <span>Powered by <a href="https://github.com/cinsekrap/wp-change-manager" target="_blank" class="hover:text-gray-900 underline underline-offset-2 decoration-gray-300 hover:decoration-gray-900">WP Change Manager</a></span>
            </p>
        </div>
    </footer>

    @yield('scripts')
</body>
</html>
