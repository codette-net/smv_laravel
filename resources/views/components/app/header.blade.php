@props(['darkAtTop' => false])

@php
    $navigation = [
        ['label' => 'Home', 'icon' => 'house', 'route' => 'home', 'active' => ['home']],
        ['label' => 'Vacatures', 'icon' => 'briefcase-business', 'route' => 'vacancies.index', 'active' => ['vacancies.*']],
        ['label' => 'Bedrijven', 'icon' => 'building-2', 'route' => 'companies.index', 'active' => ['companies.*', 'bedrijven.*']],
        ['label' => 'Blog', 'icon' => 'newspaper', 'route' => 'blog.index', 'active' => ['blog.*']],
        ['label' => 'Adverteren', 'icon' => 'megaphone', 'route' => 'advertising', 'active' => ['advertising', 'vacancy-placement.*']],
    ];
    $loginRoute = 'login';
    $user = auth()->user();
    $canAccessDashboard = $user?->canAccessPanel(\Filament\Facades\Filament::getPanel('dashboard')) ?? false;
@endphp

<header class="z-50 transition-[top] duration-200 motion-reduce:transition-none" x-data="{ stuck: false }" x-init="new IntersectionObserver(([entry]) => stuck = ! entry.isIntersecting, { threshold: 0 }).observe(document.getElementById('public-nav-sentinel'))" :class="stuck ? 'fixed inset-x-0 top-2 md:top-4' : 'absolute inset-x-0 top-0'">
    <div class="mx-auto transition-[max-width,padding] duration-200 motion-reduce:transition-none" :class="stuck ? 'max-w-6xl px-4 sm:px-6' : 'max-w-7xl px-4 sm:px-6'">
        <div
            class="relative flex min-h-16 items-center justify-between gap-2 rounded-b-2xl border border-t-0 border-blue-100 bg-white/95 px-3 py-2 shadow-sm shadow-blue-950/5 backdrop-blur transition-[border-radius,box-shadow] duration-200 motion-reduce:transition-none lg:grid lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]"
            :class="stuck ? 'rounded-2xl border-t shadow-md shadow-blue-950/10' : ''">

            <!-- Site branding -->
            <div class="flex min-w-0 shrink items-center lg:justify-self-start">
                <!-- Logo -->
                <a class="inline-flex max-w-[10.5rem] shrink-0 rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600 sm:max-w-[12.5rem] lg:max-w-[14rem]" href="{{ route('home') }}" aria-label="Sales en Marketing Vacatures, home">
                    <img class="block h-auto max-h-9 w-auto max-w-full object-contain" src="{{ asset('images/smv-logo.svg') }}"
                         width="320" height="64" alt="Sales en Marketing Vacatures">
                </a>
            </div>

            <!-- Desktop navigation -->
            <nav class="hidden min-w-0 lg:block lg:justify-self-center"
                 aria-label="Hoofdnavigatie"
                 data-public-main-navigation>

                <ul class="flex items-center justify-center gap-1 text-sm xl:gap-3">
                    @foreach ($navigation as $item)
                        @php
                            $isCurrent = request()->routeIs(...$item['active']);
                        @endphp

                        <li>
                            <a
                                href="{{ route($item['route']) }}"
                                @class([
                                    'flex items-center gap-1.5 border-b-2 px-2 py-2 font-medium transition
                                     focus-visible:outline-2 focus-visible:outline-offset-2
                                     focus-visible:outline-blue-600',

                                    'border-blue-700 font-extrabold text-blue-800' => $isCurrent,

                                    'border-transparent text-slate-700 hover:border-blue-600 hover:text-blue-700' => ! $isCurrent,
                                ])
                                @if ($isCurrent) aria-current="page" @endif
                            >
                                <x-ui.icon :name="$item['icon']" />
                                {{ $item['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
            <div class="relative ml-2 hidden shrink-0 justify-end lg:flex lg:justify-self-end" x-data="{ open: false }" data-public-account-control>
                    <button x-ref="accountTrigger" class="flex max-w-44 items-center justify-end truncate rounded-lg px-2 py-2 transition hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" type="button" aria-controls="account-menu" aria-haspopup="true" :aria-expanded="open" x-on:click.prevent="open = ! open">
                        <span class="mr-2 flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-blue-200 bg-blue-50 text-blue-700">
                            <x-ui.icon name="user-round" />
                        </span>
                        <span class="truncate text-sm font-medium text-slate-700">{{ auth()->user()?->name ?? 'Account' }}</span>
                        <svg class="ml-1 h-3 w-3 shrink-0 fill-current text-slate-400" viewBox="0 0 12 12" aria-hidden="true"><path d="M5.9 11.4.5 6l1.4-1.4 4 4 4-4L11.3 6z" /></svg>
                    </button>
                    <div class="origin-top-right z-50 absolute top-full right-0 min-w-60 bg-white border border-gray-200 py-1.5 rounded-lg shadow-lg overflow-hidden mt-1" id="account-menu" x-cloak x-show="open" x-on:click.outside="if (! $refs.accountTrigger.contains($event.target)) open = false" x-on:keydown.escape.window="if (open) { open = false; $nextTick(() => $refs.accountTrigger.focus()) }" x-transition:enter="transition ease-out duration-200 transform" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-out duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
                        @auth
                            <div class="border-b border-gray-200 px-3 py-2">
                                <p class="truncate text-sm font-medium text-gray-800">{{ auth()->user()->name }}</p>
                                <p class="truncate text-xs text-gray-500">{{ auth()->user()->email }}</p>
                            </div>
                            <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('account.index') }}" x-on:click="open = false" x-on:focus="open = true"><x-ui.icon name="user-round" />Mijn account</a>
                            <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('account.profile.edit') }}" x-on:click="open = false" x-on:focus="open = true"><x-ui.icon name="user-round" />Profielinstellingen</a>
                            <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('account.applications') }}" x-on:click="open = false"><x-ui.icon name="file-text" />Mijn sollicitaties</a>
                            <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('account.orders.index') }}" x-on:click="open = false"><x-ui.icon name="shopping-bag" />Mijn bestellingen</a>
                            <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('account.placements') }}" x-on:click="open = false"><x-ui.icon name="coins" />Mijn credits</a>
                            <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('account.saved-vacancies') }}" x-on:click="open = false"><x-ui.icon name="bookmark" />Bewaarde vacatures</a>
                            <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('account.saved-companies') }}" x-on:click="open = false"><x-ui.icon name="building-2" />Bewaarde bedrijven</a>
                            @if ($canAccessDashboard)
                            <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('filament.dashboard.pages.dashboard') }}" x-on:click="open = false" x-on:focus="open = true"><x-ui.icon name="layout-dashboard" />Dashboard</a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}" x-data="{ submitting: false }" x-on:submit="if (submitting) { $event.preventDefault() } else { submitting = true }">@csrf<button class="flex items-center gap-2 font-medium text-sm text-gray-600 hover:text-gray-800 w-full py-1.5 px-3 text-left hover:bg-gray-50 disabled:cursor-wait disabled:opacity-60" type="submit" x-bind:disabled="submitting"><x-ui.icon name="log-out" />Uitloggen</button></form>
                        @else
                            <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route($loginRoute) }}" x-on:click="open = false" x-on:focus="open = true"><x-ui.icon name="log-in" />Inloggen</a>
                            @if (Route::has('register'))
                                <a class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('register') }}" x-on:click="open = false" x-on:focus="open = true"><x-ui.icon name="user-round-plus" />Account aanmaken</a>
                            @endif
                        @endauth
                    </div>
            </div>



            <!-- Mobile menu -->
            <div class="flex shrink-0 lg:hidden" x-data="{ expanded: false }">

                <!-- Hamburger button -->
                <button
                    class="group inline-flex h-10 w-10 items-center justify-center rounded-lg text-slate-800 transition hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                    type="button"
                    x-ref="menuTrigger"
                    aria-controls="mobile-nav" :aria-expanded="expanded" @click.stop="expanded = !expanded">
                    <span class="sr-only">Menu</span>
                    <svg class="w-4 h-4 fill-current stroke-current pointer-events-none" viewBox="0 0 16 16"
                         xmlns="http://www.w3.org/2000/svg">
                        <rect
                            class="origin-center transition-all duration-300 ease-[cubic-bezier(.5,.85,.25,1.1)] -translate-y-[5px] translate-x-[7px] group-aria-expanded:rotate-[315deg] group-aria-expanded:translate-y-0 group-aria-expanded:translate-x-0"
                            y="7" width="9" height="2" rx="1"></rect>
                        <rect
                            class="origin-center group-aria-expanded:rotate-45 transition-all duration-300 ease-[cubic-bezier(.5,.85,.25,1.8)]"
                            y="7" width="16" height="2" rx="1"></rect>
                        <rect
                            class="origin-center transition-all duration-300 ease-[cubic-bezier(.5,.85,.25,1.1)] translate-y-[5px] group-aria-expanded:rotate-[135deg] group-aria-expanded:translate-y-0"
                            y="7" width="9" height="2" rx="1"></rect>
                    </svg>
                </button>

                <!-- Mobile navigation -->
                <nav
                    id="mobile-nav"
                    aria-label="Mobiele hoofdnavigatie"
                    class="fixed inset-x-4 top-20 z-60 max-h-[calc(100vh-6rem)] overflow-y-auto rounded-xl border border-blue-100 bg-white p-1 shadow-lg shadow-blue-950/10"
                    @click.outside="expanded = false"
                    @keydown.escape.window="if (expanded) { expanded = false; $nextTick(() => $refs.menuTrigger.focus()) }"
                    x-show="expanded"
                    x-transition:enter="transition ease-out duration-200 transform"
                    x-transition:enter-start="opacity-0 -translate-y-2"
                    x-transition:enter-end="opacity-100 scale-100"
                    x-transition:leave="transition ease-out duration-200"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    x-cloak
                >

                    <ul class="text-sm p-2">
                        @foreach ($navigation as $item)
                            @php($isCurrent = request()->routeIs(...$item['active']))
                            <li><a @class([
                                'flex items-center gap-2 border-b-2 border-transparent px-2 py-1.5 text-slate-700 hover:border-blue-600 hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                                'border-blue-700 font-semibold text-blue-800' => $isCurrent,
                            ]) href="{{ route($item['route']) }}" @if ($isCurrent) aria-current="page" @endif @click="expanded = false"><x-ui.icon :name="$item['icon']" />{{ $item['label'] }}</a></li>
                        @endforeach
                        <li class="mt-2 border-t border-gray-100 pt-2">
                            @auth
                                <p class="px-2 py-1.5 text-xs font-medium text-gray-500">{{ auth()->user()->name }}</p>
                                <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route('account.index') }}"><x-ui.icon name="user-round" />Mijn account</a>
                                <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route('account.profile.edit') }}"><x-ui.icon name="user-round" />Profielinstellingen</a>
                                <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route('account.applications') }}"><x-ui.icon name="file-text" />Mijn sollicitaties</a>
                                <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route('account.orders.index') }}"><x-ui.icon name="shopping-bag" />Mijn bestellingen</a>
                                <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route('account.placements') }}"><x-ui.icon name="coins" />Mijn credits</a>
                                <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route('account.saved-vacancies') }}"><x-ui.icon name="bookmark" />Bewaarde vacatures</a>
                                <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route('account.saved-companies') }}"><x-ui.icon name="building-2" />Bewaarde bedrijven</a>
                                @if ($canAccessDashboard)
                                    <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route('filament.dashboard.pages.dashboard') }}"><x-ui.icon name="layout-dashboard" />Dashboard</a>
                                @endif
                                <form method="POST" action="{{ route('logout') }}" x-data="{ submitting: false }" x-on:submit="if (submitting) { $event.preventDefault() } else { submitting = true }">@csrf<button class="flex items-center gap-2 w-full rounded-lg px-2 py-1.5 text-left text-gray-700 hover:bg-gray-100 disabled:cursor-wait disabled:opacity-60" type="submit" x-bind:disabled="submitting"><x-ui.icon name="log-out" />Uitloggen</button></form>
                            @else
                                <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route($loginRoute) }}"><x-ui.icon name="log-in" />Inloggen</a>
                                @if (Route::has('register'))
                                    <a class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-gray-700 hover:bg-gray-100" href="{{ route('register') }}"><x-ui.icon name="user-round-plus" />Account aanmaken</a>
                                @endif
                            @endauth
                        </li>
                    </ul>
                </nav>

            </div>

        </div>
    </div>
</header>
