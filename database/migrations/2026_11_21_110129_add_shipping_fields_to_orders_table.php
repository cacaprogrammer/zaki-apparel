<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_courier')->nullable()->after('shipping_method');
            $table->string('shipping_service')->nullable()->after('shipping_courier');
            $table->unsignedBigInteger('shipping_destination_id')->nullable()->after('shipping_service');
            $table->string('shipping_destination_label')->nullable()->after('shipping_destination_id');
            $table->decimal('shipping_weight', 8, 2)->nullable()->after('shipping_destination_label');
            $table->string('komerce_order_no')->nullable()->after('tracking_number');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'shipping_courier',
                'shipping_service',
                'shipping_destination_id',
                'shipping_destination_label',
                'shipping_weight',
                'komerce_order_no',
            ]);
        });
    }
};