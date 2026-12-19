<?php

namespace App\Services\Clients;

final class ClientPhone
{
    public static function normalize(string $phone): string
    {
        $number = self::compact($phone);
        if (str_starts_with($number, '00')) {
            $number = '+'.substr($number, 2);
        }

        $code = (string) config('app.phone_country_code');
        if ($code === '' || $number === '') {
            return $number;
        }

        if (str_starts_with($number, $code)) {
            $number = '+'.$number;
        }

        if (str_starts_with($number, '+'.$code.'0')) {
            return '+'.$code.substr($number, strlen($code) + 2);
        }

        if (str_starts_with($number, '+')) {
            return $number;
        }

        return '+'.$code.(str_starts_with($number, '0') ? substr($number, 1) : $number);
    }

    public static function searchFragment(string $search): string
    {
        $number = self::compact($search);
        if (str_starts_with($number, '0') || str_starts_with($number, '+')) {
            return self::normalize($number);
        }

        return $number;
    }

    private static function compact(string $phone): string
    {
        $digits = strtr($phone, array_combine(
            mb_str_split('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'),
            str_split('01234567890123456789')
        ));

        return preg_replace('/[\s().-]+/u', '', $digits);
    }
}
