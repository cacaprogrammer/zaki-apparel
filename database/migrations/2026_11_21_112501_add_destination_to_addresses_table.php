<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            // ID lokasi tujuan dari pencarian alamat Komerce (dipakai untuk hitung ongkir).
            $table->unsignedBigInteger('destination_id')->nullable()->after('postal_code');
            $table->string('destination_label')->nullable()->after('destination_id');
        });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropColumn(['destination_id', 'destination_label']);
        });
    }
};