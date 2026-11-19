<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();

            // Satu order hanya boleh punya satu pengajuan refund
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('reason'); // damaged | not_as_described | wrong_item | changed_mind | wrong_size | other
            $table->text('detail')->nullable();
            $table->string('refund_method')->default('original'); // original | store_credit
            $table->json('photos')->nullable(); // daftar path foto bukti di disk 'public'
            $table->unsignedInteger('amount');

            $table->string('status')->default('under_review'); // under_review | approved | refunded
            $table->text('admin_response')->nullable();

            // Timestamp tiap tahap, buat isi tracker di halaman Refund Status
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('refunded_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_requests');
    }
};