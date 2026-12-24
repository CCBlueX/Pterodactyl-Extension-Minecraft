import { afterEach, expect, test } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import ItemTooltip from './ItemTooltip';

afterEach(cleanup);

test('renders rich item metadata including enchantments, lore, durability, trim and dye', () => {
    render(
        <ItemTooltip
            item={{
                id: 'minecraft:diamond_sword',
                count: 1,
                name: 'Excalibur',
                custom_name: true,
                enchanted: true,
                enchantments: [
                    { id: 'minecraft:sharpness', level: 5 },
                    { id: 'minecraft:mending', level: 1 },
                    { id: 'minecraft:vanishing_curse', level: 1 },
                ],
                lore: ['Forged in fire', 'Bound to the king'],
                damage: 100,
                max_damage: 1561,
                unbreakable: true,
                dyed_color: '#ff5500',
                trim: { pattern: 'minecraft:silence', material: 'minecraft:amethyst' },
            }}
        />
    );

    expect(screen.getByText('Excalibur')).toBeTruthy();
    expect(screen.getByText('Diamond Sword')).toBeTruthy();
    expect(screen.getByText('Sharpness V')).toBeTruthy();
    expect(screen.getByText('Mending')).toBeTruthy();
    expect(screen.getByText('Vanishing Curse')).toBeTruthy();
    expect(screen.getByText('Forged in fire')).toBeTruthy();
    expect(screen.getByText('Bound to the king')).toBeTruthy();
    expect(screen.getByText('Unbreakable')).toBeTruthy();
    expect(screen.getByText('Dyed #FF5500')).toBeTruthy();
    expect(screen.getByText('Silence Armor Trim')).toBeTruthy();
    expect(screen.getByText('Amethyst Material')).toBeTruthy();
    expect(screen.getByText('Durability: 1461 / 1561')).toBeTruthy();
    expect(screen.getByText('minecraft:diamond_sword')).toBeTruthy();
});

test('renders shulker box content preview with overflow count', () => {
    const items = Array.from({ length: 7 }, (_, i) => ({
        id: `minecraft:item_${i}`,
        count: i + 1,
        name: null,
        enchanted: false,
        damage: 0,
    }));

    render(
        <ItemTooltip
            item={{
                id: 'minecraft:purple_shulker_box',
                count: 1,
                name: 'Supplies',
                custom_name: true,
                enchanted: false,
                damage: 0,
                container: [...items, ...Array.from({ length: 20 }, () => null)],
            }}
        />
    );

    expect(screen.getByText('Supplies')).toBeTruthy();
    expect(screen.getByText('Item 0')).toBeTruthy();
    expect(screen.getByText('and 2 more...')).toBeTruthy();
    expect(screen.getByText('Click to inspect')).toBeTruthy();
});
