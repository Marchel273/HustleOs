<?php

namespace App\Models;

use App\Enums\FreelanceJobStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'external_id',
    'source',
    'title',
    'url',
    'tags',
    'posted_at',
    'status',
    'wa_alerted_at',
    'applied_at',
])]
class FreelanceJob extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'status' => FreelanceJobStatus::class,
            'wa_alerted_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    /**
     * Determine whether the job was posted within the last 6 hours.
     */
    public function isFresh(): bool
    {
        if ($this->posted_at === null) {
            return false;
        }

        return $this->posted_at->greaterThanOrEqualTo(now()->subHours(6));
    }

    /**
     * Determine whether an applied job is overdue for client follow-up.
     */
    public function needsFollowUp(int $afterDays = 3): bool
    {
        if ($this->status !== FreelanceJobStatus::Applied) {
            return false;
        }

        $reference = $this->applied_at ?? $this->updated_at;
        if ($reference === null) {
            return false;
        }

        return $reference->lessThanOrEqualTo(now()->subDays(max(1, $afterDays)));
    }

    /**
     * Return integer days elapsed since the job was marked Applied.
     */
    public function daysSinceApplied(): ?int
    {
        if ($this->status !== FreelanceJobStatus::Applied) {
            return null;
        }

        $reference = $this->applied_at ?? $this->updated_at;
        if ($reference === null) {
            return null;
        }

        return max(0, (int) $reference->diffInDays(now()));
    }

    /**
     * Return cleaned tags as an array of strings.
     *
     * @return list<string>
     */
    public function tagList(): array
    {
        if ($this->tags === null || trim($this->tags) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $this->tags))));
    }
}
