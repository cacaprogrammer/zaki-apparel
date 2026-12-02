<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'name_en')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('name_en')->nullable()->after('name');
            });
        }

        if (!Schema::hasColumn('products', 'description_en')) {
            Schema::table('products', function (Blueprint $table) {
                $table->text('description_en')->nullable()->after('description');
            });
        }

        if (!Schema::hasColumn('categories', 'name_en')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->string('name_en')->nullable()->after('name');
            });
        }
    }

    public function down(): void
    {
        // Sengaja dikosongkan supaya rollback tidak menghapus data bahasa Inggris
        // yang mungkin sudah ada sebelum migration ini.
    }
};