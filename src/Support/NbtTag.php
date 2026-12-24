<?php

declare(strict_types=1);

namespace Minecraft\Support;

use UnexpectedValueException;

/**
 * Typed NBT node preserving exact binary tag types for lossless round-trip encoding.
 */
final class NbtTag
{
    public const int END = 0;

    public const int BYTE = 1;

    public const int SHORT = 2;

    public const int INT = 3;

    public const int LONG = 4;

    public const int FLOAT = 5;

    public const int DOUBLE = 6;

    public const int BYTE_ARRAY = 7;

    public const int STRING = 8;

    public const int LIST = 9;

    public const int COMPOUND = 10;

    public const int INT_ARRAY = 11;

    public const int LONG_ARRAY = 12;

    public function __construct(
        public readonly int $type,
        public mixed $value,
        public ?int $listType = null,
    ) {}

    public static function byte(int $value): self
    {
        return new self(self::BYTE, $value);
    }

    public static function short(int $value): self
    {
        return new self(self::SHORT, $value);
    }

    public static function int(int $value): self
    {
        return new self(self::INT, $value);
    }

    public static function long(int $value): self
    {
        return new self(self::LONG, $value);
    }

    public static function float(float $value): self
    {
        return new self(self::FLOAT, $value);
    }

    public static function double(float $value): self
    {
        return new self(self::DOUBLE, $value);
    }

    /** @param list<int> $values */
    public static function byteArray(array $values): self
    {
        return new self(self::BYTE_ARRAY, array_values($values));
    }

    public static function string(string $value): self
    {
        return new self(self::STRING, $value);
    }

    /** @param list<self> $items */
    public static function list(int $elementType, array $items = []): self
    {
        return new self(self::LIST, array_values($items), $elementType);
    }

    /** @param array<string, self> $entries */
    public static function compound(array $entries = []): self
    {
        return new self(self::COMPOUND, $entries);
    }

    /** @param list<int> $values */
    public static function intArray(array $values): self
    {
        return new self(self::INT_ARRAY, array_values($values));
    }

    /** @param list<int> $values */
    public static function longArray(array $values): self
    {
        return new self(self::LONG_ARRAY, array_values($values));
    }

    public function get(string $key): ?self
    {
        if ($this->type !== self::COMPOUND || ! is_array($this->value)) {
            return null;
        }

        $child = $this->value[$key] ?? null;

        return $child instanceof self ? $child : null;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    public function set(string $key, self $tag): void
    {
        if ($this->type !== self::COMPOUND || ! is_array($this->value)) {
            throw new UnexpectedValueException('Cannot set a named field on a non-compound NBT tag.');
        }

        $this->value[$key] = $tag;
    }

    public function remove(string $key): void
    {
        if ($this->type !== self::COMPOUND || ! is_array($this->value)) {
            return;
        }

        unset($this->value[$key]);
    }

    public function copy(): self
    {
        if ($this->type === self::COMPOUND && is_array($this->value)) {
            $copied = [];

            foreach ($this->value as $key => $child) {
                $copied[(string) $key] = $child instanceof self ? $child->copy() : $child;
            }

            return new self(self::COMPOUND, $copied);
        }

        if ($this->type === self::LIST && is_array($this->value)) {
            return new self(
                self::LIST,
                array_map(static fn (mixed $child): mixed => $child instanceof self ? $child->copy() : $child, array_values($this->value)),
                $this->listType,
            );
        }

        return new self($this->type, $this->value, $this->listType);
    }

    public function toPlain(): mixed
    {
        if ($this->type === self::COMPOUND && is_array($this->value)) {
            $out = [];

            foreach ($this->value as $key => $child) {
                $out[(string) $key] = $child instanceof self ? $child->toPlain() : $child;
            }

            return $out;
        }

        if ($this->type === self::LIST && is_array($this->value)) {
            return array_values(array_map(
                static fn (mixed $child): mixed => $child instanceof self ? $child->toPlain() : $child,
                $this->value,
            ));
        }

        return $this->value;
    }
}
