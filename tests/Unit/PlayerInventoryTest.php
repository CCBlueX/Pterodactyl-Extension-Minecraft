<?php

declare(strict_types=1);

namespace Minecraft\Tests\Unit;

use InvalidArgumentException;
use Minecraft\Support\Nbt;
use Minecraft\Support\NbtTag;
use Minecraft\Support\PlayerData;
use Minecraft\Support\PlayerInventory;
use Minecraft\Tests\Support\NbtWriter;
use PHPUnit\Framework\TestCase;

final class PlayerInventoryTest extends TestCase
{
    public function test_moves_swaps_and_deletes_items_in_modern_player_nbt_preserving_other_tags(): void
    {
        $raw = NbtWriter::file([
            'DataVersion' => [3, 4325],
            'Health' => [5, 19.5],
            'UUID' => [11, [1, 2, 3, 4]],
            'ModCustomBytes' => [7, [-1, 0, 127]],
            'Inventory' => [9, [10, [
                ['Slot' => [1, 0], 'id' => [8, 'minecraft:diamond_sword'], 'count' => [3, 1]],
                ['Slot' => [1, 9], 'id' => [8, 'minecraft:cobblestone'], 'count' => [3, 64]],
            ]]],
            'equipment' => [10, [
                'head' => [10, ['id' => [8, 'minecraft:diamond_helmet'], 'count' => [3, 1]]],
            ]],
            'EnderItems' => [9, [10, []]],
        ]);

        $parsed = Nbt::parse($raw);
        $root = $parsed['tag'];

        // Move cobblestone from main[0] into ender_chest[5]
        PlayerInventory::move($root, ['section' => 'main', 'slot' => 0], ['section' => 'ender_chest', 'slot' => 5]);

        // Swap hotbar[0] sword with armor head helmet
        PlayerInventory::move($root, ['section' => 'hotbar', 'slot' => 0], ['section' => 'armor', 'slot' => 'head']);

        // Move offhand from ender_chest[5]
        PlayerInventory::move($root, ['section' => 'ender_chest', 'slot' => 5], ['section' => 'offhand', 'slot' => 0]);

        // Re-encode and decode to verify full binary integrity
        $reencoded = Nbt::encode($root, gzip: $parsed['gzip'], name: $parsed['name']);
        $roundTripped = Nbt::parse($reencoded)['tag'];
        $data = PlayerData::fromNbt($roundTripped->toPlain());

        $this->assertSame('minecraft:diamond_helmet', $data['inventory']['hotbar'][0]['id']);
        $this->assertSame('minecraft:diamond_sword', $data['inventory']['armor']['head']['id']);
        $this->assertSame('minecraft:cobblestone', $data['inventory']['offhand']['id']);
        $this->assertNull($data['inventory']['main'][0]);
        $this->assertNull($data['ender_chest'][5]);

        // Equipment items must not carry a Slot tag
        $this->assertNull($roundTripped->get('equipment')?->get('head')?->get('Slot'));
        $this->assertNull($roundTripped->get('equipment')?->get('offhand')?->get('Slot'));

        // Unrelated tags preserved with exact types
        $this->assertSame(NbtTag::FLOAT, $roundTripped->get('Health')?->type);
        $this->assertSame(19.5, $roundTripped->get('Health')?->value);
        $this->assertSame(NbtTag::INT_ARRAY, $roundTripped->get('UUID')?->type);
        $this->assertSame([1, 2, 3, 4], $roundTripped->get('UUID')?->value);
        $this->assertSame(NbtTag::BYTE_ARRAY, $roundTripped->get('ModCustomBytes')?->type);
        $this->assertSame([-1, 0, 127], $roundTripped->get('ModCustomBytes')?->value);

        // Delete offhand
        $this->assertTrue(PlayerInventory::delete($roundTripped, ['section' => 'offhand', 'slot' => 0]));
        $this->assertFalse(PlayerInventory::delete($roundTripped, ['section' => 'offhand', 'slot' => 0]));
        $this->assertNull(PlayerData::fromNbt($roundTripped->toPlain())['inventory']['offhand']);
    }

    public function test_moves_and_deletes_legacy_armor_and_offhand_slots(): void
    {
        $raw = NbtWriter::file([
            'DataVersion' => [3, 3700],
            'Inventory' => [9, [10, [
                ['Slot' => [1, 103], 'id' => [8, 'minecraft:iron_helmet'], 'Count' => [1, 1]],
                ['Slot' => [1, -106], 'id' => [8, 'minecraft:torch'], 'Count' => [1, 16]],
            ]]],
        ]);

        $root = Nbt::parse($raw)['tag'];

        PlayerInventory::move($root, ['section' => 'armor', 'slot' => 'head'], ['section' => 'hotbar', 'slot' => 4]);
        PlayerInventory::move($root, ['section' => 'offhand', 'slot' => 0], ['section' => 'main', 'slot' => 2]);

        $reencoded = Nbt::encode($root, gzip: true);
        $plain = Nbt::decode($reencoded);
        $data = PlayerData::fromNbt($plain);

        $this->assertNull($plain['equipment'] ?? null);
        $this->assertNull($data['inventory']['armor']['head']);
        $this->assertNull($data['inventory']['offhand']);
        $this->assertSame('minecraft:iron_helmet', $data['inventory']['hotbar'][4]['id']);
        $this->assertSame('minecraft:torch', $data['inventory']['main'][2]['id']);

        // Move back to offhand uses legacy Slot = -106
        PlayerInventory::move($root, ['section' => 'main', 'slot' => 2], ['section' => 'offhand', 'slot' => 0]);
        $decoded = Nbt::parse(Nbt::encode($root))['tag'];
        $this->assertSame('minecraft:torch', PlayerData::fromNbt($decoded->toPlain())['inventory']['offhand']['id']);
    }

    public function test_edits_items_inside_modern_shulker_boxes(): void
    {
        $raw = NbtWriter::file([
            'DataVersion' => [3, 4325],
            'Inventory' => [9, [10, [
                [
                    'Slot' => [1, 0],
                    'id' => [8, 'minecraft:purple_shulker_box'],
                    'count' => [3, 1],
                    'components' => [10, [
                        'minecraft:container' => [9, [10, [
                            ['slot' => [3, 0], 'item' => [10, ['id' => [8, 'minecraft:diamond'], 'count' => [3, 32]]]],
                            ['slot' => [3, 5], 'item' => [10, ['id' => [8, 'minecraft:emerald'], 'count' => [3, 16]]]],
                        ]]],
                    ]],
                ],
                ['Slot' => [1, 1], 'id' => [8, 'minecraft:gold_ingot'], 'count' => [3, 10]],
            ]]],
        ]);

        $root = Nbt::parse($raw)['tag'];

        // Swap two items inside the shulker box
        PlayerInventory::move(
            $root,
            ['section' => 'hotbar', 'slot' => 0, 'container_slot' => 0],
            ['section' => 'hotbar', 'slot' => 0, 'container_slot' => 5],
        );

        // Move gold ingot from hotbar[1] into shulker box slot 10
        PlayerInventory::move(
            $root,
            ['section' => 'hotbar', 'slot' => 1],
            ['section' => 'hotbar', 'slot' => 0, 'container_slot' => 10],
        );

        // Delete emerald (now at slot 0 inside shulker)
        $this->assertTrue(PlayerInventory::delete($root, ['section' => 'hotbar', 'slot' => 0, 'container_slot' => 0]));

        $reencoded = Nbt::encode($root);
        $data = PlayerData::fromNbt(Nbt::decode($reencoded));
        $shulker = $data['inventory']['hotbar'][0];

        $this->assertNull($data['inventory']['hotbar'][1]);
        $this->assertNull($shulker['container'][0]);
        $this->assertSame('minecraft:diamond', $shulker['container'][5]['id']);
        $this->assertSame('minecraft:gold_ingot', $shulker['container'][10]['id']);
        $this->assertSame(10, $shulker['container'][10]['count']);
    }

    public function test_edits_items_inside_legacy_shulker_boxes(): void
    {
        $raw = NbtWriter::file([
            'DataVersion' => [3, 3700],
            'Inventory' => [9, [10, [
                [
                    'Slot' => [1, 0],
                    'id' => [8, 'minecraft:shulker_box'],
                    'Count' => [1, 1],
                    'tag' => [10, [
                        'BlockEntityTag' => [10, [
                            'id' => [8, 'minecraft:shulker_box'],
                            'Items' => [9, [10, [
                                ['Slot' => [1, 2], 'id' => [8, 'minecraft:iron_ingot'], 'Count' => [1, 64]],
                            ]]],
                        ]],
                    ]],
                ],
            ]]],
        ]);

        $root = Nbt::parse($raw)['tag'];

        PlayerInventory::move(
            $root,
            ['section' => 'hotbar', 'slot' => 0, 'container_slot' => 2],
            ['section' => 'hotbar', 'slot' => 0, 'container_slot' => 14],
        );

        $data = PlayerData::fromNbt(Nbt::decode(Nbt::encode($root)));
        $this->assertNull($data['inventory']['hotbar'][0]['container'][2]);
        $this->assertSame('minecraft:iron_ingot', $data['inventory']['hotbar'][0]['container'][14]['id']);

        $this->assertTrue(PlayerInventory::delete($root, ['section' => 'hotbar', 'slot' => 0, 'container_slot' => 14]));
        $this->assertNull(PlayerData::fromNbt(Nbt::decode(Nbt::encode($root)))['inventory']['hotbar'][0]['container'][14]);
    }

    public function test_prevents_nesting_shulker_boxes(): void
    {
        $raw = NbtWriter::file([
            'DataVersion' => [3, 4325],
            'Inventory' => [9, [10, [
                ['Slot' => [1, 0], 'id' => [8, 'minecraft:shulker_box'], 'count' => [3, 1]],
                ['Slot' => [1, 1], 'id' => [8, 'minecraft:red_shulker_box'], 'count' => [3, 1]],
            ]]],
        ]);

        $root = Nbt::parse($raw)['tag'];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Shulker boxes cannot be placed inside another shulker box.');

        PlayerInventory::move(
            $root,
            ['section' => 'hotbar', 'slot' => 1],
            ['section' => 'hotbar', 'slot' => 0, 'container_slot' => 0],
        );
    }

    public function test_deletes_item_inside_bundle(): void
    {
        $raw = NbtWriter::file([
            'DataVersion' => [3, 4325],
            'Inventory' => [9, [10, [
                [
                    'Slot' => [1, 0],
                    'id' => [8, 'minecraft:bundle'],
                    'count' => [3, 1],
                    'components' => [10, [
                        'minecraft:bundle_contents' => [9, [10, [
                            ['id' => [8, 'minecraft:apple'], 'count' => [3, 5]],
                            ['id' => [8, 'minecraft:bread'], 'count' => [3, 3]],
                        ]]],
                    ]],
                ],
            ]]],
        ]);

        $root = Nbt::parse($raw)['tag'];
        $this->assertTrue(PlayerInventory::delete($root, ['section' => 'hotbar', 'slot' => 0, 'bundle_index' => 0]));

        $bundle = PlayerData::fromNbt(Nbt::decode(Nbt::encode($root)))['inventory']['hotbar'][0]['bundle'];
        $this->assertCount(1, $bundle);
        $this->assertSame('minecraft:bread', $bundle[0]['id']);
    }
}
