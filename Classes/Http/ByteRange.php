<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Http;

/**
 * The part of a file a player asks for with "Range: bytes=…". Safari plays no
 * video without, and no browser can jump in one.
 */
final readonly class ByteRange
{
    /** A longer part is cut, which HTTP allows: the player asks for the rest, and no request holds a whole video. */
    public const MAX_LENGTH = 2_097_152;

    private function __construct(public int $start, public int $length) {}

    /**
     * @return self|false|null Null to send the whole file (no range, or several), false for one outside the file
     */
    public static function fromHeader(string $header, int $size): self|false|null
    {
        if (preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $match) !== 1 || ($match[1] === '' && $match[2] === '')) {
            return null;
        }
        if ($match[1] === '') {
            // The last bytes
            $start = max(0, $size - (int)$match[2]);
            $end = $size - 1;
        } else {
            $start = (int)$match[1];
            $end = $match[2] === '' ? $size - 1 : min((int)$match[2], $size - 1);
            if ($match[2] !== '' && (int)$match[2] < $start) {
                return null;
            }
        }
        if ($start >= $size) {
            return false;
        }

        return new self($start, min($end - $start + 1, self::MAX_LENGTH));
    }

    public function header(int $size): string
    {
        return sprintf('bytes %d-%d/%d', $this->start, $this->start + $this->length - 1, $size);
    }
}
