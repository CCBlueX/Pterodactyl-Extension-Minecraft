<?php

declare(strict_types=1);

namespace Minecraft\Tests\Unit;

use Minecraft\Support\PlayerData;
use PHPUnit\Framework\TestCase;

final class PlayerDataTest extends TestCase
{
    public function test_reads_the_current_inventory_format_with_rich_metadata(): void
    {
        $data = PlayerData::fromNbt([
            'Health' => 17.5,
            'foodLevel' => 18,
            'XpLevel' => 30,
            'playerGameType' => 1,
            'Dimension' => 'minecraft:the_nether',
            'Pos' => [107.94, 64.0, -127.81],
            'Inventory' => [
                [
                    'Slot' => 0,
                    'id' => 'minecraft:diamond_sword',
                    'count' => 1,
                    'components' => [
                        'minecraft:enchantments' => ['minecraft:sharpness' => 5, 'minecraft:unbreaking' => 3],
                        'minecraft:custom_name' => '"Blade"',
                        'minecraft:lore' => [
                            '{"text":"Forged in fire","color":"gold"}',
                            ['text' => 'Second ', 'extra' => [['text' => 'line']]],
                        ],
                        'minecraft:damage' => 12,
                        'minecraft:unbreakable' => [],
                    ],
                ],
                [
                    'Slot' => 1,
                    'id' => 'minecraft:enchanted_book',
                    'count' => 1,
                    'components' => [
                        'minecraft:stored_enchantments' => ['levels' => ['minecraft:mending' => 1], 'show_in_tooltip' => 1],
                    ],
                ],
                [
                    'Slot' => 2,
                    'id' => 'minecraft:potion',
                    'count' => 1,
                    'components' => [
                        'minecraft:potion_contents' => [
                            'potion' => 'minecraft:strong_healing',
                            'custom_effects' => [['id' => 'minecraft:speed', 'amplifier' => 1, 'duration' => 600]],
                        ],
                    ],
                ],
                [
                    'Slot' => 3,
                    'id' => 'minecraft:shulker_box',
                    'count' => 1,
                    'components' => [
                        'minecraft:custom_name' => ['text' => 'Gear Box'],
                        'minecraft:container' => [
                            ['slot' => 0, 'item' => ['id' => 'minecraft:diamond', 'count' => 64]],
                            ['slot' => 26, 'item' => ['id' => 'minecraft:golden_apple', 'count' => 8]],
                        ],
                    ],
                ],
                [
                    'Slot' => 4,
                    'id' => 'minecraft:blue_bundle',
                    'count' => 1,
                    'components' => [
                        'minecraft:bundle_contents' => [
                            ['id' => 'minecraft:torch', 'count' => 32],
                            ['id' => 'minecraft:coal', 'count' => 16],
                        ],
                    ],
                ],
                ['Slot' => 9, 'id' => 'minecraft:cobblestone', 'count' => 64],
            ],
            'equipment' => [
                'head' => [
                    'id' => 'minecraft:leather_helmet',
                    'count' => 1,
                    'components' => [
                        'minecraft:dyed_color' => ['rgb' => 0xFF5500],
                        'minecraft:trim' => ['pattern' => 'minecraft:silence', 'material' => 'minecraft:amethyst'],
                    ],
                ],
                'offhand' => ['id' => 'minecraft:shield', 'count' => 1],
            ],
            'EnderItems' => [['Slot' => 26, 'id' => 'minecraft:emerald', 'count' => 3]],
        ]);

        $sword = $data['inventory']['hotbar'][0];
        $this->assertSame('minecraft:diamond_sword', $sword['id']);
        $this->assertSame(1, $sword['count']);
        $this->assertSame('Blade', $sword['name']);
        $this->assertTrue($sword['custom_name']);
        $this->assertTrue($sword['enchanted']);
        $this->assertSame([
            ['id' => 'minecraft:sharpness', 'level' => 5],
            ['id' => 'minecraft:unbreaking', 'level' => 3],
        ], $sword['enchantments']);
        $this->assertSame(['Forged in fire', 'Second line'], $sword['lore']);
        $this->assertSame(12, $sword['damage']);
        $this->assertSame(1561, $sword['max_damage']);
        $this->assertTrue($sword['unbreakable']);

        $book = $data['inventory']['hotbar'][1];
        $this->assertTrue($book['enchanted']);
        $this->assertSame([['id' => 'minecraft:mending', 'level' => 1]], $book['stored_enchantments']);

        $potion = $data['inventory']['hotbar'][2];
        $this->assertSame('minecraft:strong_healing', $potion['potion']);
        $this->assertSame([['id' => 'minecraft:speed', 'amplifier' => 1, 'duration' => 600]], $potion['potion_effects']);

        $shulker = $data['inventory']['hotbar'][3];
        $this->assertSame('Gear Box', $shulker['name']);
        $this->assertCount(27, $shulker['container']);
        $this->assertSame('minecraft:diamond', $shulker['container'][0]['id']);
        $this->assertSame(64, $shulker['container'][0]['count']);
        $this->assertNull($shulker['container'][1]);
        $this->assertSame('minecraft:golden_apple', $shulker['container'][26]['id']);

        $bundle = $data['inventory']['hotbar'][4];
        $this->assertCount(2, $bundle['bundle']);
        $this->assertSame('minecraft:torch', $bundle['bundle'][0]['id']);
        $this->assertSame(16, $bundle['bundle'][1]['count']);

        $helmet = $data['inventory']['armor']['head'];
        $this->assertSame('#ff5500', $helmet['dyed_color']);
        $this->assertSame(['pattern' => 'minecraft:silence', 'material' => 'minecraft:amethyst'], $helmet['trim']);
        $this->assertSame(55, $helmet['max_damage']);

        $this->assertSame('minecraft:cobblestone', $data['inventory']['main'][0]['id']);
        $this->assertSame('minecraft:shield', $data['inventory']['offhand']['id']);
        $this->assertSame(3, $data['ender_chest'][26]['count']);
        $this->assertCount(27, $data['inventory']['main']);
        $this->assertSame([17.5, 18, 30, 'creative', 'the_nether', [107.9, 64.0, -127.8]], [$data['health'], $data['food'], $data['xp_level'], $data['game_mode'], $data['dimension'], $data['position']]);
    }

    public function test_reads_the_legacy_inventory_format(): void
    {
        $data = PlayerData::fromNbt([
            'Dimension' => -1,
            'Inventory' => [
                [
                    'Slot' => 103,
                    'id' => 'minecraft:iron_helmet',
                    'Count' => 1,
                    'tag' => [
                        'Damage' => 12,
                        'Unbreakable' => 1,
                        'display' => [
                            'Name' => '{"text":"§6Crown"}',
                            'Lore' => ['{"text":"Royal"}'],
                        ],
                        'Enchantments' => [['id' => 'minecraft:unbreaking', 'lvl' => 2]],
                    ],
                ],
                [
                    'Slot' => 0,
                    'id' => 'minecraft:red_shulker_box',
                    'Count' => 1,
                    'tag' => [
                        'BlockEntityTag' => [
                            'Items' => [
                                ['Slot' => 5, 'id' => 'minecraft:netherite_ingot', 'Count' => 4],
                            ],
                        ],
                    ],
                ],
                [
                    'Slot' => 1,
                    'id' => 'minecraft:potion',
                    'Count' => 1,
                    'tag' => [
                        'Potion' => 'minecraft:swiftness',
                        'CustomPotionEffects' => [['Id' => 10, 'Amplifier' => 0, 'Duration' => 400]],
                    ],
                ],
                [
                    'Slot' => 2,
                    'id' => 'minecraft:bundle',
                    'Count' => 1,
                    'tag' => [
                        'Items' => [['id' => 'minecraft:apple', 'Count' => 5]],
                    ],
                ],
                ['Slot' => -106, 'id' => 'minecraft:torch', 'Count' => 16],
            ],
        ]);

        $helmet = $data['inventory']['armor']['head'];
        $this->assertSame('minecraft:iron_helmet', $helmet['id']);
        $this->assertSame('Crown', $helmet['name']);
        $this->assertTrue($helmet['custom_name']);
        $this->assertTrue($helmet['enchanted']);
        $this->assertSame([['id' => 'minecraft:unbreaking', 'level' => 2]], $helmet['enchantments']);
        $this->assertSame(['Royal'], $helmet['lore']);
        $this->assertSame(12, $helmet['damage']);
        $this->assertSame(165, $helmet['max_damage']);
        $this->assertTrue($helmet['unbreakable']);

        $shulker = $data['inventory']['hotbar'][0];
        $this->assertCount(27, $shulker['container']);
        $this->assertSame('minecraft:netherite_ingot', $shulker['container'][5]['id']);
        $this->assertSame(4, $shulker['container'][5]['count']);

        $potion = $data['inventory']['hotbar'][1];
        $this->assertSame('minecraft:swiftness', $potion['potion']);
        $this->assertSame([['id' => 'minecraft:regeneration', 'amplifier' => 0, 'duration' => 400]], $potion['potion_effects']);

        $bundle = $data['inventory']['hotbar'][2];
        $this->assertCount(1, $bundle['bundle']);
        $this->assertSame('minecraft:apple', $bundle['bundle'][0]['id']);

        $this->assertSame(16, $data['inventory']['offhand']['count']);
        $this->assertSame('the_nether', $data['dimension']);
        $this->assertNull($data['position']);
    }

    public function test_reads_statistics_and_advancements(): void
    {
        $this->assertSame(
            ['play_time' => 72000, 'deaths' => 5, 'mob_kills' => 1, 'player_kills' => 0, 'distance_walked' => 3800],
            PlayerData::statistics(['stats' => ['minecraft:custom' => ['minecraft:play_time' => 72000, 'minecraft:deaths' => 5, 'minecraft:mob_kills' => 1, 'minecraft:walk_one_cm' => 3000, 'minecraft:sprint_one_cm' => 800]]]),
        );

        $this->assertSame(2, PlayerData::completedAdvancements([
            'minecraft:story/root' => ['done' => true],
            'minecraft:story/mine_stone' => ['done' => true],
            'minecraft:story/smelt_iron' => ['done' => false],
            'minecraft:recipes/misc/torch' => ['done' => true],
            'DataVersion' => 4189,
        ]));
    }
}
