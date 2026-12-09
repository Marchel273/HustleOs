<?php

namespace App\Models;

use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cycle_id', 'type', 'amount', 'note', 'unlock_at', 'is_purchased'])]
class Transaction extends Model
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
            'type' => TransactionType::class,
            'unlock_at' => 'datetime',
            'is_purchased' => 'boolean',
        ];
    }

    /**
     * Get the budget cycle that owns this transaction.
     */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(BudgetCycle::class, 'cycle_id');
    }

    /**
     * Determine whether the 48-hour wishlist cooldown has elapsed.
     */
    public function isUnlocked(): bool
    {
        if ($this->unlock_at === null) {
            return true;
        }

        return now()->greaterThanOrEqualTo($this->unlock_at);
    }
}
