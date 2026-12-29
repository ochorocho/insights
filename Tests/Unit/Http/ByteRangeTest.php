<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Tests\Unit\Http;

use Ochorocho\Insights\Http\ByteRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ByteRangeTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function parts(): iterable
    {
        yield 'Safari\'s first question' => ['bytes=0-1', 'bytes 0-1/1000'];
        yield 'to the end' => ['bytes=200-', 'bytes 200-999/1000'];
        yield 'beyond the end' => ['bytes=900-5000', 'bytes 900-999/1000'];
        yield 'the last bytes' => ['bytes=-100', 'bytes 900-999/1000'];
        yield 'more last bytes than there are' => ['bytes=-5000', 'bytes 0-999/1000'];
    }

    #[Test]
    #[DataProvider('parts')]
    public function aPartIsSent(string $header, string $expected): void
    {
        $range = ByteRange::fromHeader($header, 1000);

        self::assertInstanceOf(ByteRange::class, $range);
        self::assertSame($expected, $range->header(1000));
    }

    /** @return iterable<string, array{string}> */
    public static function whole(): iterable
    {
        yield 'no range' => [''];
        yield 'several' => ['bytes=0-1,5-6'];
        yield 'another unit' => ['lines=1-2'];
        yield 'backwards' => ['bytes=9-3'];
        yield 'nothing' => ['bytes=-'];
    }

    #[Test]
    #[DataProvider('whole')]
    public function anythingElseGetsTheWholeFile(string $header): void
    {
        self::assertNull(ByteRange::fromHeader($header, 1000));
    }

    #[Test]
    public function aPartOutsideTheFileIsRefused(): void
    {
        self::assertFalse(ByteRange::fromHeader('bytes=1000-', 1000));
        self::assertFalse(ByteRange::fromHeader('bytes=-0', 1000));
    }

    #[Test]
    public function aLongPartIsCut(): void
    {
        $range = ByteRange::fromHeader('bytes=0-', 10 * ByteRange::MAX_LENGTH);

        self::assertInstanceOf(ByteRange::class, $range);
        self::assertSame(ByteRange::MAX_LENGTH, $range->length);
    }
}
