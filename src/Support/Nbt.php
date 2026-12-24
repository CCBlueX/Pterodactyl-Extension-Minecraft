<?php

declare(strict_types=1);

namespace Minecraft\Support;

use UnexpectedValueException;

/**
 * Lossless reader and writer for Java edition NBT (big-endian, optionally gzipped).
 */
final class Nbt
{
    private const int MAX_DEPTH = 64;

    private const int MAX_INFLATED_BYTES = 16 * 1024 * 1024;

    private int $offset = 0;

    private readonly int $length;

    private function __construct(private readonly string $data)
    {
        $this->length = mb_strlen($data, '8bit');
    }

    public static function isGzipped(string $data): bool
    {
        return str_starts_with($data, "\x1f\x8b");
    }

    /** @return array<string, mixed> */
    public static function decode(string $data): array
    {
        $plain = self::parse($data)['tag']->toPlain();

        return is_array($plain) ? $plain : [];
    }

    /** @return array{name: string, tag: NbtTag, gzip: bool} */
    public static function parse(string $data): array
    {
        $gzip = self::isGzipped($data);

        if ($gzip) {
            $data = @gzdecode($data, self::MAX_INFLATED_BYTES);

            if ($data === false) {
                throw new UnexpectedValueException('The NBT data could not be decompressed.');
            }
        }

        $reader = new self($data);

        if ($reader->unsigned(1) !== NbtTag::COMPOUND) {
            throw new UnexpectedValueException('The NBT data does not start with a compound tag.');
        }

        $name = $reader->string();

        return [
            'name' => $name,
            'tag' => $reader->compoundTag(0),
            'gzip' => $gzip,
        ];
    }

    public static function encode(NbtTag $root, bool $gzip = true, string $name = ''): string
    {
        if ($root->type !== NbtTag::COMPOUND || ! is_array($root->value)) {
            throw new UnexpectedValueException('The NBT root tag must be a compound tag.');
        }

        $binary = chr(NbtTag::COMPOUND).self::encodeString($name).self::encodeCompound($root->value, 0);

        if (! $gzip) {
            return $binary;
        }

        $compressed = gzencode($binary);

        if ($compressed === false) {
            throw new UnexpectedValueException('The NBT data could not be compressed.');
        }

        return $compressed;
    }

    /** @param array<string, NbtTag> $entries */
    private static function encodeCompound(array $entries, int $depth): string
    {
        self::assertDepth($depth);
        $out = '';

        foreach ($entries as $name => $tag) {
            if (! $tag instanceof NbtTag) {
                throw new UnexpectedValueException('Compound entry must be an NbtTag instance.');
            }

            $out .= chr($tag->type).self::encodeString((string) $name).self::encodePayload($tag, $depth + 1);
        }

        return $out."\x00";
    }

    private static function encodePayload(NbtTag $tag, int $depth): string
    {
        return match ($tag->type) {
            NbtTag::BYTE => pack('c', (int) $tag->value),
            NbtTag::SHORT => pack('n', ((int) $tag->value) & 0xFFFF),
            NbtTag::INT => pack('N', ((int) $tag->value) & 0xFFFFFFFF),
            NbtTag::LONG => pack('J', (int) $tag->value),
            NbtTag::FLOAT => pack('G', (float) $tag->value),
            NbtTag::DOUBLE => pack('E', (float) $tag->value),
            NbtTag::BYTE_ARRAY => self::encodeByteArray(is_array($tag->value) ? $tag->value : []),
            NbtTag::STRING => self::encodeString((string) $tag->value),
            NbtTag::LIST => self::encodeList($tag, $depth),
            NbtTag::COMPOUND => self::encodeCompound(is_array($tag->value) ? $tag->value : [], $depth),
            NbtTag::INT_ARRAY => self::encodeIntArray(is_array($tag->value) ? $tag->value : []),
            NbtTag::LONG_ARRAY => self::encodeLongArray(is_array($tag->value) ? $tag->value : []),
            default => throw new UnexpectedValueException("Unknown NBT tag type {$tag->type}."),
        };
    }

    /** @param list<int> $values */
    private static function encodeByteArray(array $values): string
    {
        return pack('N', count($values)).($values === [] ? '' : pack('c*', ...$values));
    }

    /** @param list<int> $values */
    private static function encodeIntArray(array $values): string
    {
        $out = pack('N', count($values));

        foreach ($values as $value) {
            $out .= pack('N', ((int) $value) & 0xFFFFFFFF);
        }

        return $out;
    }

    /** @param list<int> $values */
    private static function encodeLongArray(array $values): string
    {
        $out = pack('N', count($values));

        foreach ($values as $value) {
            $out .= pack('J', (int) $value);
        }

        return $out;
    }

    private static function encodeList(NbtTag $tag, int $depth): string
    {
        self::assertDepth($depth);
        $items = is_array($tag->value) ? array_values($tag->value) : [];
        $elementType = $tag->listType ?? ($items !== [] && $items[0] instanceof NbtTag ? $items[0]->type : NbtTag::END);

        if ($items !== [] && $elementType === NbtTag::END) {
            if (! $items[0] instanceof NbtTag) {
                throw new UnexpectedValueException('List entry must be an NbtTag instance.');
            }

            $elementType = $items[0]->type;
        }

        $out = chr($elementType).pack('N', count($items));

        foreach ($items as $item) {
            if (! $item instanceof NbtTag || $item->type !== $elementType) {
                throw new UnexpectedValueException("NBT list items must all have tag type {$elementType}.");
            }

            $out .= self::encodePayload($item, $depth + 1);
        }

        return $out;
    }

    private static function encodeString(string $value): string
    {
        $length = mb_strlen($value, '8bit');

        if ($length > 0xFFFF) {
            throw new UnexpectedValueException('The NBT string exceeds the 65535 byte limit.');
        }

        return pack('n', $length).$value;
    }

    private static function assertDepth(int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new UnexpectedValueException('The NBT data is nested too deeply.');
        }
    }

    private function compoundTag(int $depth): NbtTag
    {
        self::assertDepth($depth);
        $values = [];

        while (($type = $this->unsigned(1)) !== NbtTag::END) {
            $name = $this->string();
            $values[$name] = $this->payloadTag($type, $depth + 1);
        }

        return NbtTag::compound($values);
    }

    private function payloadTag(int $type, int $depth): NbtTag
    {
        return match ($type) {
            NbtTag::BYTE => NbtTag::byte($this->signed(1)),
            NbtTag::SHORT => NbtTag::short($this->signed(2)),
            NbtTag::INT => NbtTag::int($this->signed(4)),
            NbtTag::LONG => NbtTag::long($this->signed(8)),
            NbtTag::FLOAT => NbtTag::float((float) unpack('G', $this->take(4))[1]),
            NbtTag::DOUBLE => NbtTag::double((float) unpack('E', $this->take(8))[1]),
            NbtTag::BYTE_ARRAY => NbtTag::byteArray($this->byteArray()),
            NbtTag::STRING => NbtTag::string($this->string()),
            NbtTag::LIST => $this->listTag($depth),
            NbtTag::COMPOUND => $this->compoundTag($depth),
            NbtTag::INT_ARRAY => NbtTag::intArray($this->numbers(4)),
            NbtTag::LONG_ARRAY => NbtTag::longArray($this->numbers(8)),
            default => throw new UnexpectedValueException("Unknown NBT tag type {$type}."),
        };
    }

    private function listTag(int $depth): NbtTag
    {
        self::assertDepth($depth);
        $type = $this->unsigned(1);
        $count = $this->signed(4);

        if ($count < 0) {
            throw new UnexpectedValueException('The NBT data is truncated.');
        }

        if ($count > 0 && $type === NbtTag::END) {
            throw new UnexpectedValueException('Invalid empty tag type in non-empty NBT list.');
        }

        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $items[] = $this->payloadTag($type, $depth + 1);
        }

        return NbtTag::list($type, $items);
    }

    /** @return list<int> */
    private function byteArray(): array
    {
        $count = $this->arrayLength(1);

        if ($count === 0) {
            return [];
        }

        return array_values(unpack('c*', $this->take($count)) ?: []);
    }

    /** @return list<int> */
    private function numbers(int $width): array
    {
        $count = $this->arrayLength($width);
        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $items[] = $this->signed($width);
        }

        return $items;
    }

    private function arrayLength(int $width): int
    {
        $count = $this->signed(4);

        if ($count < 0 || $count * $width > $this->length - $this->offset) {
            throw new UnexpectedValueException('The NBT data is truncated.');
        }

        return $count;
    }

    private function string(): string
    {
        return $this->take($this->unsigned(2));
    }

    private function unsigned(int $bytes): int
    {
        return unpack($bytes === 1 ? 'C' : 'n', $this->take($bytes))[1];
    }

    private function signed(int $bytes): int
    {
        $value = match ($bytes) {
            1 => unpack('c', $this->take(1))[1],
            2 => unpack('n', $this->take(2))[1],
            4 => unpack('N', $this->take(4))[1],
            8 => unpack('J', $this->take(8))[1],
        };

        return match ($bytes) {
            2 => $value >= 0x8000 ? $value - 0x10000 : $value,
            4 => $value >= 0x80000000 ? $value - 0x100000000 : $value,
            default => $value,
        };
    }

    private function take(int $bytes): string
    {
        if ($this->offset + $bytes > $this->length) {
            throw new UnexpectedValueException('The NBT data is truncated.');
        }

        $chunk = mb_substr($this->data, $this->offset, $bytes, '8bit');
        $this->offset += $bytes;

        return $chunk;
    }
}
