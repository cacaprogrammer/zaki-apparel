<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('order_number')->unique(); // contoh: ZA-84719 (tanpa tanda #)
            $table->string('status')->default('processing'); // processing | shipped | delivered | cancelled
            $table->string('payment_status')->default('paid'); // paid | unpaid
            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('shipping_cost')->default(0);
            $table->unsignedInteger('tax')->default(0);
            $table->unsignedInteger('discount')->default(0);
            $table->unsignedInteger('total');
            $table->string('shipping_method')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('tracking_number')->nullable();

            // Snapshot alamat pengiriman (biar tetap tersimpan walau alamat aslinya diubah/dihapus nanti)
            $table->string('shipping_name')->nullable();
            $table->string('shipping_phone')->nullable();
            $table->text('shipping_address')->nullable();

            // Timestamp tiap tahap status, buat isi tracker "Order Placed / Processing / Shipped / Delivered"
            $table->timestamp('processing_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};