<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    public const STATUS_PAID = 'paid';

    public const STATUS_OPEN = 'open';

    /** Pesanan karyawan: dicatat tanpa pembayaran (tidak masuk omzet). */
    public const METHOD_KARYAWAN = 'karyawan';

    protected $fillable = [
        'subtotal',
        'diskon',
        'total',
        'bayar',
        'kembalian',
        'metode_pembayaran',
        'payment_splits',
        'user_id',
        'status',
        'order_type',
        'nama_pelanggan',
        'nama_kasir',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'diskon' => 'integer',
            'total' => 'integer',
            'bayar' => 'integer',
            'kembalian' => 'integer',
            'payment_splits' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    protected $attributes = [
        'status' => self::STATUS_PAID,
    ];

    protected static function booted(): void
    {
        // Omzet dihitung berdasarkan waktu bayar, jadi catat sekali saat transaksi menjadi lunas.
        static::saving(function (Transaction $transaction) {
            if ($transaction->isPaid() && $transaction->paid_at === null) {
                $transaction->paid_at = now();
            }
        });
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    /** @param Builder<Transaction> $query */
    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PAID);
    }

    /** Transaksi lunas yang menghasilkan omzet (bukan pencatatan karyawan). */
    /** @param Builder<Transaction> $query */
    public function scopePaidRevenue(Builder $query): Builder
    {
        return $query->paid()->where(function (Builder $q) {
            $q->whereNull('metode_pembayaran')
                ->orWhere('metode_pembayaran', '!=', self::METHOD_KARYAWAN);
        });
    }

    /** @param Builder<Transaction> $query */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function isKaryawan(): bool
    {
        return $this->metode_pembayaran === self::METHOD_KARYAWAN;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<TransactionDetail, $this> */
    public function details(): HasMany
    {
        return $this->hasMany(TransactionDetail::class);
    }

    public function paymentMethodLabel(): string
    {
        $method = $this->metode_pembayaran ?? 'cash';

        if ($method === 'split' && is_array($this->payment_splits) && count($this->payment_splits) > 0) {
            return collect($this->payment_splits)
                ->pluck('metode')
                ->map(fn (string $m) => match ($m) {
                    'cash' => 'Cash',
                    'transfer' => 'Transfer',
                    'qris' => 'QRIS',
                    self::METHOD_KARYAWAN => 'Karyawan',
                    default => ucfirst($m),
                })
                ->implode(' + ');
        }

        return match ($method) {
            'cash' => 'Cash',
            'transfer' => 'Transfer',
            'qris' => 'QRIS',
            self::METHOD_KARYAWAN => 'Karyawan',
            default => strtoupper($method),
        };
    }

    public function paymentMethodBadgeClass(): string
    {
        $method = $this->metode_pembayaran ?? 'cash';

        return match ($method) {
            'cash' => 'vx-badge-success',
            'transfer' => 'vx-badge-violet',
            'qris' => 'vx-badge-warning',
            'split' => 'vx-badge-primary',
            self::METHOD_KARYAWAN => 'vx-badge-slate',
            default => 'vx-badge-slate',
        };
    }

    public function cashierDisplayName(): string
    {
        $manual = trim((string) ($this->nama_kasir ?? ''));
        if ($manual !== '') {
            return $manual;
        }

        return $this->user?->name ?? '—';
    }

    /** @return array<string, mixed> */
    public function toOpenBillArray(): array
    {
        $this->loadMissing('details.product');

        return [
            'id' => $this->id,
            'nama_pelanggan' => $this->nama_pelanggan,
            'subtotal' => (int) ($this->subtotal ?: $this->total),
            'diskon' => (int) ($this->diskon ?? 0),
            'total' => $this->total,
            'order_type' => $this->order_type,
            'created_at' => $this->created_at?->toIso8601String(),
            'items_count' => (int) $this->details->sum('qty'),
            'items_preview' => $this->details
                ->take(3)
                ->map(function (TransactionDetail $d) {
                    $name = $d->product?->nama_produk ?? '—';
                    if ($d->suhu === 'ice') {
                        return $name.' (Ice)';
                    }
                    if ($d->suhu === 'hot') {
                        return $name.' (Hot)';
                    }

                    return $name;
                })
                ->values()
                ->all(),
        ];
    }
}
