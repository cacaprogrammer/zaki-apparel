<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // refund | order | stock | payment | customer | system
            $table->string('title');
            $table->text('message');

            // Diisi kalau notifikasi ini berasal dari pengajuan refund
            $table->foreignId('refund_request_id')->nullable()->constrained()->cascadeOnDelete();

            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notifications');
    }
};