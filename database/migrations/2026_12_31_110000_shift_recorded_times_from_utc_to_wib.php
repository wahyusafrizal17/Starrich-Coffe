<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zona waktu aplikasi berubah dari UTC ke Asia/Jakarta (UTC+7), sedangkan waktu lama
 * tersimpan sebagai jam UTC. Geser 7 jam supaya tetap menunjuk ke saat yang sama.
 *
 * Jadwal diskon (starts_at, ends_at, jam_mulai, jam_selesai) sengaja tidak digeser karena
 * diketik admin sebagai jam lokal.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'transactions' => ['created_at', 'updated_at', 'paid_at'],
        'transaction_details' => ['created_at', 'updated_at'],
        'products' => ['created_at', 'updated_at'],
        'categories' => ['created_at', 'updated_at'],
        'order_addons' => ['created_at', 'updated_at'],
        'discounts' => ['created_at', 'updated_at'],
        'expenses' => ['created_at', 'updated_at'],
        'assets' => ['created_at', 'updated_at'],
        'capital_inflows' => ['created_at', 'updated_at'],
        'app_settings' => ['created_at', 'updated_at'],
        'users' => ['created_at', 'updated_at', 'email_verified_at'],
    ];

    public function up(): void
    {
        $this->shift(7);
    }

    public function down(): void
    {
        $this->shift(-7);
    }

    private function shift(int $hours): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';

        // Satu transaksi, supaya kegagalan di tengah tidak membuat data tergeser dua kali.
        DB::transaction(function () use ($hours, $sqlite) {
            foreach (self::COLUMNS as $table => $columns) {
                $updates = [];
                foreach ($columns as $column) {
                    $updates[$column] = DB::raw($sqlite
                        ? "datetime({$column}, '{$hours} hours')"
                        : "DATE_ADD({$column}, INTERVAL {$hours} HOUR)");
                }
                DB::table($table)->update($updates);
            }
        });
    }
};
