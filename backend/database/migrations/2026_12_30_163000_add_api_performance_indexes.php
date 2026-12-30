<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('child_commitment', function (Blueprint $table) {
            $table->index('commitment_id');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->index(['notifiable_id', 'read_at']);
        });

        Schema::table('ledgers', function (Blueprint $table) {
            $table->index(['child_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('child_commitment', function (Blueprint $table) {
            $table->dropIndex(['commitment_id']);
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex(['notifiable_id', 'read_at']);
        });

        Schema::table('ledgers', function (Blueprint $table) {
            $table->dropIndex(['child_id', 'type', 'created_at']);
        });
    }
};
