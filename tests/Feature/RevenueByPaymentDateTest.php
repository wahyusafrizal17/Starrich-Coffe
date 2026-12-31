<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use App\Support\PaymentMethodTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RevenueByPaymentDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_bill_counts_on_the_day_it_is_paid(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->travelTo(Carbon::parse('2026-06-10 12:00:00'));
        $bill = Transaction::create([
            'subtotal' => 50000,
            'total' => 50000,
            'bayar' => 0,
            'kembalian' => 0,
            'metode_pembayaran' => 'open_bill',
            'status' => Transaction::STATUS_OPEN,
            'nama_pelanggan' => 'Budi',
            'user_id' => $admin->id,
        ]);
        $this->assertNull($bill->paid_at);

        $this->travelTo(Carbon::parse('2026-06-11 12:00:00'));
        $this->actingAs($admin)
            ->postJson(route('cashier.open-bills.pay', $bill), [
                'payment_splits' => [['metode' => 'cash', 'jumlah' => 50000]],
            ])->assertOk();

        $this->assertSame('2026-06-11', $bill->fresh()->paid_at->toDateString());
        $this->assertSame(0, $this->cashOn('2026-06-10'));
        $this->assertSame(50000, $this->cashOn('2026-06-11'));
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertViewHas('periodTotal', 50000);

        foreach (['2026-06-10' => 0, '2026-06-11' => 50000] as $date => $expected) {
            $range = ['mode' => 'range', 'dari' => $date, 'sampai' => $date];
            $this->get(route('admin.reports.index', $range))->assertOk()->assertViewHas('sumTotal', $expected);
            $this->get(route('admin.reports.profit-loss', $range))->assertOk()->assertViewHas('salesRevenue', $expected);
            $csv = $this->get(route('admin.reports.export', $range))->assertOk()->streamedContent();
            $this->assertSame($expected > 0, str_contains($csv, '2026-06-11 12:00:00'));
        }

        // Mengubah metode belakangan tidak boleh memindahkan tanggal omzet.
        $this->travelTo(Carbon::parse('2026-06-12 12:00:00'));
        $this->actingAs($admin)
            ->patchJson(route('cashier.history.update-payment', $bill), ['metode' => 'qris'])
            ->assertOk();
        $this->assertSame('2026-06-11', $bill->fresh()->paid_at->toDateString());
        $this->actingAs($admin)->get(route('dashboard'))->assertViewHas('periodTotal', 0);
    }

    public function test_cashier_history_total_matches_paid_revenue(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $make = fn (int $total, string $status, string $metode, string $created, ?string $paid) => Transaction::forceCreate([
            'subtotal' => $total, 'total' => $total, 'bayar' => 0, 'kembalian' => 0,
            'status' => $status, 'metode_pembayaran' => $metode, 'user_id' => $admin->id,
            'created_at' => $created, 'paid_at' => $paid,
        ]);
        $make(50000, 'paid', 'cash', '2026-06-10 12:00:00', '2026-06-11 09:00:00');
        $make(20000, 'open', 'open_bill', '2026-06-11 10:00:00', null);
        $make(15000, 'paid', 'karyawan', '2026-06-11 11:00:00', '2026-06-11 11:00:00');

        $history = fn (string $date, array $extra = []) => $this->actingAs($admin)
            ->get(route('cashier.history', ['from' => $date, 'to' => $date] + $extra))->assertOk();

        $history('2026-06-10')->assertViewHas('sumTotal', 0)->assertViewHas('countTrx', 0);
        $history('2026-06-11')->assertViewHas('sumTotal', 50000)->assertViewHas('countTrx', 1)
            ->assertViewHas('transactions', fn ($t) => $t->total() === 3)
            ->assertSee('Dipesan: 10 Jun 2026');
        $history('2026-06-11', ['status' => 'open'])->assertViewHas('sumTotal', 20000)->assertSee('Total belum dibayar');
    }

    private function cashOn(string $date): int
    {
        return PaymentMethodTotals::forRange(
            Carbon::parse($date)->startOfDay(),
            Carbon::parse($date)->endOfDay(),
        )['cash'];
    }
}
