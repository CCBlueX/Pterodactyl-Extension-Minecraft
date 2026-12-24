import { expect, test } from 'vitest';
import {
    containerItemCount,
    enchantmentLabel,
    formatTicks,
    isCurseEnchantment,
    potionEffectLabel,
    romanNumeral,
    slotLocationLabel,
} from './format';

test('formats roman numerals and enchantment labels', () => {
    expect(romanNumeral(1)).toBe('I');
    expect(romanNumeral(4)).toBe('IV');
    expect(romanNumeral(5)).toBe('V');
    expect(romanNumeral(10)).toBe('X');
    expect(romanNumeral(12)).toBe('12');

    expect(enchantmentLabel('minecraft:sharpness', 5)).toBe('Sharpness V');
    expect(enchantmentLabel('minecraft:mending', 1)).toBe('Mending');
    expect(enchantmentLabel('minecraft:vanishing_curse', 1)).toBe('Vanishing Curse');
    expect(isCurseEnchantment('minecraft:binding_curse')).toBe(true);
    expect(isCurseEnchantment('minecraft:unbreaking')).toBe(false);
});

test('formats potion durations and effects', () => {
    expect(formatTicks(600)).toBe('0:30');
    expect(formatTicks(3600)).toBe('3:00');
    expect(formatTicks(-1)).toBe('∞');

    expect(potionEffectLabel('minecraft:speed', 1, 600)).toBe('Speed II (0:30)');
    expect(potionEffectLabel('minecraft:regeneration', 0, 400)).toBe('Regeneration (0:20)');
});

test('counts container items and formats slot labels', () => {
    expect(
        containerItemCount({
            id: 'minecraft:shulker_box',
            count: 1,
            name: null,
            enchanted: false,
            damage: 0,
            container: [
                { id: 'minecraft:diamond', count: 64, name: null, enchanted: false, damage: 0 },
                null,
                { id: 'minecraft:emerald', count: 8, name: null, enchanted: false, damage: 0 },
            ],
        })
    ).toBe(2);

    expect(slotLocationLabel({ section: 'hotbar', slot: 0 })).toBe('Hotbar 1');
    expect(slotLocationLabel({ section: 'armor', slot: 'head' })).toBe('Helmet');
    expect(slotLocationLabel({ section: 'ender_chest', slot: 4, container_slot: 2 })).toBe('Ender Chest 5 · Slot 3');
});
