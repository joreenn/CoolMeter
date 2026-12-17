<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cooling_sessions', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('lifecycle_version')->default(0);
            $table->index(['deleted_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('cooling_sessions', function (Blueprint $table) {
            $table->dropIndex(['deleted_at', 'id']);
            $table->dropColumn(['deleted_at', 'lifecycle_version']);
        });
    }
};
