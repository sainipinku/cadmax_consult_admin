<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

final class IstTime
{
    public const TIMEZONE = 'Asia/Kolkata';

    public static function now(): Carbon
    {
        return Carbon::now(self::TIMEZONE);
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }

    public static function toIst(?DateTimeInterface $date): ?Carbon
    {
        if (! $date) {
            return null;
        }

        return Carbon::instance($date)->setTimezone(self::TIMEZONE);
    }

    public static function format(?DateTimeInterface $date, string $format = 'h:i A'): ?string
    {
        return self::toIst($date)?->format($format);
    }

    public static function iso(?DateTimeInterface $date): ?string
    {
        return self::toIst($date)?->toIso8601String();
    }
}
