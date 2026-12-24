<?php

declare(strict_types=1);

namespace Minecraft\Support;

/**
 * Turns a player's .dat, stats and advancements files into the shape the Players screen renders.
 */
final class PlayerData
{
    private const array GAME_MODES = ['survival', 'creative', 'adventure', 'spectator'];

    private const array LEGACY_ARMOR_SLOTS = [103 => 'head', 102 => 'chest', 101 => 'legs', 100 => 'feet'];

    private const int MAX_ITEM_DEPTH = 4;

    private const array VANILLA_DURABILITY = [
        'wooden_sword' => 59, 'wooden_pickaxe' => 59, 'wooden_axe' => 59, 'wooden_shovel' => 59, 'wooden_hoe' => 59,
        'stone_sword' => 131, 'stone_pickaxe' => 131, 'stone_axe' => 131, 'stone_shovel' => 131, 'stone_hoe' => 131,
        'copper_sword' => 190, 'copper_pickaxe' => 190, 'copper_axe' => 190, 'copper_shovel' => 190, 'copper_hoe' => 190,
        'iron_sword' => 250, 'iron_pickaxe' => 250, 'iron_axe' => 250, 'iron_shovel' => 250, 'iron_hoe' => 250,
        'golden_sword' => 32, 'golden_pickaxe' => 32, 'golden_axe' => 32, 'golden_shovel' => 32, 'golden_hoe' => 32,
        'diamond_sword' => 1561, 'diamond_pickaxe' => 1561, 'diamond_axe' => 1561, 'diamond_shovel' => 1561, 'diamond_hoe' => 1561,
        'netherite_sword' => 2031, 'netherite_pickaxe' => 2031, 'netherite_axe' => 2031, 'netherite_shovel' => 2031, 'netherite_hoe' => 2031,
        'leather_helmet' => 55, 'leather_chestplate' => 80, 'leather_leggings' => 75, 'leather_boots' => 65,
        'copper_helmet' => 121, 'copper_chestplate' => 176, 'copper_leggings' => 165, 'copper_boots' => 143,
        'chainmail_helmet' => 165, 'chainmail_chestplate' => 240, 'chainmail_leggings' => 225, 'chainmail_boots' => 195,
        'iron_helmet' => 165, 'iron_chestplate' => 240, 'iron_leggings' => 225, 'iron_boots' => 195,
        'golden_helmet' => 77, 'golden_chestplate' => 112, 'golden_leggings' => 105, 'golden_boots' => 91,
        'diamond_helmet' => 363, 'diamond_chestplate' => 528, 'diamond_leggings' => 495, 'diamond_boots' => 429,
        'netherite_helmet' => 407, 'netherite_chestplate' => 592, 'netherite_leggings' => 555, 'netherite_boots' => 481,
        'turtle_helmet' => 275, 'wolf_armor' => 64,
        'bow' => 384, 'crossbow' => 465, 'trident' => 250, 'mace' => 500,
        'fishing_rod' => 64, 'flint_and_steel' => 64, 'shears' => 238, 'brush' => 64,
        'shield' => 336, 'elytra' => 432, 'carrot_on_a_stick' => 25, 'warped_fungus_on_a_stick' => 100,
    ];

    private const array LEGACY_EFFECT_IDS = [
        1 => 'minecraft:speed', 2 => 'minecraft:slowness', 3 => 'minecraft:haste', 4 => 'minecraft:mining_fatigue',
        5 => 'minecraft:strength', 6 => 'minecraft:instant_health', 7 => 'minecraft:instant_damage', 8 => 'minecraft:jump_boost',
        9 => 'minecraft:nausea', 10 => 'minecraft:regeneration', 11 => 'minecraft:resistance', 12 => 'minecraft:fire_resistance',
        13 => 'minecraft:water_breathing', 14 => 'minecraft:invisibility', 15 => 'minecraft:blindness', 16 => 'minecraft:night_vision',
        17 => 'minecraft:hunger', 18 => 'minecraft:weakness', 19 => 'minecraft:poison', 20 => 'minecraft:wither',
        21 => 'minecraft:health_boost', 22 => 'minecraft:absorption', 23 => 'minecraft:saturation', 24 => 'minecraft:glowing',
        25 => 'minecraft:levitation', 26 => 'minecraft:luck', 27 => 'minecraft:unluck', 28 => 'minecraft:slow_falling',
        29 => 'minecraft:conduit_power', 30 => 'minecraft:dolphins_grace', 31 => 'minecraft:bad_omen', 32 => 'minecraft:hero_of_the_village',
        33 => 'minecraft:darkness',
    ];

    public static function isShulkerBox(string $id): bool
    {
        $short = self::stripNamespace($id);

        return $short === 'shulker_box' || str_ends_with($short, '_shulker_box');
    }

    public static function isBundle(string $id): bool
    {
        $short = self::stripNamespace($id);

        return $short === 'bundle' || str_ends_with($short, '_bundle');
    }

    /**
     * @param  array<string, mixed>  $nbt
     * @return array<string, mixed>
     */
    public static function fromNbt(array $nbt): array
    {
        $inventory = ['armor' => ['head' => null, 'chest' => null, 'legs' => null, 'feet' => null], 'offhand' => null, 'main' => [], 'hotbar' => []];

        foreach (self::list($nbt['Inventory'] ?? []) as $item) {
            $slot = (int) ($item['Slot'] ?? -1);
            $normalized = self::item($item, 0);

            if ($slot >= 0 && $slot <= 8) {
                $inventory['hotbar'][$slot] = $normalized;
            } elseif ($slot >= 9 && $slot <= 35) {
                $inventory['main'][$slot - 9] = $normalized;
            } elseif (isset(self::LEGACY_ARMOR_SLOTS[$slot])) {
                $inventory['armor'][self::LEGACY_ARMOR_SLOTS[$slot]] = $normalized;
            } elseif ($slot === -106) {
                $inventory['offhand'] = $normalized;
            }
        }

        $equipment = is_array($nbt['equipment'] ?? null) ? $nbt['equipment'] : [];

        foreach (['head', 'chest', 'legs', 'feet'] as $part) {
            if (is_array($equipment[$part] ?? null)) {
                $inventory['armor'][$part] = self::item($equipment[$part], 0);
            }
        }

        if (is_array($equipment['offhand'] ?? null)) {
            $inventory['offhand'] = self::item($equipment['offhand'], 0);
        }

        $ender = [];

        foreach (self::list($nbt['EnderItems'] ?? []) as $item) {
            $slot = (int) ($item['Slot'] ?? -1);

            if ($slot >= 0 && $slot <= 26) {
                $ender[$slot] = self::item($item, 0);
            }
        }

        $position = is_array($nbt['Pos'] ?? null) ? array_values($nbt['Pos']) : [];

        return [
            'inventory' => [
                'armor' => $inventory['armor'],
                'offhand' => $inventory['offhand'],
                'main' => self::slots($inventory['main'], 27),
                'hotbar' => self::slots($inventory['hotbar'], 9),
            ],
            'ender_chest' => self::slots($ender, 27),
            'health' => round((float) ($nbt['Health'] ?? 0), 1),
            'food' => (int) ($nbt['foodLevel'] ?? 0),
            'xp_level' => (int) ($nbt['XpLevel'] ?? 0),
            'game_mode' => self::GAME_MODES[(int) ($nbt['playerGameType'] ?? 0)] ?? 'survival',
            'dimension' => self::dimension($nbt['Dimension'] ?? 'minecraft:overworld'),
            'position' => count($position) === 3 ? array_map(static fn (mixed $value): float => round((float) $value, 1), $position) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return array<string, int>
     */
    public static function statistics(array $stats): array
    {
        $custom = $stats['stats']['minecraft:custom'] ?? [];
        $value = static fn (string ...$keys): int => (int) array_sum(array_map(static fn (string $key): int => (int) ($custom['minecraft:'.$key] ?? 0), $keys));

        return [
            'play_time' => $value('play_time') ?: $value('play_one_minute'),
            'deaths' => $value('deaths'),
            'mob_kills' => $value('mob_kills'),
            'player_kills' => $value('player_kills'),
            'distance_walked' => $value('walk_one_cm', 'sprint_one_cm'),
        ];
    }

    /** @param array<string, mixed> $advancements */
    public static function completedAdvancements(array $advancements): int
    {
        $done = 0;

        foreach ($advancements as $key => $progress) {
            if (is_array($progress) && ($progress['done'] ?? false) === true && ! str_starts_with((string) $key, 'minecraft:recipes/')) {
                $done++;
            }
        }

        return $done;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private static function item(array $item, int $depth): array
    {
        $id = (string) ($item['id'] ?? 'minecraft:air');
        $components = is_array($item['components'] ?? null) ? $item['components'] : [];
        $tag = is_array($item['tag'] ?? null) ? $item['tag'] : [];
        $display = is_array($tag['display'] ?? null) ? $tag['display'] : [];

        $customName = self::textComponent($components['minecraft:custom_name'] ?? $display['Name'] ?? null);
        $itemName = $customName === null ? self::textComponent($components['minecraft:item_name'] ?? null) : null;
        $name = $customName ?? $itemName;

        $enchantments = self::enchantments(
            $components['minecraft:enchantments'] ?? null,
            $tag['Enchantments'] ?? $tag['ench'] ?? null,
        );
        $storedEnchantments = self::enchantments(
            $components['minecraft:stored_enchantments'] ?? null,
            $tag['StoredEnchantments'] ?? null,
        );

        $lore = self::lore($components['minecraft:lore'] ?? $display['Lore'] ?? null);
        $damage = (int) ($components['minecraft:damage'] ?? $tag['Damage'] ?? 0);
        $maxDamage = isset($components['minecraft:max_damage']) && is_numeric($components['minecraft:max_damage'])
            ? (int) $components['minecraft:max_damage']
            : (self::VANILLA_DURABILITY[self::stripNamespace($id)] ?? null);
        $unbreakable = array_key_exists('minecraft:unbreakable', $components) || ! empty($tag['Unbreakable']);

        [$potion, $potionEffects] = self::potion($components['minecraft:potion_contents'] ?? null, $tag);
        $dyedColor = self::dyedColor($components['minecraft:dyed_color'] ?? null, $display['color'] ?? null);
        $trim = self::trim($components['minecraft:trim'] ?? $tag['Trim'] ?? null);

        $container = $depth < self::MAX_ITEM_DEPTH ? self::container($id, $components, $tag, $depth) : null;
        $bundle = $depth < self::MAX_ITEM_DEPTH ? self::bundle($id, $components, $tag, $depth) : null;

        return [
            'id' => $id,
            'count' => (int) ($item['count'] ?? $item['Count'] ?? 1),
            'name' => $name,
            'custom_name' => $customName !== null,
            'enchanted' => $enchantments !== []
                || $storedEnchantments !== []
                || ! empty($components['minecraft:enchantment_glint_override']),
            'enchantments' => $enchantments,
            'stored_enchantments' => $storedEnchantments,
            'lore' => $lore,
            'damage' => $damage,
            'max_damage' => $maxDamage,
            'unbreakable' => $unbreakable,
            'potion' => $potion,
            'potion_effects' => $potionEffects,
            'dyed_color' => $dyedColor,
            'trim' => $trim,
            'container' => $container,
            'bundle' => $bundle,
        ];
    }

    /** @return list<array{id: string, level: int}> */
    private static function enchantments(mixed $modern, mixed $legacy): array
    {
        $result = [];

        if (is_array($modern)) {
            $levels = isset($modern['levels']) && is_array($modern['levels']) ? $modern['levels'] : $modern;

            foreach ($levels as $id => $level) {
                if (is_string($id) && is_int($level) && $id !== 'show_in_tooltip') {
                    $result[] = ['id' => $id, 'level' => $level];
                }
            }
        }

        if ($result === [] && is_array($legacy)) {
            foreach ($legacy as $entry) {
                if (! is_array($entry) || ! isset($entry['id']) || ! is_scalar($entry['id'])) {
                    continue;
                }

                $result[] = [
                    'id' => (string) $entry['id'],
                    'level' => (int) ($entry['lvl'] ?? $entry['level'] ?? 1),
                ];
            }
        }

        return $result;
    }

    /** @return list<string> */
    private static function lore(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $lines = [];

        foreach ($raw as $entry) {
            $lines[] = self::textComponent($entry, allowEmpty: true) ?? '';
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $tag
     * @return array{0: string|null, 1: list<array{id: string, amplifier: int, duration: int}>}
     */
    private static function potion(mixed $modern, array $tag): array
    {
        $potion = null;
        $rawEffects = [];

        if (is_string($modern) && $modern !== '') {
            $potion = $modern;
        } elseif (is_array($modern)) {
            if (isset($modern['potion']) && is_string($modern['potion']) && $modern['potion'] !== '') {
                $potion = $modern['potion'];
            }

            if (isset($modern['custom_effects']) && is_array($modern['custom_effects'])) {
                $rawEffects = $modern['custom_effects'];
            }
        }

        if ($potion === null && isset($tag['Potion']) && is_string($tag['Potion']) && $tag['Potion'] !== '') {
            $potion = $tag['Potion'];
        }

        if ($rawEffects === []) {
            $legacyEffects = $tag['custom_potion_effects'] ?? $tag['CustomPotionEffects'] ?? null;

            if (is_array($legacyEffects)) {
                $rawEffects = $legacyEffects;
            }
        }

        $effects = [];

        foreach ($rawEffects as $effect) {
            if (! is_array($effect)) {
                continue;
            }

            $id = null;

            if (isset($effect['id']) && is_string($effect['id']) && $effect['id'] !== '') {
                $id = $effect['id'];
            } elseif (isset($effect['Id']) && is_int($effect['Id'])) {
                $id = self::LEGACY_EFFECT_IDS[$effect['Id']] ?? "effect_{$effect['Id']}";
            }

            if ($id === null) {
                continue;
            }

            $effects[] = [
                'id' => $id,
                'amplifier' => (int) ($effect['amplifier'] ?? $effect['Amplifier'] ?? 0),
                'duration' => (int) ($effect['duration'] ?? $effect['Duration'] ?? 0),
            ];
        }

        return [$potion, $effects];
    }

    private static function dyedColor(mixed $modern, mixed $legacy): ?string
    {
        $rgb = null;

        if (is_int($modern)) {
            $rgb = $modern;
        } elseif (is_array($modern) && isset($modern['rgb']) && is_int($modern['rgb'])) {
            $rgb = $modern['rgb'];
        } elseif (is_int($legacy)) {
            $rgb = $legacy;
        }

        return $rgb === null ? null : sprintf('#%06x', $rgb & 0xFFFFFF);
    }

    /** @return array{pattern: string, material: string}|null */
    private static function trim(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $pattern = isset($raw['pattern']) && is_string($raw['pattern']) ? $raw['pattern'] : null;
        $material = isset($raw['material']) && is_string($raw['material']) ? $raw['material'] : null;

        return $pattern !== null && $material !== null ? ['pattern' => $pattern, 'material' => $material] : null;
    }

    /**
     * @param  array<string, mixed>  $components
     * @param  array<string, mixed>  $tag
     * @return list<array<string, mixed>|null>|null
     */
    private static function container(string $id, array $components, array $tag, int $depth): ?array
    {
        $modern = is_array($components['minecraft:container'] ?? null) ? $components['minecraft:container'] : null;
        $blockEntity = is_array($tag['BlockEntityTag'] ?? null) ? $tag['BlockEntityTag'] : [];
        $legacy = is_array($blockEntity['Items'] ?? null) ? $blockEntity['Items'] : null;

        if ($modern === null && $legacy === null && ! self::isShulkerBox($id)) {
            return null;
        }

        $items = [];

        if ($modern !== null) {
            foreach ($modern as $entry) {
                if (! is_array($entry) || ! is_array($entry['item'] ?? null)) {
                    continue;
                }

                $slot = (int) ($entry['slot'] ?? -1);

                if ($slot >= 0 && $slot <= 26) {
                    $items[$slot] = self::item($entry['item'], $depth + 1);
                }
            }
        } elseif ($legacy !== null) {
            foreach ($legacy as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $slot = (int) ($entry['Slot'] ?? -1);

                if ($slot >= 0 && $slot <= 26) {
                    $items[$slot] = self::item($entry, $depth + 1);
                }
            }
        }

        return self::slots($items, 27);
    }

    /**
     * @param  array<string, mixed>  $components
     * @param  array<string, mixed>  $tag
     * @return list<array<string, mixed>>|null
     */
    private static function bundle(string $id, array $components, array $tag, int $depth): ?array
    {
        $raw = is_array($components['minecraft:bundle_contents'] ?? null)
            ? $components['minecraft:bundle_contents']
            : (self::isBundle($id) && is_array($tag['Items'] ?? null) ? $tag['Items'] : null);

        if ($raw === null && ! self::isBundle($id)) {
            return null;
        }

        $items = [];

        foreach ($raw ?? [] as $entry) {
            if (is_array($entry) && isset($entry['id'])) {
                $items[] = self::item($entry, $depth + 1);
            }
        }

        return $items;
    }

    private static function textComponent(mixed $value, bool $allowEmpty = false): ?string
    {
        $text = self::extractText($value);

        if ($text === null) {
            return null;
        }

        $clean = (string) preg_replace('/§./u', '', $text);

        return ($allowEmpty || $clean !== '') ? $clean : null;
    }

    private static function extractText(mixed $value): ?string
    {
        if (is_string($value)) {
            $trimmed = mb_trim($value);

            if ($trimmed !== '' && ($trimmed[0] === '"' || $trimmed[0] === '{' || $trimmed[0] === '[')) {
                $decoded = json_decode($value, true);

                if (json_last_error() === JSON_ERROR_NONE) {
                    return self::extractText($decoded);
                }
            }

            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (! is_array($value)) {
            return null;
        }

        if (array_is_list($value)) {
            $parts = [];

            foreach ($value as $child) {
                $part = self::extractText($child);

                if ($part !== null) {
                    $parts[] = $part;
                }
            }

            return implode('', $parts);
        }

        $text = '';

        if (isset($value['text']) && is_scalar($value['text'])) {
            $text = (string) $value['text'];
        } elseif (isset($value['fallback']) && is_scalar($value['fallback'])) {
            $text = (string) $value['fallback'];
        } elseif (isset($value['translate']) && is_string($value['translate'])) {
            $text = self::humanizeTranslateKey($value['translate']);
        }

        if (isset($value['extra']) && is_array($value['extra'])) {
            foreach ($value['extra'] as $child) {
                $text .= self::extractText($child) ?? '';
            }
        }

        return $text;
    }

    private static function humanizeTranslateKey(string $key): string
    {
        $segments = explode('.', $key);
        $last = end($segments);

        return is_string($last) && $last !== '' ? ucwords(str_replace('_', ' ', $last)) : $key;
    }

    private static function stripNamespace(string $id): string
    {
        return str_starts_with($id, 'minecraft:') ? mb_substr($id, 10) : $id;
    }

    private static function dimension(mixed $dimension): string
    {
        $name = is_int($dimension) ? match ($dimension) {
            -1 => 'the_nether',
            1 => 'the_end',
            default => 'overworld',
        } : (string) $dimension;

        return str_replace('minecraft:', '', $name);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<mixed>
     */
    private static function slots(array $items, int $size): array
    {
        $slots = array_fill(0, $size, null);

        foreach ($items as $index => $item) {
            $slots[$index] = $item;
        }

        return $slots;
    }

    /** @return list<array<string, mixed>> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
