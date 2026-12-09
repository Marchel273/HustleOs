<?php

namespace App\Enums;

enum FreelanceJobStatus: string
{
    case New = 'new';
    case Applied = 'applied';
    case Interview = 'interview';
    case Deal = 'deal';
    case Ignored = 'ignored';

    /**
     * Get the human-readable Indonesian label for the job status.
     */
    public function label(): string
    {
        return match ($this) {
            self::New => 'Baru',
            self::Applied => 'Applied',
            self::Interview => 'Interview',
            self::Deal => 'Deal',
            self::Ignored => 'Abaikan',
        };
    }
}
