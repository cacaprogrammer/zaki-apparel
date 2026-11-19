<?php

namespace App\Concerns;

use Illuminate\Support\Facades\Auth;

trait TogglesWishlist
{
    public function isWishlisted(string $slug): bool
    {
        return in_array($slug, session('wishlist', []));
    }

    public function toggleWishlist(string $slug): void
    {
        // [FIX] Guest tidak boleh menambah wishlist — arahkan ke login dulu.
        if (!Auth::check()) {
            $this->redirect(route('login'));
            return;
        }

        $wishlist = session('wishlist', []);

        if (in_array($slug, $wishlist)) {
            $wishlist = array_values(array_diff($wishlist, [$slug]));
        } else {
            $wishlist[] = $slug;
        }

        session(['wishlist' => $wishlist]);
    }
}