<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'paid_at')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->timestamp('paid_at')->nullable()->index();
            });
        }

        // Data lama tidak menyimpan waktu bayar. updated_at sama dengan created_at untuk
        // order yang langsung dibayar, dan berisi waktu pelunasan untuk open bill.
        DB::table('transactions')
            ->where('status', 'paid')
            ->whereNull('paid_at')
            ->update(['paid_at' => DB::raw('COALESCE(updated_at, created_at)')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('transactions', 'paid_at')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropIndex(['paid_at']);
                $table->dropColumn('paid_at');
            });
        }
    }
};
