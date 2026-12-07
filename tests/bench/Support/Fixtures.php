<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Support;

use Random\Engine\Mt19937;
use Random\Randomizer;

use function bin2hex;
use function chr;
use function hex2bin;
use function ord;
use function str_replace;
use function substr;

/**
 * Values the benchmarks share, one for each path through the code
 */
final class Fixtures
{
    public const string UUID_V1 = 'b2ea5812-e787-11f0-9234-0123456789ab';
    public const string UUID_V2 = '000001f5-e787-21f0-9200-0123456789ab';
    public const string UUID_V3 = '9073926b-929f-31c2-abc9-fad77ae3e8eb';
    public const string UUID_V4 = '0ae0cac5-2a40-465c-99ed-3d331b7cf72a';
    public const string UUID_V5 = 'cfbff0d1-9375-5685-968c-48ce8b15ae17';
    public const string UUID_V6 = '1f0e787b-2ea5-6812-9234-0123456789ab';
    public const string UUID_V7 = '019b7ca9-8f2e-7e6a-b249-5fb72c5bf639';
    public const string UUID_V8 = '01234567-89ab-8def-8123-456789abcdef';

    /**
     * A version 4 UUID that sorts after UUID_V4
     */
    public const string UUID_V4_GREATER = '5759b9ce-07b5-4e89-b33a-f864317a2951';

    public const string UUID_V4_UPPERCASE = '0AE0CAC5-2A40-465C-99ED-3D331B7CF72A';
    public const string UUID_V4_MIXED_CASE = '0aE0cAc5-2A40-465c-99Ed-3d331B7cF72a';

    /**
     * UUID_V4 as a decimal string
     */
    public const string UUID_V4_INTEGER = '14459467121924987004126718610529646378';

    public const string UUID_NIL = '00000000-0000-0000-0000-000000000000';
    public const string UUID_MAX = 'ffffffff-ffff-ffff-ffff-ffffffffffff';
    public const string UUID_WITH_INVALID_CHARACTER = '0ae0cac5-2a40-465c-99ed-3d331b7cf72g';
    public const string UUID_WITH_INVALID_LENGTH = '0ae0cac5-2a40-465c-99ed-3d331b7cf72';

    public const string GUID = '0ae0cac5-2a40-465c-d9ed-3d331b7cf72a';

    /**
     * The bytes of GUID, in the order a GUID stores them, as hexadecimal
     */
    public const string GUID_BYTES_AS_HEXADECIMAL = 'c5cae00a402a5c46d9ed3d331b7cf72a';

    public const int INTEGER_SMALL = 1;
    public const string INTEGER_64_BIT = '18446744073709551615';

    public const string ULID = '01KDYAK3SE1SN34JAZPWPJPZZ5';
    public const string ULID_HEXADECIMAL = '019b7ca98f2e0e6a32495fb72d2b7fe5';

    /**
     * A ULID that sorts after ULID
     */
    public const string ULID_GREATER = '01KDYAK3SF7C0QWGZX9VQ2H3N8';

    public const string ULID_LOWERCASE = '01kdyak3se1sn34jazpwpjpzz5';

    /**
     * ULID with the letters I, L, and O in place of the digits 1 and 0
     */
    public const string ULID_WITH_I_L_AND_O = 'OIKDYAK3SELSN34JAZPWPJPZZ5';

    /**
     * ULID as a decimal string
     */
    public const string ULID_INTEGER = '2136562461520166937395439132859924453';

    public const string ULID_NIL = '00000000000000000000000000';
    public const string ULID_MAX = '7ZZZZZZZZZZZZZZZZZZZZZZZZZ';
    public const string ULID_WITH_INVALID_CHARACTER = '01KDYAK3SE1SN34JAZPWPJPZZU';
    public const string ULID_WITH_INVALID_LENGTH = '01KDYAK3SE1SN34JAZPWPJPZZ';

    public const string SNOWFLAKE = '2006924430235671537';
    public const int SNOWFLAKE_INTEGER = 2006924430235671537;
    public const string SNOWFLAKE_HEXADECIMAL = '1bda0722db401bf1';

    /**
     * A Snowflake that sorts after SNOWFLAKE
     */
    public const string SNOWFLAKE_GREATER = '2006924430235671538';
    public const int SNOWFLAKE_GREATER_INTEGER = 2006924430235671538;

    /**
     * A Snowflake greater than the largest native integer
     */
    public const string SNOWFLAKE_BEYOND_NATIVE_INTEGER = '13835058055282163712';

    /**
     * A number that needs more than the 64 bits of a Snowflake
     */
    public const string SNOWFLAKE_OUT_OF_RANGE = '18446744073709551616';

    /**
     * A hardware address, as 12 hexadecimal digits
     */
    public const string NODE = '0123456789ab';

    public const int CLOCK_SEQUENCE = 0x1234;
    public const string DATE_TIME = '2026-01-02 03:04:05.678901 UTC';

    /**
     * The seed of the generator the lists are built from, so that every run
     * uses the same values
     */
    private const int SEED = 20261128;

    /**
     * Returns the 16 bytes of a UUID string
     *
     * @return non-empty-string
     */
    public static function bytes(string $uuid): string
    {
        /** @var non-empty-string */
        return hex2bin(self::hexadecimal($uuid));
    }

    /**
     * Returns the 32 hexadecimal digits of a UUID string
     *
     * @return non-empty-string
     */
    public static function hexadecimal(string $uuid): string
    {
        /** @var non-empty-string */
        return str_replace('-', '', $uuid);
    }

    /**
     * Returns a list of 16-byte strings, the same list on every call with the
     * same count
     *
     * @param positive-int $count
     *
     * @return non-empty-list<non-empty-string>
     */
    public static function listOfBytes(int $count): array
    {
        $randomizer = new Randomizer(new Mt19937(self::SEED));
        $list = [];

        for ($i = 0; $i < $count; $i++) {
            /** @var non-empty-string $bytes */
            $bytes = $randomizer->getBytes(16);
            $list[] = $bytes;
        }

        /** @var non-empty-list<non-empty-string> */
        return $list;
    }

    /**
     * Returns a list of version 4 UUIDs in string form, the same list on every
     * call with the same count
     *
     * @param positive-int $count
     *
     * @return non-empty-list<non-empty-string>
     */
    public static function listOfUuidStrings(int $count): array
    {
        $list = [];

        foreach (self::listOfBytes($count) as $bytes) {
            $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
            $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
            $hexadecimal = bin2hex($bytes);

            $list[] = substr($hexadecimal, 0, 8) . '-' . substr($hexadecimal, 8, 4) . '-'
                . substr($hexadecimal, 12, 4) . '-' . substr($hexadecimal, 16, 4) . '-' . substr($hexadecimal, 20);
        }

        return $list;
    }
}
