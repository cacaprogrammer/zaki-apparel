<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('categories', 'description_en')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->text('description_en')->nullable()->after('description');
            });
        }
    }

    public function down(): void
    {
        // Sengaja dikosongkan supaya rollback tidak menghapus data bahasa Inggris
        // yang sudah diisi admin.
    }
};