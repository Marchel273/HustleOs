<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'amount', 'due_day', 'is_paid', 'paid_at'])]
class LockedBill extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'due_day' => 'integer',
            'is_paid' => 'boolean',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * Scope a query to only include unpaid locked bills.
     */
    public function scopeUnpaid(Builder $query): void
    {
        $query->where('is_paid', false);
    }

    /**
     * Sum total nominal of all currently unpaid locked bills.
     */
    public static function totalUnpaidAmount(): int
    {
        return (int) self::query()
            ->unpaid()
            ->sum('amount');
    }
}
