<?php

declare(strict_types=1);

namespace Minecraft\Support;

use InvalidArgumentException;

/**
 * Lossless slot-level item deletion and movement on a parsed player NBT compound.
 *
 * @phpstan-type SlotLocation array{section: string, slot: int|string, container_slot?: int|null, bundle_index?: int|null}
 */
final class PlayerInventory
{
    private const array ARMOR_PARTS = ['head', 'chest', 'legs', 'feet'];

    private const array LEGACY_ARMOR_SLOTS = ['head' => 103, 'chest' => 102, 'legs' => 101, 'feet' => 100];

    private const int LEGACY_OFFHAND_SLOT = -106;

    /** Minecraft 1.20.5 introduced item components. */
    private const int DATA_VERSION_COMPONENTS = 3837;

    /** Minecraft 1.21.5 moved armor and offhand out of Inventory into equipment. */
    private const int DATA_VERSION_EQUIPMENT = 4325;

    /** @param SlotLocation $target */
    public static function delete(NbtTag $root, array $target): bool
    {
        $target = self::normalizeLocation($target);

        if ($target['bundle_index'] !== null) {
            return self::deleteBundleItem($root, $target, $target['bundle_index']);
        }

        if ($target['container_slot'] !== null) {
            $parent = self::readTopSlot($root, $target['section'], $target['slot']);

            if ($parent === null || ! self::supportsContainer($parent)) {
                throw new InvalidArgumentException('That slot does not contain a shulker box.');
            }

            $existing = self::readContainerSlot($parent, $target['container_slot']);

            if ($existing === null) {
                return false;
            }

            self::writeContainerSlot($root, $parent, $target['container_slot'], null);

            return true;
        }

        $existing = self::readTopSlot($root, $target['section'], $target['slot']);

        if ($existing === null) {
            return false;
        }

        self::writeTopSlot($root, $target['section'], $target['slot'], null);

        return true;
    }

    /**
     * Moves or swaps items between two slot locations (inventory, armor, offhand, ender chest, or shulker box slots).
     *
     * @param  SlotLocation  $from
     * @param  SlotLocation  $to
     */
    public static function move(NbtTag $root, array $from, array $to): void
    {
        $from = self::normalizeLocation($from);
        $to = self::normalizeLocation($to);

        if ($from['bundle_index'] !== null || $to['bundle_index'] !== null) {
            throw new InvalidArgumentException('Moving items inside bundles is not supported.');
        }

        if (self::sameLocation($from, $to)) {
            return;
        }

        $sourceItem = self::readSlot($root, $from);

        if ($sourceItem === null) {
            throw new InvalidArgumentException('The source slot is empty.');
        }

        $targetItem = self::readSlot($root, $to);

        if ($to['container_slot'] !== null && self::isShulker($sourceItem)) {
            throw new InvalidArgumentException('Shulker boxes cannot be placed inside another shulker box.');
        }

        if ($from['container_slot'] !== null && $targetItem !== null && self::isShulker($targetItem)) {
            throw new InvalidArgumentException('Shulker boxes cannot be placed inside another shulker box.');
        }

        if (
            $to['container_slot'] !== null
            && $from['container_slot'] === null
            && $from['section'] === $to['section']
            && $from['slot'] === $to['slot']
        ) {
            throw new InvalidArgumentException('A shulker box cannot be moved into itself.');
        }

        if (
            $from['container_slot'] !== null
            && $to['container_slot'] === null
            && $from['section'] === $to['section']
            && $from['slot'] === $to['slot']
        ) {
            throw new InvalidArgumentException('Cannot swap a shulker box with an item inside itself.');
        }

        $sourceCopy = self::withoutSlot($sourceItem->copy());
        $targetCopy = $targetItem !== null ? self::withoutSlot($targetItem->copy()) : null;

        // Write container slots before or after top-level slots carefully so parent references stay valid.
        self::writeSlot($root, $to, $sourceCopy);
        self::writeSlot($root, $from, $targetCopy);
    }

    /**
     * @param  SlotLocation  $location
     * @return array{section: string, slot: int|string, container_slot: int|null, bundle_index: int|null}
     */
    private static function normalizeLocation(array $location): array
    {
        $section = (string) ($location['section'] ?? '');
        $slot = $location['slot'] ?? null;
        $containerSlot = isset($location['container_slot']) ? (int) $location['container_slot'] : null;
        $bundleIndex = isset($location['bundle_index']) ? (int) $location['bundle_index'] : null;

        if ($containerSlot !== null && $bundleIndex !== null) {
            throw new InvalidArgumentException('Cannot target both a container slot and a bundle index.');
        }

        if ($containerSlot !== null && ($containerSlot < 0 || $containerSlot > 26)) {
            throw new InvalidArgumentException('Container slot must be between 0 and 26.');
        }

        if ($bundleIndex !== null && $bundleIndex < 0) {
            throw new InvalidArgumentException('Bundle index must be non-negative.');
        }

        $normalizedSlot = match ($section) {
            'hotbar' => self::intSlot($slot, 0, 8, 'Hotbar'),
            'main', 'ender_chest' => self::intSlot($slot, 0, 26, ucfirst($section)),
            'offhand' => 0,
            'armor' => self::armorSlot($slot),
            default => throw new InvalidArgumentException("Unknown inventory section \"{$section}\"."),
        };

        return [
            'section' => $section,
            'slot' => $normalizedSlot,
            'container_slot' => $containerSlot,
            'bundle_index' => $bundleIndex,
        ];
    }

    private static function intSlot(mixed $slot, int $min, int $max, string $label): int
    {
        if (! is_int($slot) && ! (is_string($slot) && ctype_digit($slot))) {
            throw new InvalidArgumentException("{$label} slot must be an integer.");
        }

        $value = (int) $slot;

        if ($value < $min || $value > $max) {
            throw new InvalidArgumentException("{$label} slot must be between {$min} and {$max}.");
        }

        return $value;
    }

    private static function armorSlot(mixed $slot): string
    {
        if (! is_string($slot) || ! in_array($slot, self::ARMOR_PARTS, true)) {
            throw new InvalidArgumentException('Armor slot must be one of head, chest, legs or feet.');
        }

        return $slot;
    }

    /**
     * @param  array{section: string, slot: int|string, container_slot: int|null, bundle_index: int|null}  $a
     * @param  array{section: string, slot: int|string, container_slot: int|null, bundle_index: int|null}  $b
     */
    private static function sameLocation(array $a, array $b): bool
    {
        return $a['section'] === $b['section']
            && $a['slot'] === $b['slot']
            && $a['container_slot'] === $b['container_slot']
            && $a['bundle_index'] === $b['bundle_index'];
    }

    /** @param array{section: string, slot: int|string, container_slot: int|null, bundle_index: int|null} $location */
    private static function readSlot(NbtTag $root, array $location): ?NbtTag
    {
        $top = self::readTopSlot($root, $location['section'], $location['slot']);

        if ($location['container_slot'] === null) {
            return $top;
        }

        if ($top === null || ! self::supportsContainer($top)) {
            throw new InvalidArgumentException('That slot does not contain a shulker box.');
        }

        return self::readContainerSlot($top, $location['container_slot']);
    }

    /** @param array{section: string, slot: int|string, container_slot: int|null, bundle_index: int|null} $location */
    private static function writeSlot(NbtTag $root, array $location, ?NbtTag $item): void
    {
        if ($location['container_slot'] === null) {
            self::writeTopSlot($root, $location['section'], $location['slot'], $item);

            return;
        }

        $parent = self::readTopSlot($root, $location['section'], $location['slot']);

        if ($parent === null || ! self::supportsContainer($parent)) {
            throw new InvalidArgumentException('That slot does not contain a shulker box.');
        }

        self::writeContainerSlot($root, $parent, $location['container_slot'], $item);
    }

    private static function readTopSlot(NbtTag $root, string $section, int|string $slot): ?NbtTag
    {
        if ($section === 'armor' || $section === 'offhand') {
            $part = $section === 'offhand' ? 'offhand' : (string) $slot;
            $equipment = $root->get('equipment');

            if ($equipment !== null && $equipment->type === NbtTag::COMPOUND) {
                $equipped = $equipment->get($part);

                if ($equipped !== null && $equipped->type === NbtTag::COMPOUND) {
                    return $equipped;
                }
            }

            $legacySlot = $section === 'offhand' ? self::LEGACY_OFFHAND_SLOT : self::LEGACY_ARMOR_SLOTS[$part];

            return self::findInList($root->get('Inventory'), $legacySlot);
        }

        if ($section === 'ender_chest') {
            return self::findInList($root->get('EnderItems'), (int) $slot);
        }

        $nbtSlot = $section === 'hotbar' ? (int) $slot : (int) $slot + 9;

        return self::findInList($root->get('Inventory'), $nbtSlot);
    }

    private static function writeTopSlot(NbtTag $root, string $section, int|string $slot, ?NbtTag $item): void
    {
        if ($section === 'armor' || $section === 'offhand') {
            $part = $section === 'offhand' ? 'offhand' : (string) $slot;
            $legacySlot = $section === 'offhand' ? self::LEGACY_OFFHAND_SLOT : self::LEGACY_ARMOR_SLOTS[$part];

            if (self::usesEquipmentCompound($root)) {
                // Remove any legacy duplicate if one happened to exist.
                self::removeFromList($root->get('Inventory'), $legacySlot);

                $equipment = $root->get('equipment');

                if ($item === null) {
                    $equipment?->remove($part);

                    return;
                }

                if ($equipment === null || $equipment->type !== NbtTag::COMPOUND) {
                    $equipment = NbtTag::compound();
                    $root->set('equipment', $equipment);
                }

                $equipment->set($part, self::withoutSlot($item));

                return;
            }

            self::putInList($root, 'Inventory', $legacySlot, $item);

            return;
        }

        if ($section === 'ender_chest') {
            self::putInList($root, 'EnderItems', (int) $slot, $item);

            return;
        }

        $nbtSlot = $section === 'hotbar' ? (int) $slot : (int) $slot + 9;
        self::putInList($root, 'Inventory', $nbtSlot, $item);
    }

    private static function usesEquipmentCompound(NbtTag $root): bool
    {
        $equipment = $root->get('equipment');

        if ($equipment !== null && $equipment->type === NbtTag::COMPOUND) {
            return true;
        }

        $dataVersion = $root->get('DataVersion');

        return $dataVersion !== null && (int) $dataVersion->value >= self::DATA_VERSION_EQUIPMENT;
    }

    private static function usesModernComponents(NbtTag $root, NbtTag $item): bool
    {
        if ($item->has('components') || $item->has('count')) {
            return true;
        }

        if ($item->has('tag') || $item->has('Count')) {
            return false;
        }

        $dataVersion = $root->get('DataVersion');

        return $dataVersion !== null && (int) $dataVersion->value >= self::DATA_VERSION_COMPONENTS;
    }

    private static function readContainerSlot(NbtTag $parent, int $slot): ?NbtTag
    {
        $components = $parent->get('components');
        $modern = $components?->get('minecraft:container');

        if ($modern !== null && $modern->type === NbtTag::LIST && is_array($modern->value)) {
            foreach ($modern->value as $entry) {
                if (! $entry instanceof NbtTag || $entry->type !== NbtTag::COMPOUND) {
                    continue;
                }

                $entrySlot = $entry->get('slot');
                $entryItem = $entry->get('item');

                if ($entrySlot !== null && (int) $entrySlot->value === $slot && $entryItem !== null && $entryItem->type === NbtTag::COMPOUND) {
                    return $entryItem;
                }
            }
        }

        $legacy = $parent->get('tag')?->get('BlockEntityTag')?->get('Items');

        return self::findInList($legacy, $slot);
    }

    private static function writeContainerSlot(NbtTag $root, NbtTag $parent, int $slot, ?NbtTag $item): void
    {
        if (self::usesModernComponents($root, $parent)) {
            $components = $parent->get('components');
            $container = $components?->get('minecraft:container');

            if ($item === null) {
                if ($container !== null && $container->type === NbtTag::LIST && is_array($container->value)) {
                    $container->value = array_values(array_filter(
                        $container->value,
                        static fn (mixed $entry): bool => ! ($entry instanceof NbtTag && $entry->type === NbtTag::COMPOUND && (int) ($entry->get('slot')?->value ?? -1) === $slot),
                    ));
                }

                return;
            }

            if ($components === null || $components->type !== NbtTag::COMPOUND) {
                $components = NbtTag::compound();
                $parent->set('components', $components);
            }

            if ($container === null || $container->type !== NbtTag::LIST) {
                $container = NbtTag::list(NbtTag::COMPOUND);
                $components->set('minecraft:container', $container);
            } else {
                $container->listType = NbtTag::COMPOUND;
            }

            $entries = array_values(array_filter(
                is_array($container->value) ? $container->value : [],
                static fn (mixed $entry): bool => ! ($entry instanceof NbtTag && $entry->type === NbtTag::COMPOUND && (int) ($entry->get('slot')?->value ?? -1) === $slot),
            ));

            $entries[] = NbtTag::compound([
                'slot' => NbtTag::int($slot),
                'item' => self::withoutSlot($item),
            ]);

            $container->value = $entries;

            return;
        }

        $tag = $parent->get('tag');
        $blockEntity = $tag?->get('BlockEntityTag');

        if ($item === null) {
            self::removeFromList($blockEntity?->get('Items'), $slot);

            return;
        }

        if ($tag === null || $tag->type !== NbtTag::COMPOUND) {
            $tag = NbtTag::compound();
            $parent->set('tag', $tag);
        }

        if ($blockEntity === null || $blockEntity->type !== NbtTag::COMPOUND) {
            $blockEntity = NbtTag::compound(['id' => NbtTag::string('minecraft:shulker_box')]);
            $tag->set('BlockEntityTag', $blockEntity);
        }

        self::putInList($blockEntity, 'Items', $slot, $item);
    }

    /** @param array{section: string, slot: int|string, container_slot: int|null, bundle_index: int|null} $target */
    private static function deleteBundleItem(NbtTag $root, array $target, int $index): bool
    {
        $parent = self::readTopSlot($root, $target['section'], $target['slot']);

        if ($parent === null || ! self::supportsBundle($parent)) {
            throw new InvalidArgumentException('That slot does not contain a bundle.');
        }

        $modern = $parent->get('components')?->get('minecraft:bundle_contents');

        if ($modern !== null && $modern->type === NbtTag::LIST && is_array($modern->value)) {
            if (! array_key_exists($index, $modern->value)) {
                return false;
            }

            array_splice($modern->value, $index, 1);

            return true;
        }

        $legacy = $parent->get('tag')?->get('Items');

        if ($legacy !== null && $legacy->type === NbtTag::LIST && is_array($legacy->value)) {
            if (! array_key_exists($index, $legacy->value)) {
                return false;
            }

            array_splice($legacy->value, $index, 1);

            return true;
        }

        return false;
    }

    private static function findInList(?NbtTag $list, int $slot): ?NbtTag
    {
        if ($list === null || $list->type !== NbtTag::LIST || ! is_array($list->value)) {
            return null;
        }

        foreach ($list->value as $entry) {
            if (! $entry instanceof NbtTag || $entry->type !== NbtTag::COMPOUND) {
                continue;
            }

            $entrySlot = $entry->get('Slot');

            if ($entrySlot !== null && (int) $entrySlot->value === $slot) {
                return $entry;
            }
        }

        return null;
    }

    private static function removeFromList(?NbtTag $list, int $slot): void
    {
        if ($list === null || $list->type !== NbtTag::LIST || ! is_array($list->value)) {
            return;
        }

        $list->value = array_values(array_filter(
            $list->value,
            static fn (mixed $entry): bool => ! ($entry instanceof NbtTag && $entry->type === NbtTag::COMPOUND && (int) ($entry->get('Slot')?->value ?? -999) === $slot),
        ));
    }

    private static function putInList(NbtTag $owner, string $key, int $slot, ?NbtTag $item): void
    {
        $list = $owner->get($key);

        if ($item === null) {
            self::removeFromList($list, $slot);

            return;
        }

        if ($list === null || $list->type !== NbtTag::LIST) {
            $list = NbtTag::list(NbtTag::COMPOUND);
            $owner->set($key, $list);
        } else {
            $list->listType = NbtTag::COMPOUND;
        }

        self::removeFromList($list, $slot);
        $list->value[] = self::withSlot($item, $slot);
    }

    private static function withoutSlot(NbtTag $item): NbtTag
    {
        $copy = $item->copy();
        $copy->remove('Slot');

        return $copy;
    }

    private static function withSlot(NbtTag $item, int $slot): NbtTag
    {
        $copy = $item->copy();
        $copy->set('Slot', NbtTag::byte($slot));

        return $copy;
    }

    private static function itemId(NbtTag $item): string
    {
        $id = $item->get('id');

        return $id !== null && is_string($id->value) ? $id->value : '';
    }

    private static function isShulker(NbtTag $item): bool
    {
        return PlayerData::isShulkerBox(self::itemId($item));
    }

    private static function supportsContainer(NbtTag $item): bool
    {
        return self::isShulker($item)
            || $item->get('components')?->has('minecraft:container') === true
            || $item->get('tag')?->get('BlockEntityTag')?->has('Items') === true;
    }

    private static function supportsBundle(NbtTag $item): bool
    {
        return PlayerData::isBundle(self::itemId($item))
            || $item->get('components')?->has('minecraft:bundle_contents') === true;
    }
}
