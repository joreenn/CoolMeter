<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooling_sessions', function (Blueprint $table) {
            $table->json('temperature_changes')->nullable();
            $table->string('started_by_name')->nullable();
            $table->string('stopped_by_name')->nullable();
            $table->string('logged_by_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cooling_sessions', function (Blueprint $table) {
            $table->dropColumn(['temperature_changes', 'started_by_name', 'stopped_by_name', 'logged_by_name']);
        });
    }
};
