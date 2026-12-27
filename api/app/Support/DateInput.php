<?php

namespace App\Support;

class DateInput
{
    public const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    /**
     * Accept 12, "12", "Dec", "December".
     */
    public static function monthNumber(string|int|null $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || ctype_digit((string) $value)) {
            $number = (int) $value;

            return ($number >= 1 && $number <= 12) ? $number : null;
        }

        $text = strtolower(trim((string) $value));

        if (isset(self::MONTHS[$text])) {
            return self::MONTHS[$text];
        }

        if (strlen($text) >= 3) {
            foreach (self::MONTHS as $abbr => $number) {
                if (str_starts_with($text, $abbr)) {
                    return $number;
                }
            }
        }

        return null;
    }

    public static function monthAbbr(int $month): string
    {
        return ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][$month] ?? '';
    }

    public static function monthName(int $month): string
    {
        return ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'][$month] ?? '';
    }

    public static function isValidDate(string $date): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * "DEC2026", "Dec 2026" and "2026-12" all become "DEC2026".
     */
    public static function normalizeMonthYear(string $value): ?string
    {
        $raw = strtoupper(trim($value));

        if (preg_match('/^([A-Z]{3})[-\s_]?(\d{4})$/', $raw, $m) && isset(self::MONTHS[strtolower($m[1])])) {
            return $m[1].$m[2];
        }

        if (preg_match('/^(\d{4})[-\/.](\d{1,2})$/', $raw, $m)) {
            $month = (int) $m[2];

            if ($month >= 1 && $month <= 12) {
                return strtoupper(self::monthAbbr($month)).$m[1];
            }
        }

        if (preg_match('/^([A-Z]+)[-\s_]?(\d{4})$/', $raw, $m)) {
            foreach (self::MONTHS as $abbr => $number) {
                if (str_starts_with($m[1], strtoupper($abbr))) {
                    return strtoupper($abbr).$m[2];
                }
            }
        }

        return null;
    }

    /**
     * Sort key "YYYY-MM" from "DEC2026". Returns null when the value is not valid.
     */
    public static function monthYearSortKey(string $monthYear): ?string
    {
        $normalized = self::normalizeMonthYear($monthYear);

        if ($normalized === null) {
            return null;
        }

        $abbr = strtolower(substr($normalized, 0, 3));
        $year = substr($normalized, 3, 4);

        return $year.'-'.sprintf('%02d', self::MONTHS[$abbr]);
    }
}
