<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    @include('partials.localization')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ \App\Support\SiteText::translate(ucfirst($role)) }} {{ __('Dashboard - Werta') }}</title>
    <!-- Alpine.js for interactions like modals and dropdowns -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Chart.js for analytics charts -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
    <!-- Tailwind CSS via CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    @include('partials.tailwind-dashboard-config')
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=IM+Fell+English:ital@0;1&family=Great+Vibes&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <style>
        /* Shared with the public site: serif display headings and the warm card ring */
        .font-display { font-family: 'IM Fell English', serif; font-weight: 400; }
        .card-ring { box-shadow: 0 0 0 1px rgba(87, 75, 34, 0.35), 0 8px 32px rgba(44, 36, 22, 0.07); }
    </style>
    <script>
        // Werta chart defaults: brand palette (no teal), Lato, warm gridlines.
        window.WertaChartColors = ['#C4A840', '#7B6B35', '#2C2416', '#B5654A', '#8A9A5B', '#D9C78A', '#574B22'];
        window.wertaChart = function (id, config) {
            const el = document.getElementById(id);
            if (!el || !window.Chart) return null;
            Chart.defaults.font.family = "'Lato', sans-serif";
            Chart.defaults.color = '#6B6455';
            Chart.defaults.plugins.legend.labels.boxWidth = 12;
            Chart.defaults.plugins.legend.labels.boxHeight = 12;
            config.options = Object.assign({ maintainAspectRatio: false }, config.options || {});
            return new Chart(el, config);
        };
        window.wertaRm = v => 'RM ' + (v / 100).toLocaleString(undefined, { maximumFractionDigits: 0 });
    </script>
</head>
<body class="bg-cream text-dark font-[Lato,sans-serif] antialiased flex flex-col h-screen overflow-hidden" x-data="{ sidebarOpen: window.innerWidth >= 1024 }">
    {{-- DEV BYPASS: Warning banner for dev-bypassed sessions --}}
    @include('partials.dev-bypass-banner')

    <!-- Top Header -->
    <header class="bg-cream-light border-b border-gold/20 shadow-sm flex items-center justify-between px-4 sm:px-6 py-3 z-20 shrink-0 relative">
        <div class="flex items-center gap-4">
            <button @click="sidebarOpen = !sidebarOpen" aria-label="{{ __('Toggle navigation') }}" :aria-expanded="sidebarOpen.toString()" class="text-primary hover:bg-cream p-1.5 rounded-lg transition-colors focus:outline-none">
                <i class="bi bi-list text-2xl"></i>
            </button>
            <a href="/" class="flex items-center gap-2">
                <img src="{{ asset('images/Werta_Logo.png') }}" alt="{{ __('Werta Logo') }}" class="h-8 w-auto">
                <span class="flex items-baseline gap-px">
                    <span style="font-family: 'Great Vibes', cursive; font-size: 2.2rem; color: #C4A840; line-height: 1;">W</span>
                    <span style="font-family: 'Lato', sans-serif; font-size: 1.1rem; font-weight: 700; letter-spacing: 3px; color: #7B6B35;">ERTA</span>
                </span>
                <span class="ml-2 text-xs font-bold uppercase tracking-widest text-primary bg-gold/10 px-2 py-1 rounded-full hidden sm:inline">
                    {{ __(ucfirst($role).' Portal') }}
                </span>
            </a>
        </div>

        <!-- Profile Right -->
        <div class="relative" x-data="{ open: false }">
            <button @click="open = !open" @click.away="open = false" class="flex items-center gap-2 focus:outline-none hover:bg-cream px-3 py-1.5 rounded-lg transition-colors">
                <img src="https://ui-avatars.com/api/?name={{ ucfirst($role) }}&background=7B6B35&color=fff" alt="{{ __('Profile') }}" class="h-8 w-8 rounded-full border border-gold/30">
                <span class="font-semibold text-sm hidden sm:inline">{{ \App\Support\SiteText::translate(ucfirst($role)) }} {{ __('User') }}</span>
                <i class="bi bi-chevron-down text-xs text-primary"></i>
            </button>
            <div x-show="open" style="display: none;" class="absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg ring-1 ring-primary-dark/35 py-1 z-50" x-transition>
                <a href="{{ url('/' . $role . '/settings') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream hover:text-primary"><i class="bi bi-person mr-2"></i> {{ __('My Profile') }}</a>
                <div class="border-t border-gray-100 my-1"></div>
                <a href="{{ url('/' . $role . '/logout') }}" class="block px-4 py-2 text-sm text-red-600 hover:bg-red-50"><i class="bi bi-box-arrow-right mr-2"></i> {{ __('Logout') }}</a>
            </div>
        </div>
        @include('partials.language-picker')
    </header>

    <!-- Main Body with Sidebar -->
    <div class="relative flex flex-1 overflow-hidden">
        <aside :class="sidebarOpen ? '!translate-x-0' : 'lg:-ml-64'" class="absolute inset-y-0 left-0 z-30 -translate-x-full lg:relative lg:z-10 lg:translate-x-0 w-64 bg-white border-r border-gold/20 flex-shrink-0 flex flex-col h-full shadow-sidebar transition-all duration-300 ease-in-out">
            <nav class="flex-1 overflow-y-auto py-6 px-4 space-y-2">
                <div class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-4 px-3">{{ __('Main Menu') }}</div>

                <a href="{{ url('/' . $role . '/dashboard') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.dashboard') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-grid-1x2-fill text-lg"></i> {{ __('Overview') }}
                </a>

                @if($role === 'superadmin')
                <a href="{{ url('/superadmin/administrators') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs('superadmin.administrators') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-person-badge text-lg"></i> {{ __('Administrators') }}
                </a>
                @endif

                <a href="{{ url('/' . $role . '/counselor-approvals') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.counselor-approvals') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-patch-check text-lg"></i> {{ __('Counselor Approvals') }}
                </a>

                <a href="{{ url('/' . $role . '/user-management') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.user-management') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-people text-lg"></i> {{ __('User Management') }}
                </a>

                @php $pendingReviewerCount = \Illuminate\Support\Facades\Schema::hasTable('reviewers') ? \AdminDashboard\Models\Reviewer::where('status', 'pending')->count() : 0; @endphp
                <a href="{{ url('/' . $role . '/reviews') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.reviews') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-journal-check text-lg"></i> {{ __('Article Reviews') }}
                </a>

                <a href="{{ url('/' . $role . '/reviewers') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.reviewers') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-patch-check text-lg"></i> {{ __('Reviewers') }}
                    @if($pendingReviewerCount)<span class="ml-auto text-[10px] font-bold bg-gold text-dark rounded-full px-2 py-0.5">{{ $pendingReviewerCount }}</span>@endif
                </a>

                <a href="{{ url('/' . $role . '/analytics') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.analytics') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-bar-chart-line text-lg"></i> {{ __('Analytics') }}
                </a>

                <a href="{{ url('/' . $role . '/revenue') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.revenue') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-cash-stack text-lg"></i> {{ __('Revenue') }}
                </a>

                <a href="{{ url('/' . $role . '/money-flow') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.money-flow') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-diagram-3 text-lg"></i> {{ __('Money flow') }}
                </a>

                <a href="{{ url('/' . $role . '/content') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.content') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-file-earmark-text text-lg"></i> {{ __('Content') }}
                </a>

                <a href="{{ url('/' . $role . '/settings') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition-colors {{ request()->routeIs($role . '.settings') ? 'bg-gold/10 text-primary font-semibold' : 'text-gray-600 hover:bg-gray-50 hover:text-primary' }}">
                    <i class="bi bi-gear text-lg"></i> {{ __('Settings') }}
                </a>
            </nav>
        </aside>

        <div x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false" style="display: none;" class="absolute inset-0 z-20 bg-dark/40 lg:hidden"></div>

        <!-- Main Content Area -->
        <main class="flex-1 overflow-y-auto bg-cream p-6 lg:p-8 flex flex-col justify-between">
            <div>
                @yield('content')
            </div>

            @include('partials.dashboard-footer')
        </main>
    </div>

    @yield('scripts')
</body>
</html>
