<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooling_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('history_revision')->default(0);
        });
        Schema::table('cooling_sessions', function (Blueprint $table) {
            $table->index('ended_at');
        });
    }

    public function down(): void
    {
        Schema::table('cooling_sessions', function (Blueprint $table) {
            $table->dropIndex(['ended_at']);
        });
        Schema::table('cooling_settings', function (Blueprint $table) {
            $table->dropColumn('history_revision');
        });
    }
};
