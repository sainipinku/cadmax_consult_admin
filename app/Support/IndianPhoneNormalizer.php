<?php

namespace App\Support;

/**
 * Normalizes Indian mobile numbers into local 10-digit and WhatsApp 91-prefixed formats.
 */
class IndianPhoneNormalizer
{
    /**
     * Normalize an Indian phone string or return null when invalid.
     *
     * @return array{whatsapp: string, local: string, candidates: array<int, string>}|null
     */
    public static function tryNormalize(?string $rawPhone): ?array
    {
        $trimmed = trim((string) $rawPhone);
        if ($trimmed === '' || preg_match('/[^\d\s\-\(\)\+]/', $trimmed)) {
            return null;
        }

        if (substr_count($trimmed, '+') > 1 || (str_contains($trimmed, '+') && ! str_starts_with($trimmed, '+'))) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if (preg_match('/^91([6-9][0-9]{9})$/', $digits, $matches)) {
            $local = $matches[1];
        } elseif (preg_match('/^([6-9][0-9]{9})$/', $digits, $matches)) {
            $local = $matches[1];
        } else {
            return null;
        }

        $whatsapp = '91' . $local;

        return [
            'whatsapp' => $whatsapp,
            'local' => $local,
            'candidates' => [$local, $whatsapp, '+' . $whatsapp],
        ];
    }
}
