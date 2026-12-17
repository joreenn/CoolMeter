<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class BillingRate extends Model
{
    public const FIELDS = ['rate', 'rate_from', 'rate_until', 'rate_source', 'rate_source_url', 'rate_status'];

    public $timestamps = false;

    protected $fillable = self::FIELDS;

    protected function casts(): array
    {
        return ['rate' => 'float'];
    }

    public static function forDate(array $settings, string $day): array
    {
        $lastEntered = Arr::only($settings, self::FIELDS);
        if ($day >= $lastEntered['rate_from'] && $day <= $lastEntered['rate_until']) {
            return $lastEntered;
        }

        // If corrected periods overlap, the most recently saved matching rate wins.
        return static::where('rate_from', '<=', $day)->where('rate_until', '>=', $day)
            ->latest('id')->first()?->only(self::FIELDS) ?? $lastEntered;
    }

    public static function recordReplacement(array $previous, array $next): void
    {
        $previous = Arr::only($previous, self::FIELDS);
        if (!static::where($previous)->exists()) {
            static::create($previous);
        }

        static::create(Arr::only($next, self::FIELDS));
    }
}
