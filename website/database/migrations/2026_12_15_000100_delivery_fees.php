<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery fees by area (far areas cost more; empty = the branch's fee) and dishes that
 * always deliver free.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('areas', function (Blueprint $table) {
            $table->decimal('delivery_fee', 8, 2)->nullable()->after('name_en');
        });
        Schema::table('items', function (Blueprint $table) {
            $table->boolean('free_delivery')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('areas', fn (Blueprint $t) => $t->dropColumn('delivery_fee'));
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn('free_delivery'));
    }
};
