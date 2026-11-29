<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Points for app customers (earned when an order is completed, spent as a discount) and the
 * first-order discount. The owner sets both on the admin settings page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('points'); // + earned / refunded, - spent
            $table->string('reason', 20); // earn | redeem | refund | adjust
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('discount', 10, 2)->default(0)->after('delivery_fee'); // first-order discount
            $table->unsignedInteger('points_used')->default(0)->after('discount');
            $table->decimal('points_value', 10, 2)->default(0)->after('points_used');
            $table->unsignedInteger('points_earned')->nullable()->after('points_value');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['discount', 'points_used', 'points_value', 'points_earned']));
        Schema::dropIfExists('customer_points');
    }
};
