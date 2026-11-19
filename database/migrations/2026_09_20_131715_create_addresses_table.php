<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label')->default('Home'); // Home | Office | Other
            $table->string('name');
            $table->string('phone');
            $table->text('full_address');
            $table->string('city');
            $table->string('postal_code');
            // Cuma boleh ada 1 alamat is_default=true per user (dijaga di level aplikasi,
            // bukan constraint DB, biar tetap portable antar driver).
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');
    }
};