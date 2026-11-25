<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooling_sessions', function (Blueprint $table) {
            $table->json('eco_changes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cooling_sessions', function (Blueprint $table) {
            $table->dropColumn('eco_changes');
        });
    }
};
