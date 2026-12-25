<?php

declare(strict_types=1);

namespace Hypervel\Support;

use InvalidArgumentException;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Uid\Uuid;

use function bin2hex;
use function in_array;
use function is_string;
use function mb_check_encoding;
use function pack;
use function sprintf;
use function str_contains;
use function str_replace;
use function strlen;
use function substr;

class BinaryCodec
{
    private const array FORMATS = ['uuid', 'ulid'];

    private const int BINARY_LENGTH = 16;

    // Unlike Laravel, there is no register(): a custom binary format is an Attribute accessor over a #[Binary] column.

    /**
     * Encode a value to binary.
     *
     * @throws InvalidArgumentException
     */
    public static function encode(Uuid|Ulid|string|null $value, string $format): ?string
    {
        if (self::isIdentifierBytes($value, $format)) {
            return $value;
        }

        if (blank($value) && ! self::isBinary($value)) {
            return null;
        }

        // Both Symfony identifier types can supply the 16 bytes for either format.
        return match ($format) {
            'uuid' => (is_string($value) ? Uuid::fromString($value) : $value)->toBinary(),
            'ulid' => (is_string($value) ? Ulid::fromString($value) : $value)->toBinary(),
            default => throw new InvalidArgumentException("Format [{$format}] is invalid."),
        };
    }

    /**
     * Decode a binary value to string.
     *
     * @throws InvalidArgumentException
     */
    public static function decode(?string $value, string $format): ?string
    {
        $isIdentifierBytes = self::isIdentifierBytes($value, $format);

        if (! $isIdentifierBytes && blank($value) && ! self::isBinary($value)) {
            return null;
        }

        return match ($format) {
            'uuid' => ($isIdentifierBytes ? Uuid::fromBinary($value) : Uuid::fromString($value))->toString(),
            'ulid' => ($isIdentifierBytes ? Ulid::fromBinary($value) : Ulid::fromString($value))->toString(),
            default => throw new InvalidArgumentException("Format [{$format}] is invalid."),
        };
    }

    /**
     * Get the 16 bytes of a UUID written as hyphenated text, or null when the text is not a UUID.
     */
    public static function uuidToBytes(string $uuid): ?string
    {
        return Str::isUuid($uuid) ? pack('H*', str_replace('-', '', $uuid)) : null;
    }

    /**
     * Get the hyphenated text of the UUID that 16 bytes hold.
     *
     * @throws InvalidArgumentException
     */
    public static function uuidFromBytes(string $bytes): string
    {
        if (strlen($bytes) !== self::BINARY_LENGTH) {
            throw new InvalidArgumentException(sprintf('A binary UUID is %d bytes, and %d were given.', self::BINARY_LENGTH, strlen($bytes)));
        }

        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    /**
     * Get the 16 bytes of a ULID written as text, or null when the text is not a ULID.
     */
    public static function ulidToBytes(string $ulid): ?string
    {
        return Ulid::isValid($ulid) ? Ulid::fromString($ulid)->toBinary() : null;
    }

    /**
     * Get the text of the ULID that 16 bytes hold.
     *
     * @throws InvalidArgumentException
     */
    public static function ulidFromBytes(string $bytes): string
    {
        return Ulid::fromBinary($bytes)->toBase32();
    }

    /**
     * Get all available format names.
     *
     * @return list<string>
     */
    public static function formats(): array
    {
        return self::FORMATS;
    }

    /**
     * Determine if the value is the 16 bytes of an identifier in one of the formats.
     *
     * @phpstan-assert-if-true =string $value
     */
    private static function isIdentifierBytes(mixed $value, string $format): bool
    {
        return is_string($value)
            && strlen($value) === self::BINARY_LENGTH
            && in_array($format, self::FORMATS, true);
    }

    /**
     * Determine if the given value is binary data.
     *
     * This is a content heuristic, not an identifier-format check. Pass UUID
     * and ULID values through encode() or decode() instead of choosing a parser.
     *
     * @phpstan-assert-if-true =string $value
     */
    public static function isBinary(mixed $value): bool
    {
        if (! is_string($value) || $value === '') {
            return false;
        }

        if (str_contains($value, "\0")) {
            return true;
        }

        return ! mb_check_encoding($value, 'UTF-8');
    }
}
