<?php

declare(strict_types=1);

namespace Minecraft\Tests\Unit;

use Minecraft\Support\Nbt;
use Minecraft\Support\NbtTag;
use Minecraft\Tests\Support\NbtWriter;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class NbtTest extends TestCase
{
    public function test_decodes_every_common_tag(): void
    {
        $file = NbtWriter::file([
            'byte' => [1, -5],
            'short' => [2, -300],
            'int' => [3, -70000],
            'long' => [4, 1234567890123],
            'float' => [5, 1.5],
            'double' => [6, -2.25],
            'bytes' => [7, [-128, 0, 127]],
            'string' => [8, 'Hellö'],
            'list' => [9, [8, ['a', 'b']]],
            'nested' => [10, ['inner' => [3, 7]]],
            'ints' => [11, [1, -2]],
            'longs' => [12, [-1, 0, 9223372036854775807]],
        ]);

        $this->assertSame([
            'byte' => -5,
            'short' => -300,
            'int' => -70000,
            'long' => 1234567890123,
            'float' => 1.5,
            'double' => -2.25,
            'bytes' => [-128, 0, 127],
            'string' => 'Hellö',
            'list' => ['a', 'b'],
            'nested' => ['inner' => 7],
            'ints' => [1, -2],
            'longs' => [-1, 0, 9223372036854775807],
        ], Nbt::decode($file));
    }

    public function test_round_trips_every_tag_type_byte_for_byte(): void
    {
        $raw = NbtWriter::file([
            'byte_min' => [1, -128],
            'byte_max' => [1, 127],
            'byte_offhand' => [1, -106],
            'short_min' => [2, -32768],
            'short_max' => [2, 32767],
            'int_min' => [3, -2147483648],
            'int_max' => [3, 2147483647],
            'long_neg' => [4, -9223372036854775807 - 1],
            'long_pos' => [4, 9223372036854775807],
            'float_val' => [5, -17.25],
            'double_val' => [6, 107.94321],
            'byte_array_empty' => [7, []],
            'byte_array' => [7, [-128, -1, 0, 42, 127]],
            'utf8_string' => [8, 'Hellö §6World ⚔'],
            'empty_end_list' => [9, [0, []]],
            'empty_compound_list' => [9, [10, []]],
            'empty_string_list' => [9, [8, []]],
            'nested_list' => [9, [9, [[3, [1, 2]], [3, [-3]]]]],
            'compound_empty' => [10, []],
            'compound' => [10, [
                'id' => [8, 'minecraft:diamond_sword'],
                'Slot' => [1, 0],
                'count' => [3, 1],
            ]],
            'int_array' => [11, [-2147483648, 0, 12345, 2147483647]],
            'long_array' => [12, [-1, 0, 123456789012345]],
        ], gzip: false);

        $parsed = Nbt::parse($raw);

        $this->assertFalse($parsed['gzip']);
        $this->assertSame('', $parsed['name']);
        $this->assertSame(NbtTag::END, $parsed['tag']->get('empty_end_list')?->listType);
        $this->assertSame(NbtTag::COMPOUND, $parsed['tag']->get('empty_compound_list')?->listType);
        $this->assertSame(NbtTag::STRING, $parsed['tag']->get('empty_string_list')?->listType);

        $reencoded = Nbt::encode($parsed['tag'], gzip: false, name: $parsed['name']);

        $this->assertSame($raw, $reencoded);
    }

    public function test_round_trips_gzipped_data_losslessly(): void
    {
        $uncompressed = NbtWriter::file([
            'DataVersion' => [3, 4325],
            'Health' => [5, 20.0],
            'Pos' => [9, [6, [10.5, 64.0, -25.25]]],
            'UUID' => [11, [110786964, 1156138790, -1514210102, -1875334411]],
            'EnderItems' => [9, [10, []]],
        ], gzip: false);
        $gzipped = (string) gzencode($uncompressed);

        $parsed = Nbt::parse($gzipped);
        $this->assertTrue($parsed['gzip']);

        $reencoded = Nbt::encode($parsed['tag'], gzip: true, name: $parsed['name']);
        $this->assertTrue(Nbt::isGzipped($reencoded));
        $this->assertSame($uncompressed, gzdecode($reencoded));
    }

    public function test_reads_uncompressed_data(): void
    {
        $this->assertSame(['a' => 1], Nbt::decode(NbtWriter::file(['a' => [1, 1]], gzip: false)));
    }

    public function test_rejects_truncated_data(): void
    {
        $this->expectException(UnexpectedValueException::class);

        Nbt::decode(mb_substr(NbtWriter::file(['text' => [8, 'abcdef']], gzip: false), 0, 10, '8bit'));
    }
}
