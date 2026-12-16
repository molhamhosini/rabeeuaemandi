<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dish descriptions outgrew 255 characters (whole lambs now say what comes with them). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->text('description_ar')->nullable()->change();
            $table->text('description_en')->nullable()->change();
        });
    }

    public function down(): void
    {
        // kept long: shortening would cut the owner's text
    }
};
