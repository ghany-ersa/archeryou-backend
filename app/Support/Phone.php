<?php

namespace App\Support;

/** Indonesian mobile numbers, stored in one shape (`+628…`) so one person cannot register twice. */
final class Phone
{
    /** The canonical form, or null when the input is not an Indonesian mobile number. */
    public static function normalize(mixed $input): ?string
    {
        // Raw request input may be anything, including an array.
        $digits = preg_replace('/[\s\-.()]/', '', is_scalar($input) ? (string) $input : '');
        $digits = preg_replace('/^(\+62|62|0)(?=8)/', '', $digits);

        return preg_match('/^8\d{7,11}$/', $digits) ? '+62'.$digits : null;
    }
}
