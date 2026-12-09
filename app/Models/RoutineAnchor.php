<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'target_time', 'last_completed_date'])]
class RoutineAnchor extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_completed_date' => 'date',
        ];
    }

    /**
     * Determine whether this routine anchor has been completed today.
     */
    public function isCompletedToday(): bool
    {
        if ($this->last_completed_date === null) {
            return false;
        }

        return $this->last_completed_date->isSameDay(today());
    }
}
