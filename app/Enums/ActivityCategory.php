<?php

namespace App\Enums;

enum ActivityCategory: string
{
    case Coding = 'coding';
    case Gitar = 'gitar';
    case ApplyJob = 'apply_job';
    case Other = 'other';

    /**
     * Get the human-readable Indonesian label for the activity category.
     */
    public function label(): string
    {
        return match ($this) {
            self::Coding => 'Coding',
            self::Gitar => 'Gitar',
            self::ApplyJob => 'Apply Proyek',
            self::Other => 'Lainnya',
        };
    }
}
