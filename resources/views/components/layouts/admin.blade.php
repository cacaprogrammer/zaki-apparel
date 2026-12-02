<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Admin — Zaki Apparel' }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/admin.css'])
    @livewireStyles
</head>
<body>

<div class="admin-sidebar" x-data="{ notifOpen: false }">
    <div class="admin-logo">
        <img src="{{ asset('images/logo.png') }}" alt="Zaki Apparel">
    </div>

    <div class="admin-nav-label">{{ __('admin-layout.menu_admin') }}</div>
    <nav>
        <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
            {{ __('admin-layout.nav_dashboard') }}
        </a>
        <a href="{{ route('admin.products') }}" class="{{ request()->routeIs('admin.products') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24"><path d="M20 7 12 3 4 7v10l8 4 8-4z"/><path d="M4 7l8 4 8-4"/><path d="M12 11v10"/></svg>
            {{ __('admin-layout.nav_products') }}
        </a>
        <a href="{{ route('admin.orders') }}" class="{{ request()->routeIs('admin.orders*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24"><rect x="1" y="7" width="15" height="10" rx="1.5"/><path d="M16 10h4l3 3v4h-7z"/><circle cx="6" cy="19" r="1.6"/><circle cx="18.5" cy="19" r="1.6"/></svg>
            {{ __('admin-layout.nav_orders') }}
        </a>
        <a href="{{ route('admin.customers') }}" class="{{ request()->routeIs('admin.customers') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.9 3.1-7 7-7s7 3.1 7 7"/><circle cx="17.5" cy="8.5" r="2.6"/><path d="M15.5 13.2c2.7.5 4.9 2.9 4.9 6.8"/></svg>
            {{ __('admin-layout.nav_customers') }}
        </a>
        <a href="{{ route('admin.promos') }}" class="{{ request()->routeIs('admin.promos') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.3"/></svg>
            {{ __('admin-layout.nav_promos') }}
        </a>
        <a href="{{ route('admin.reviews') }}" class="{{ request()->routeIs('admin.reviews') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
            {{ __('admin-layout.nav_reviews') }}
        </a>
        <a href="{{ route('admin.chats') }}" class="{{ request()->routeIs('admin.chats') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
            {{ __('admin-layout.nav_chats') }}
            <livewire:admin.chat-badge />
        </a>
        <a href="{{ route('admin.contact-messages') }}" class="{{ request()->routeIs('admin.contact-messages') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24"><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><path d="M22 6l-10 7L2 6"/></svg>
            {{ __('admin-contact.nav_label') }}
            @php $unreadContactMessages = \App\Models\ContactMessage::unread()->count(); @endphp
            @if($unreadContactMessages > 0)
                <span class="admin-nav-badge-slot"><span class="admin-nav-badge">{{ $unreadContactMessages }}</span></span>
            @endif
        </a>
        <a href="{{ route('admin.settings') }}" class="{{ request()->routeIs('admin.settings') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.34 1.87l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.7 1.7 0 00-1.87-.34 1.7 1.7 0 00-1 1.55V21a2 2 0 01-4 0v-.09a1.7 1.7 0 00-1-1.55 1.7 1.7 0 00-1.87.34l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.7 1.7 0 00.34-1.87 1.7 1.7 0 00-1.55-1H3a2 2 0 010-4h.09a1.7 1.7 0 001.55-1 1.7 1.7 0 00-.34-1.87l-.06-.06a2 2 0 112.83-2.83l.06.06a1.7 1.7 0 001.87.34H9a1.7 1.7 0 001-1.55V3a2 2 0 014 0v.09a1.7 1.7 0 001 1.55 1.7 1.7 0 001.87-.34l.06-.06a2 2 0 112.83 2.83l-.06.06a1.7 1.7 0 00-.34 1.87V9a1.7 1.7 0 001.55 1H21a2 2 0 010 4h-.09a1.7 1.7 0 00-1.55 1z"/></svg>
            {{ __('admin-layout.nav_settings') }}
        </a>
    </nav>

    <div class="admin-sidebar-footer">
        <div class="admin-chip">
            <div class="avatar">{{ strtoupper(substr(trim(auth()->user()->name ?? 'A'), 0, 1)) }}</div>
            <div class="who">
                <b>{{ auth()->user()->name ?? 'Admin' }}</b>
                <span>{{ __('admin-layout.admin_role') }}</span>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.logout') }}" style="margin-top:10px;">
            @csrf
            <button type="submit" class="admin-logout-link">{{ __('admin-layout.logout') }}</button>
        </form>
    </div>
</div>

<div class="admin-main">
    <div class="admin-topbar">
        <div class="admin-topbar-inner">
            <livewire:admin.global-search />
            <div class="admin-topbar-right">
                @php $nextLocale = app()->getLocale() === 'id' ? 'en' : 'id'; @endphp
                <a class="admin-icon-btn"
                   href="{{ route('lang.switch', $nextLocale) }}"
                   title="{{ $nextLocale === 'en' ? 'Switch to English' : 'Ganti ke Bahasa Indonesia' }}"
                   aria-label="{{ $nextLocale === 'en' ? 'Switch to English' : 'Ganti ke Bahasa Indonesia' }}">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18"/></svg>
                </a>
                <livewire:admin.notification-bell :active="request()->routeIs('admin.notifications')" />
            </div>
        </div>
    </div>

    <div class="admin-content">
        {{ $slot }}
    </div>
</div>

@livewireScripts
</body>
</html>