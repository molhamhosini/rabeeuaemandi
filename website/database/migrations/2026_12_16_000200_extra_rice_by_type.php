<?php

use Illuminate\Database\Migrations\Migration;

/** Extra rice portions move under the rice type, one per rice type (owner's request 2026-12-16). */
return new class extends Migration
{
    public function up(): void
    {
        \App\Support\ExtraRice::apply();
    }

    public function down(): void
    {
        // the old single choice is not brought back
    }
};
