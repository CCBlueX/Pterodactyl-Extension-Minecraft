import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { serverResourcesQueryOptions } from '@pterodactyl/sdk';
import { createExtensionTestHost, createTestServer } from '@pterodactyl/sdk/testing';
import type { Player, PlayerInventoryData, PlayersQuery, PlayersResponse } from '../api';
import PlayersScreen from './PlayersScreen';

const ALL_PLAYERS: Player[] = [
    {
        uuid: '069a79f4-44e9-4726-a5be-fca90e38aaf5',
        name: 'Notch',
        online: true,
        operator: true,
        op_level: 4,
        whitelisted: true,
        banned: false,
        ban_reason: null,
        last_seen: null,
    },
    {
        uuid: '853c80ef-3c37-49fd-aa49-938b674adae6',
        name: 'jeb_',
        online: false,
        operator: false,
        op_level: null,
        whitelisted: false,
        banned: true,
        ban_reason: 'Testing',
        last_seen: null,
    },
];

function buildPlayersResponse(query: PlayersQuery = {}, overrides: Partial<PlayersResponse> = {}): PlayersResponse {
    const filter = query.filter ?? 'all';
    const needle = (query.q ?? '').trim().toLowerCase();
    const filtered = ALL_PLAYERS.filter((player) => {
        if (filter === 'online' && !player.online) return false;
        if (filter === 'banned' && !player.banned) return false;
        if (filter === 'whitelisted' && !player.whitelisted) return false;
        if (filter === 'ops' && !player.operator) return false;
        if (needle !== '' && !player.name.toLowerCase().includes(needle)) return false;

        return true;
    });

    return {
        status: { online: true, players: 1, max: 20, version: '1.21.11', motd: 'Hi', source: 'ping' },
        whitelist_enabled: true,
        online_mode: true,
        players: filtered,
        total: filtered.length,
        page: query.page ?? 1,
        per_page: query.per_page ?? 50,
        total_pages: 1,
        counts: { total: 2, online: 1, ops: 1, whitelisted: 1, banned: 1, banned_ips: 1 },
        online_players: ['Notch'],
        partial: false,
        partial_reason: null,
        banned_ips: [{ ip: '203.0.113.7', reason: 'Spam', created: null }],
        ...overrides,
    };
}

function makeInventory(): PlayerInventoryData {
    const shulkerSlots = Array.from({ length: 27 }, () => null) as (PlayerInventoryData['ender_chest'][number])[];
    shulkerSlots[0] = {
        id: 'minecraft:diamond',
        count: 64,
        name: null,
        enchanted: false,
        damage: 0,
    };

    const hotbar = Array.from({ length: 9 }, () => null) as PlayerInventoryData['inventory']['hotbar'];
    hotbar[0] = {
        id: 'minecraft:diamond_sword',
        count: 1,
        name: 'Excalibur',
        custom_name: true,
        enchanted: true,
        enchantments: [{ id: 'minecraft:sharpness', level: 5 }],
        lore: ['Legendary blade'],
        damage: 10,
        max_damage: 1561,
        unbreakable: true,
    };
    hotbar[1] = {
        id: 'minecraft:purple_shulker_box',
        count: 1,
        name: 'Vault Box',
        custom_name: true,
        enchanted: false,
        damage: 0,
        container: shulkerSlots,
    };

    return {
        inventory: {
            armor: { head: null, chest: null, legs: null, feet: null },
            offhand: null,
            main: Array.from({ length: 27 }, () => null),
            hotbar,
        },
        ender_chest: Array.from({ length: 27 }, () => null),
        health: 20,
        food: 20,
        xp_level: 10,
        game_mode: 'survival',
        dimension: 'overworld',
        position: [0, 64, 0],
    };
}

const apiMocks = vi.hoisted(() => ({
    getPlayers: vi.fn(),
    getPlayer: vi.fn(),
    movePlayerItem: vi.fn(),
    deletePlayerItem: vi.fn(),
    getHistory: vi.fn(),
}));

vi.mock('../api', async (importOriginal) => ({
    ...(await importOriginal<typeof import('../api')>()),
    getPlayers: apiMocks.getPlayers,
    getPlayer: apiMocks.getPlayer,
    movePlayerItem: apiMocks.movePlayerItem,
    deletePlayerItem: apiMocks.deletePlayerItem,
    getHistory: apiMocks.getHistory,
}));

let host: ReturnType<typeof createExtensionTestHost> | undefined;

beforeEach(() => {
    apiMocks.getPlayers.mockImplementation((_server: string, query?: PlayersQuery) => Promise.resolve(buildPlayersResponse(query)));
    apiMocks.getPlayer.mockResolvedValue({
        uuid: '069a79f4-44e9-4726-a5be-fca90e38aaf5',
        data: makeInventory(),
        statistics: { play_time: 72000, deaths: 2, mob_kills: 0, player_kills: 0, distance_walked: 0, advancements: 3 },
        saved_at: null,
    });
    apiMocks.movePlayerItem.mockImplementation(() => Promise.resolve({ message: 'Item moved.', data: makeInventory() }));
    apiMocks.deletePlayerItem.mockImplementation(() => Promise.resolve({ message: 'Item deleted.', data: makeInventory() }));
    apiMocks.getHistory.mockResolvedValue({ enabled: false, days: 28, hours: [] });
});

afterEach(() => {
    cleanup();
    host?.dispose();
    host = undefined;
    vi.clearAllMocks();
    Reflect.deleteProperty(window, 'matchMedia');
    Reflect.deleteProperty(Element.prototype, 'scrollIntoView');
});

function renderScreen(permissions: string[]) {
    const server = createTestServer({ uuid: 'f6b9e3a2-0000-4000-8000-000000000001', owner: false, permissions, eggFeatures: ['eula'] });
    host = createExtensionTestHost({ extensionId: 'minecraft', prefix: 'mc', server });
    host.queryClient.setQueryData(serverResourcesQueryOptions(server.attributes.uuid).queryKey, {
        object: 'stats',
        attributes: { current_state: 'running', is_suspended: false, resources: { memory_bytes: 0, cpu_absolute: 0, disk_bytes: 0, network_rx_bytes: 0, network_tx_bytes: 0, uptime: 0 } },
    });
    render(<PlayersScreen />, { wrapper: host.Wrapper });
}

test('lists players with server filter counts, pagination and partial notice', async () => {
    apiMocks.getPlayers.mockImplementation((_server: string, query?: PlayersQuery) =>
        Promise.resolve(
            buildPlayersResponse(query, {
                total: 120,
                total_pages: 3,
                page: query?.page ?? 1,
                per_page: 50,
                partial: true,
                partial_reason: 'Offline player files were skipped because the directory is too large.',
            })
        )
    );

    renderScreen(['ext.minecraft.players-read']);

    expect(await screen.findByText('Notch')).toBeTruthy();
    expect(screen.getByText('1 / 20')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Banned (1)' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Banned IPs (1)' })).toBeTruthy();
    expect(screen.getByText(/Offline player files were skipped/)).toBeTruthy();
    expect(screen.getByText('1 / 3')).toBeTruthy();

    fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await vi.waitFor(() => expect(apiMocks.getPlayers).toHaveBeenCalledWith(expect.any(String), expect.objectContaining({ page: 2 })));

    fireEvent.click(screen.getByRole('button', { name: 'Banned (1)' }));
    await vi.waitFor(() => {
        expect(screen.queryByText('Notch')).toBeNull();
        expect(screen.getByText('jeb_')).toBeTruthy();
    });

    fireEvent.change(screen.getByPlaceholderText('Search players...'), { target: { value: 'jeb' } });
    await vi.waitFor(() =>
        expect(apiMocks.getPlayers).toHaveBeenCalledWith(expect.any(String), expect.objectContaining({ filter: 'banned', q: 'jeb', page: 1 }))
    );
});

test('shows moderation actions only with the permission', async () => {
    renderScreen(['ext.minecraft.players-read', 'ext.minecraft.players-moderate']);

    fireEvent.click(await screen.findByText('Notch'));

    expect(await screen.findByText('Moderation')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'De-op' })).toBeTruthy();
    expect(screen.queryByText('Inventory & Effects')).toBeNull();
});

test('opens shulker box dialog and lets managers move and delete items', async () => {
    renderScreen(['ext.minecraft.players-read', 'ext.minecraft.players-manage']);

    fireEvent.click(await screen.findByText('Notch'));

    // Online warning is shown when managing an online player's inventory
    expect(await screen.findByText(/currently online/i)).toBeTruthy();

    // Clicking the shulker box opens the container dialog showing its contents
    fireEvent.click(await screen.findByRole('button', { name: /Hotbar 2: Vault Box/i }));
    expect(await screen.findByRole('heading', { name: 'Vault Box' })).toBeTruthy();

    // Select Diamond in shulker Slot 1 and move it to Slot 2 inside the shulker box
    fireEvent.click(await screen.findByRole('button', { name: /Slot 1: Diamond/i }));
    fireEvent.click(screen.getByRole('button', { name: 'Empty Slot 2 slot' }));
    await vi.waitFor(() =>
        expect(apiMocks.movePlayerItem).toHaveBeenCalledWith(
            expect.any(String),
            '069a79f4-44e9-4726-a5be-fca90e38aaf5',
            { section: 'hotbar', slot: 1, container_slot: 0 },
            { section: 'hotbar', slot: 1, container_slot: 1 }
        )
    );

    // Close shulker dialog
    fireEvent.click(screen.getByRole('button', { name: 'Close' }));

    // Select sword in Hotbar 1 and click empty Hotbar 3 slot to move
    fireEvent.click(await screen.findByRole('button', { name: /Hotbar 1: Excalibur/i }));
    expect(await screen.findByText(/Click any slot in the inventory or ender chest/i)).toBeTruthy();

    fireEvent.click(screen.getByRole('button', { name: 'Empty Hotbar 3 slot' }));
    await vi.waitFor(() =>
        expect(apiMocks.movePlayerItem).toHaveBeenCalledWith(
            expect.any(String),
            '069a79f4-44e9-4726-a5be-fca90e38aaf5',
            { section: 'hotbar', slot: 0 },
            { section: 'hotbar', slot: 2 }
        )
    );

    // Select sword again and delete via Dialog.Confirm
    fireEvent.click(screen.getByRole('button', { name: /Hotbar 1: Excalibur/i }));
    fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
    expect(await screen.findByText('Delete Excalibur?')).toBeTruthy();

    fireEvent.click(screen.getByRole('button', { name: 'Delete item' }));
    await vi.waitFor(() =>
        expect(apiMocks.deletePlayerItem).toHaveBeenCalledWith(
            expect.any(String),
            '069a79f4-44e9-4726-a5be-fca90e38aaf5',
            { section: 'hotbar', slot: 0 }
        )
    );
});

test('brings the details into view after picking a player on phones', async () => {
    const scrollIntoView = vi.fn();
    Object.defineProperty(Element.prototype, 'scrollIntoView', { configurable: true, value: scrollIntoView });
    Object.defineProperty(window, 'matchMedia', {
        configurable: true,
        value: (query: string) => ({ matches: false, media: query, addEventListener: () => undefined, removeEventListener: () => undefined }),
    });
    renderScreen(['ext.minecraft.players-read']);

    expect(await screen.findByText('Pick a player from the list to see their inventory, statistics and actions.')).toBeTruthy();
    fireEvent.click(screen.getByText('Notch'));

    await vi.waitFor(() => expect(scrollIntoView).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' }));
});
