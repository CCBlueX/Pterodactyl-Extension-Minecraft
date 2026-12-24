import type { ArmorPart, Item, PlayerInventoryData, Slot, SlotLocation } from '../api';

const ROMAN = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'];

const SINGLE_LEVEL_ENCHANTMENTS = new Set([
    'aqua_affinity',
    'binding_curse',
    'channeling',
    'flame',
    'infinity',
    'mending',
    'multishot',
    'silk_touch',
    'vanishing_curse',
]);

const CURSE_ENCHANTMENTS = new Set(['binding_curse', 'vanishing_curse']);

const ARMOR_LABELS: Record<ArmorPart, string> = {
    head: 'Helmet',
    chest: 'Chestplate',
    legs: 'Leggings',
    feet: 'Boots',
};

export function formatBytes(bytes: number): string {
    const units = ['B', 'KiB', 'MiB', 'GiB'];
    let value = bytes;
    let unit = 0;

    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${unit === 0 ? value : value.toFixed(1)} ${units[unit]}`;
}

export function formatPlayTime(ticks: number): string {
    const hours = ticks / 20 / 3600;

    return hours >= 1 ? `${hours.toFixed(1)} h` : `${Math.round(hours * 60)} min`;
}

export function formatDistance(centimeters: number): string {
    const meters = centimeters / 100;

    return meters >= 1000 ? `${(meters / 1000).toFixed(1)} km` : `${Math.round(meters)} m`;
}

export function formatDate(value: string | null): string {
    if (!value) {
        return 'Unknown';
    }

    const date = new Date(value.replace(/ ([+-]\d{4})$/, '$1').replace(' ', 'T'));

    return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}

export function itemName(id: string): string {
    return id
        .replace(/^minecraft:/, '')
        .replace(/^[a-z0-9_.-]+:/, '')
        .split('_')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

export function romanNumeral(value: number): string {
    if (value >= 1 && value < ROMAN.length) {
        return ROMAN[value];
    }

    return String(value);
}

export function isCurseEnchantment(id: string): boolean {
    return CURSE_ENCHANTMENTS.has(id.replace(/^minecraft:/, ''));
}

export function enchantmentLabel(id: string, level: number): string {
    const short = id.replace(/^minecraft:/, '');
    const label = itemName(id);

    if (level === 1 && SINGLE_LEVEL_ENCHANTMENTS.has(short)) {
        return label;
    }

    return `${label} ${romanNumeral(level)}`;
}

export function formatTicks(ticks: number): string {
    if (ticks < 0) {
        return '∞';
    }

    const totalSeconds = Math.floor(ticks / 20);
    const minutes = Math.floor(totalSeconds / 60);
    const seconds = totalSeconds % 60;

    return `${minutes}:${String(seconds).padStart(2, '0')}`;
}

export function potionEffectLabel(id: string, amplifier: number, duration: number): string {
    const level = amplifier > 0 ? ` ${romanNumeral(amplifier + 1)}` : '';
    const time = duration !== 0 ? ` (${formatTicks(duration)})` : '';

    return `${itemName(id)}${level}${time}`;
}

export function isContainerItem(item: Item): boolean {
    return Array.isArray(item.container);
}

export function isBundleItem(item: Item): boolean {
    return Array.isArray(item.bundle);
}

export function containerItemCount(item: Item): number {
    if (Array.isArray(item.container)) {
        return item.container.filter((slot) => slot !== null).length;
    }

    if (Array.isArray(item.bundle)) {
        return item.bundle.length;
    }

    return 0;
}

export function sameSlotLocation(a: SlotLocation | null, b: SlotLocation | null): boolean {
    if (!a || !b) {
        return false;
    }

    return (
        a.section === b.section &&
        a.slot === b.slot &&
        (a.container_slot ?? null) === (b.container_slot ?? null) &&
        (a.bundle_index ?? null) === (b.bundle_index ?? null)
    );
}

export function slotLocationLabel(location: SlotLocation): string {
    const base = (() => {
        switch (location.section) {
            case 'hotbar':
                return `Hotbar ${Number(location.slot) + 1}`;
            case 'main':
                return `Inventory ${Number(location.slot) + 1}`;
            case 'ender_chest':
                return `Ender Chest ${Number(location.slot) + 1}`;
            case 'offhand':
                return 'Off-hand';
            case 'armor':
                return ARMOR_LABELS[location.slot as ArmorPart] ?? String(location.slot);
        }
    })();

    if (location.container_slot !== undefined) {
        return `${base} · Slot ${location.container_slot + 1}`;
    }

    if (location.bundle_index !== undefined) {
        return `${base} · Item ${location.bundle_index + 1}`;
    }

    return base;
}

export function readSlotItem(data: PlayerInventoryData, location: SlotLocation): Slot {
    let top: Slot = null;

    switch (location.section) {
        case 'hotbar':
            top = data.inventory.hotbar[Number(location.slot)] ?? null;
            break;
        case 'main':
            top = data.inventory.main[Number(location.slot)] ?? null;
            break;
        case 'ender_chest':
            top = data.ender_chest[Number(location.slot)] ?? null;
            break;
        case 'offhand':
            top = data.inventory.offhand;
            break;
        case 'armor':
            top = data.inventory.armor[location.slot as ArmorPart] ?? null;
            break;
    }

    if (!top) {
        return null;
    }

    if (location.container_slot !== undefined) {
        return top.container?.[location.container_slot] ?? null;
    }

    if (location.bundle_index !== undefined) {
        return top.bundle?.[location.bundle_index] ?? null;
    }

    return top;
}
