<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A dish hidden for today only comes back on its own at this time. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('items', 'hidden_until')) {
            Schema::table('items', fn (Blueprint $t) => $t->timestamp('hidden_until')->nullable()->after('is_active'));
        }
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn('hidden_until'));
    }
};
