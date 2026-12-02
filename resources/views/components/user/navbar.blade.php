@once
<style>
    /* Titik notifikasi belum dibaca di ikon lonceng dan ikon pengguna */
    .navbar-icon-btn.has-notif-badge{ position:relative; }
    .nav-notif-dot{
        position:absolute; top:-2px; right:-4px;
        width:9px; height:9px; border-radius:50%;
        background:var(--gold, #C9982E);
        box-shadow:0 0 0 2px #fff;
        pointer-events:none;
    }

    /* Pembungkus penanda: tidak ikut memakan ruang di dalam tombol, jadi ukuran ikon tetap sama */
    .nav-notif-wrap{
        position:absolute; inset:0;
        pointer-events:none;
    }

    /* Ikon di semua tombol navbar tidak boleh menyusut */
    .navbar-icon-btn > svg{ flex-shrink:0; }
</style>
@endonce

<header class="site-navbar"
    @keydown.escape.window="langOpen = false"
    x-data="{
        mobileOpen: false,
        catOpen: false,
        userOpen: false,
        langOpen: false,
        activeNav: (window.location.hash === '#best-seller') ? 'bestseller'
            : (window.location.hash === '#contact-us') ? 'contact'
            : 'home'
    }">
    @php
        // Kategori diambil beneran dari database, ikut ter-update kalau Admin ubah/tambah/hapus kategori.
        $navCategories = \App\Models\Category::orderBy('name')->get();
    @endphp

    <div class="navbar-inner">
        <a href="{{ url('/') }}" class="navbar-logo">
            <img src="{{ asset('images/logo.png') }}" alt="Zaki Apparel">
        </a>

        <ul class="navbar-menu">
            <li>
                <a href="{{ url('/') }}"
                   :class="{ 'active': activeNav === 'home' && {{ request()->is('/') ? 'true' : 'false' }} }"
                   @click="activeNav = 'home'">
                    {{ __('layout.nav_home') }}
                </a>
            </li>
            <li class="navbar-dropdown" :class="{ 'open': catOpen }" @mouseenter="catOpen = true" @mouseleave="catOpen = false">
                <a href="{{ route('category') }}" class="nav-cat-link {{ request()->is('category*') ? 'active' : '' }}">
                    {{ __('layout.nav_category') }}
                    <svg viewBox="0 0 24 24" class="chevron"><polyline points="6 9 12 15 18 9"/></svg>
                </a>
                <div class="navbar-dropdown-panel">
                    <div class="navbar-dropdown-panel-inner">
                        <div class="panel-title">{{ __('layout.shop_by_category') }}</div>

                        @foreach($navCategories as $navCat)
                            <a href="{{ route('category', $navCat->slug) }}" class="cat-item">
                                <span class="cat-name">{{ $navCat->localized_name }}</span>
                                <span class="cat-desc">{{ $navCat->localized_description }}</span>
                            </a>
                        @endforeach

                        <a href="{{ route('category') }}" class="view-all">{{ __('layout.view_all_categories') }}</a>
                    </div>
                </div>
            </li>
            <li>
                <a href="{{ url('/') }}#best-seller"
                   :class="{ 'active': activeNav === 'bestseller' }"
                   @click="activeNav = 'bestseller'">
                    {{ __('layout.nav_bestseller') }}
                </a>
            </li>
            <li>
                <a href="{{ url('/') }}#contact-us"
                   :class="{ 'active': activeNav === 'contact' }"
                   @click="activeNav = 'contact'">
                    {{ __('layout.nav_contact') }}
                </a>
            </li>
        </ul>

        <div class="navbar-actions">
            {{-- Lonceng notifikasi (sebelumnya ikon hati / Wishlist). Wishlist sekarang ada di menu sidebar Profile. --}}
            @auth
                <a href="{{ route('notifications') }}" class="navbar-icon-btn has-notif-badge {{ request()->routeIs('notifications') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    <span class="nav-notif-wrap">
                        <livewire:notification-badge />
                    </span>
                </a>
            @endauth

            <a href="{{ route('cart') }}" class="navbar-icon-btn {{ request()->routeIs('cart') ? 'active' : '' }}">
                <svg viewBox="0 0 24 24"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
            </a>

            @auth
                {{-- Dropdown profile: hanya My Profile + Logout. Titik di ikon ini sekarang khusus balasan chat admin. --}}
                <div class="navbar-user" :class="{ 'open': userOpen }" @click.outside="userOpen = false">
                    <button type="button" class="navbar-icon-btn has-notif-badge" @click="userOpen = !userOpen">
                        <svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.6"/><path d="M4.5 20.5c1.6-4 4.4-6 7.5-6s5.9 2 7.5 6"/></svg>
                        {{-- Titik untuk balasan chat admin yang belum dibaca --}}
                        <livewire:chat-unread mode="dot" />
                    </button>
                    <div class="navbar-user-panel">
                        <div class="navbar-user-header">
                            <div class="navbar-user-avatar">
                                <svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.6"/><path d="M4.5 20.5c1.6-4 4.4-6 7.5-6s5.9 2 7.5 6"/></svg>
                            </div>
                            <div class="navbar-user-info">
                                <span class="navbar-user-name">{{ Auth::user()->name }}</span>
                                <span class="navbar-user-email">{{ Auth::user()->email }}</span>
                            </div>
                        </div>

                        <div class="navbar-user-divider"></div>

                        <a href="{{ route('profile') }}" class="navbar-user-item">
                            <svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.6"/><path d="M4.5 20.5c1.6-4 4.4-6 7.5-6s5.9 2 7.5 6"/></svg>
                            {{ __('layout.my_profile') }}
                        </a>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="navbar-user-item navbar-user-item-danger">
                                <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                                {{ __('layout.logout') }}
                            </button>
                        </form>
                    </div>
                </div>
            @else
                {{-- Guest melihat tombol outline "Masuk"/"Login" (pill, tanpa latar warna). --}}
                <a href="{{ route('login') }}" class="navbar-login-link">
                    {{ __('layout.login') }}
                </a>
            @endauth

            {{-- Switcher bahasa: satu ikon globe, klik untuk memilih bahasa --}}
            <div class="navbar-lang" :class="{ 'open': langOpen }" @click.outside="langOpen = false">
                <button type="button" class="navbar-icon-btn"
                        @click="langOpen = !langOpen"
                        aria-label="{{ __('layout.language') }}">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18z"/></svg>
                </button>
                <div class="navbar-lang-panel">
                    <div class="navbar-lang-title">{{ __('layout.language') }}</div>

                    <a href="{{ route('lang.switch', 'id') }}" class="navbar-lang-item {{ app()->getLocale() === 'id' ? 'active' : '' }}">
                        <span class="navbar-lang-code">ID</span>
                        <span class="navbar-lang-name">{{ __('layout.lang_id') }}</span>
                        @if(app()->getLocale() === 'id')
                            <svg class="navbar-lang-check" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                        @endif
                    </a>

                    <a href="{{ route('lang.switch', 'en') }}" class="navbar-lang-item {{ app()->getLocale() === 'en' ? 'active' : '' }}">
                        <span class="navbar-lang-code">EN</span>
                        <span class="navbar-lang-name">{{ __('layout.lang_en') }}</span>
                        @if(app()->getLocale() === 'en')
                            <svg class="navbar-lang-check" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                        @endif
                    </a>
                </div>
            </div>

            <button type="button" class="navbar-burger" @click="mobileOpen = !mobileOpen">
                <svg viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>
        </div>
    </div>

    <div class="navbar-mobile-menu" :class="{ 'open': mobileOpen }">
        <a href="{{ url('/') }}"
           :class="{ 'active': activeNav === 'home' && {{ request()->is('/') ? 'true' : 'false' }} }"
           @click="activeNav = 'home'">
            {{ __('layout.nav_home') }}
        </a>
        <a href="{{ route('category') }}" class="{{ request()->is('category*') ? 'active' : '' }}">{{ __('layout.nav_category') }}</a>
        <a href="{{ url('/') }}#best-seller"
           :class="{ 'active': activeNav === 'bestseller' }"
           @click="activeNav = 'bestseller'">
            {{ __('layout.nav_bestseller') }}
        </a>
        <a href="{{ url('/') }}#contact-us"
           :class="{ 'active': activeNav === 'contact' }"
           @click="activeNav = 'contact'">
            {{ __('layout.nav_contact') }}
        </a>

        @auth
            <a href="{{ route('profile') }}">{{ __('layout.my_profile') }}</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="navbar-mobile-logout">{{ __('layout.logout') }}</button>
            </form>
        @else
            <a href="{{ route('login') }}" class="navbar-login-link" style="width:100%; text-align:center;">{{ __('layout.login') }}</a>
        @endauth
    </div>
</header>