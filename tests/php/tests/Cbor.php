<?php
declare(strict_types=1);

namespace Manala\Tests;

/**
 * Pieni CBOR-kooderi testejä varten: rakentaa samanlaista dataa kuin selain lähettää
 * (COSE-avaimet, attestationObject), jotta passkey-kirjaston dekooderia voi testata.
 * Tavujono merkitään Bytes-oliolla, muuten merkkijono on teksti.
 */
final class Bytes
{
    public function __construct(public readonly string $b) {}
}

final class Cbor
{
    public static function encode(mixed $v): string
    {
        return match (true) {
            is_int($v) && $v >= 0  => self::head(0, $v),
            is_int($v)             => self::head(1, -1 - $v),
            $v instanceof Bytes    => self::head(2, strlen($v->b)) . $v->b,
            is_string($v)          => self::head(3, strlen($v)) . $v,
            is_array($v) && array_is_list($v)
                                   => self::head(4, count($v)) . implode('', array_map(self::encode(...), $v)),
            is_array($v)           => self::head(5, count($v)) . implode('', array_map(
                                          static fn ($k) => self::encode($k) . self::encode($v[$k]), array_keys($v))),
            $v === false           => "\xf4",
            $v === true            => "\xf5",
            $v === null            => "\xf6",
            default                => throw new \InvalidArgumentException('Tukematon tyyppi'),
        };
    }

    private static function head(int $mt, int $n): string
    {
        $mt <<= 5;
        return match (true) {
            $n < 24         => chr($mt | $n),
            $n < 0x100      => chr($mt | 24) . chr($n),
            $n < 0x10000    => chr($mt | 25) . pack('n', $n),
            $n < 0x100000000 => chr($mt | 26) . pack('N', $n),
            default         => chr($mt | 27) . pack('J', $n),
        };
    }
}
