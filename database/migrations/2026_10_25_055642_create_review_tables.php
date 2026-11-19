<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ulasan: terikat ke item pesanan, jadi hanya pembeli yang bisa mengulas,
        // dan satu item pesanan hanya bisa diulas satu kali.
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating'); // 1 sampai 5 (divalidasi di aplikasi)
            $table->text('comment')->nullable();
            $table->boolean('is_visible')->default(true); // dipakai admin nanti untuk menyembunyikan ulasan
            $table->timestamps();

            $table->unique('order_item_id');
            $table->index(['product_id', 'is_visible']);
        });

        // Balasan terhadap ulasan (satu tingkat).
        Schema::create('review_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        // Suka pada ulasan: satu pengguna hanya bisa menyukai satu ulasan satu kali.
        Schema::create('review_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['review_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_likes');
        Schema::dropIfExists('review_replies');
        Schema::dropIfExists('reviews');
    }
};