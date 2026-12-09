<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

#[Fillable(['pin_enabled', 'pin_hash', 'pin_updated_at'])]
#[Hidden(['pin_hash'])]
class SecuritySetting extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pin_enabled' => 'boolean',
            'pin_updated_at' => 'datetime',
        ];
    }

    /**
     * Retrieve or initialize the singleton security setting record.
     */
    public static function current(): self
    {
        return self::query()->firstOrCreate(
            [],
            [
                'pin_enabled' => false,
                'pin_hash' => null,
            ],
        );
    }

    /**
     * Determine whether PIN protection is currently enabled and configured.
     */
    public function isLockActive(): bool
    {
        return $this->pin_enabled && filled($this->pin_hash);
    }

    /**
     * Verify a plain-text PIN against the stored hash.
     */
    public function verifyPin(string $pin): bool
    {
        if (! $this->isLockActive()) {
            return false;
        }

        return Hash::check($pin, (string) $this->pin_hash);
    }
}
