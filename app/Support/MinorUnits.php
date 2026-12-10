<?php

namespace App\Support;

final class MinorUnits
{
    /** ISO 4217 List One, SIX Maintenance Agency, published 2026-09-17. */
    private const TWO_DECIMALS = ' AED AFN ALL AMD AOA ARS AUD AWG AZN BAM BBD BDT BMD BND BOB BOV BRL BSD BTN BWP BYN BZD CAD CDF CHE CHF CHW CNY COP COU CRC CUP CVE CZK DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GTQ GYD HKD HNL HTG HUF IDR ILS INR IRR JMD KES KGS KHR KPW KYD KZT LAK LBP LKR LRD LSL MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MXV MYR MZN NAD NGN NIO NOK NPR NZD PAB PEN PGK PHP PKR PLN QAR RON RSD RUB SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TOP TRY TTD TWD TZS UAH USD USN UYU UZS VED VES WST XAD XCD XCG YER ZAR ZMW ZWG ';

    public static function scale(mixed $currency): ?int
    {
        if (! is_string($currency) || preg_match('/\A[A-Za-z]{3}\z/', $currency) !== 1) {
            return null;
        }
        $code = ' '.strtoupper($currency).' ';

        return match (true) {
            str_contains(' BIF CLP DJF GNF ISK JPY KMF KRW PYG RWF UGX UYI VND VUV XAF XOF XPF ', $code) => 0,
            str_contains(self::TWO_DECIMALS, $code) => 2,
            str_contains(' BHD IQD JOD KWD LYD OMR TND ', $code) => 3,
            str_contains(' CLF UYW ', $code) => 4,
            default => null,
        };
    }

    public static function of(mixed $amount, mixed $currency): ?int
    {
        $scale = self::scale($currency);

        return $scale === null ? null : self::fromDecimal($amount, $scale);
    }

    public static function fromDecimal(mixed $amount, int $scale): ?int
    {
        $text = self::decimalText($amount);
        if ($text === null || preg_match('/\A\+?(\d{0,19})(?:\.(\d{0,19}))?(?:[eE]([+-]?\d{1,2}))?\z/', $text, $parts, PREG_UNMATCHED_AS_NULL) !== 1
            || ($parts[1] === '' && ($parts[2] ?? '') === '')) {
            return null;
        }

        $fraction = $parts[2] ?? '';
        $digits = ltrim($parts[1].$fraction, '0');
        if ($digits === '') {
            return 0;
        }

        $shift = $scale + (int) ($parts[3] ?? 0) - strlen($fraction);
        $maximum = (string) PHP_INT_MAX;
        if ($shift < 0) {
            if (strlen($digits) <= -$shift || trim(substr($digits, $shift), '0') !== '') {
                return null;
            }
            $digits = substr($digits, 0, $shift);
        } elseif (strlen($digits) + $shift <= strlen($maximum)) {
            $digits .= str_repeat('0', $shift);
        } else {
            return null;
        }

        if (strlen($digits) > strlen($maximum)
            || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            return null;
        }

        return (int) $digits;
    }

    public static function major(int $amount, int $scale): string
    {
        if ($scale === 0) {
            return (string) $amount;
        }

        $digits = str_pad((string) $amount, $scale + 1, '0', STR_PAD_LEFT);

        return substr($digits, 0, -$scale).'.'.substr($digits, -$scale);
    }

    public static function decimalText(mixed $amount): ?string
    {
        if (is_float($amount)) {
            // PHP decodes legacy JSON numbers before the form validator sees them.
            $text = json_encode($amount);

            return is_string($text) ? $text : null;
        }

        return is_int($amount) || is_string($amount) ? trim((string) $amount) : null;
    }
}
