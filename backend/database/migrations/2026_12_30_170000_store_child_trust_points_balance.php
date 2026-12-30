<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('children', function (Blueprint $table) {
            $table->integer('trust_points_balance')->default(0);
        });

        Schema::table('commitments', function (Blueprint $table) {
            $table->index(['family_id', 'source_commitment_id']);
        });

        DB::table('children')->orderBy('id')->each(function (object $child): void {
            DB::table('children')
                ->where('id', $child->id)
                ->update([
                    'trust_points_balance' => (int) DB::table('ledgers')
                        ->where('child_id', $child->id)
                        ->sum('tp_amount'),
                ]);
        });
    }

    public function down(): void
    {
        Schema::table('commitments', function (Blueprint $table) {
            $table->dropIndex(['family_id', 'source_commitment_id']);
        });

        Schema::table('children', function (Blueprint $table) {
            $table->dropColumn('trust_points_balance');
        });
    }
};
