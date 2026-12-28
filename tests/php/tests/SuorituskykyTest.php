<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Viimeistelykartoituksen suorituskykykorjaukset (22.12.2026) pysyvät voimassa:
 * Vitrupe lataa rajatun Bootstrapin, kronikan kuvio on kevyt eikä kronikka lataa JetBrains Monoa.
 */
final class SuorituskykyTest extends TestCase
{
    private static function juuri(): string
    {
        return dirname(__DIR__, 3);
    }

    public function testKronikanKevennykset(): void
    {
        $this->assertLessThanOrEqual(60 * 1024, (int) filesize(self::juuri() . '/images/hronika/kuvio.webp'), 'kuvio.webp');
        $this->assertStringNotContainsString('JetBrains', (string) file_get_contents(self::juuri() . '/hronika.css'),
            'kronikka käyttää järjestelmän monospacea');
    }
}
