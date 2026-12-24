<?php

declare(strict_types=1);

namespace Minecraft\Support;

/**
 * Merges, filters, searches and paginates the server's player lists.
 *
 * @phpstan-type PlayerEntry array{uuid: string|null, name: string, online: bool, operator: bool, op_level: int|null, whitelisted: bool, banned: bool, ban_reason: string|null, last_seen: string|null}
 */
final class PlayerDirectory
{
    private const int MAX_ONLINE_NAMES = 500;

    /**
     * @param  list<array<string, mixed>>  $usercache
     * @param  list<array<string, mixed>>  $ops
     * @param  list<array<string, mixed>>  $whitelist
     * @param  list<array<string, mixed>>  $bans
     * @param  list<string>  $savedUuids
     * @param  list<array{name: string, uuid: string|null}>  $online
     * @return list<PlayerEntry>
     */
    public static function build(array $usercache, array $ops, array $whitelist, array $bans, array $savedUuids, array $online): array
    {
        /** @var array<string, PlayerEntry> $players */
        $players = [];
        /** @var array<string, string> $byName */
        $byName = [];

        $touch = static function (?string $uuid, ?string $name) use (&$players, &$byName): ?string {
            if ($uuid !== null && Uuid::isValid($uuid)) {
                $uuid = Uuid::normalize($uuid);
            } elseif ($name !== null) {
                $lower = mb_strtolower($name);

                if (isset($byName[$lower])) {
                    return $byName[$lower];
                }

                $uuid = null;
            } else {
                return null;
            }

            $key = $uuid ?? 'name:'.mb_strtolower((string) $name);

            if (! isset($players[$key])) {
                $players[$key] = [
                    'uuid' => $uuid,
                    'name' => $name ?? (string) $uuid,
                    'online' => false,
                    'operator' => false,
                    'op_level' => null,
                    'whitelisted' => false,
                    'banned' => false,
                    'ban_reason' => null,
                    'last_seen' => null,
                ];

                if ($name !== null) {
                    $byName[mb_strtolower($name)] = $key;
                }
            } elseif ($name !== null && $players[$key]['name'] === $uuid) {
                $players[$key]['name'] = $name;
                $byName[mb_strtolower($name)] = $key;
            }

            return $key;
        };

        foreach ($usercache as $entry) {
            $key = $touch(self::string($entry, 'uuid'), self::string($entry, 'name'));

            if ($key !== null) {
                $players[$key]['last_seen'] = self::string($entry, 'expiresOn');
            }
        }

        foreach ($ops as $entry) {
            $key = $touch(self::string($entry, 'uuid'), self::string($entry, 'name'));

            if ($key !== null) {
                $players[$key]['operator'] = true;
                $players[$key]['op_level'] = isset($entry['level']) ? (int) $entry['level'] : null;
            }
        }

        foreach ($whitelist as $entry) {
            $key = $touch(self::string($entry, 'uuid'), self::string($entry, 'name'));

            if ($key !== null) {
                $players[$key]['whitelisted'] = true;
            }
        }

        foreach ($bans as $entry) {
            $key = $touch(self::string($entry, 'uuid'), self::string($entry, 'name'));

            if ($key !== null) {
                $players[$key]['banned'] = true;
                $players[$key]['ban_reason'] = self::string($entry, 'reason');
            }
        }

        foreach ($savedUuids as $uuid) {
            $touch($uuid, null);
        }

        foreach ($online as $entry) {
            $key = $touch($entry['uuid'], $entry['name']);

            if ($key !== null) {
                $players[$key]['online'] = true;
            }
        }

        $list = array_values($players);
        usort($list, static fn (array $a, array $b): int => [$b['online'], mb_strtolower($a['name'])] <=> [$a['online'], mb_strtolower($b['name'])]);

        return $list;
    }

    /**
     * Overlays live online players onto a pre-sorted offline roster in linear time.
     *
     * @param  list<PlayerEntry>  $roster
     * @param  list<array{name: string, uuid: string|null}>  $online
     * @return list<PlayerEntry>
     */
    public static function mergeOnline(array $roster, array $online): array
    {
        if ($online === []) {
            return $roster;
        }

        $byUuid = [];
        $byName = [];

        foreach ($roster as $index => $player) {
            if ($player['uuid'] !== null) {
                $byUuid[$player['uuid']] = $index;
            }

            $byName[mb_strtolower($player['name'])] = $index;
        }

        $onlineIndices = [];
        $extras = [];

        foreach ($online as $entry) {
            $rawName = mb_trim($entry['name']);
            $uuid = $entry['uuid'] !== null && Uuid::isValid($entry['uuid']) ? Uuid::normalize($entry['uuid']) : null;
            $matched = null;

            if ($uuid !== null && isset($byUuid[$uuid])) {
                $matched = $byUuid[$uuid];
            } elseif ($rawName !== '' && isset($byName[mb_strtolower($rawName)])) {
                $matched = $byName[mb_strtolower($rawName)];
            }

            if ($matched !== null) {
                $onlineIndices[$matched] = true;
                $roster[$matched]['online'] = true;

                if ($rawName !== '' && $roster[$matched]['name'] === $roster[$matched]['uuid']) {
                    $roster[$matched]['name'] = $rawName;
                }

                continue;
            }

            if ($uuid === null && $rawName === '') {
                continue;
            }

            $extraKey = $uuid ?? 'name:'.mb_strtolower($rawName);
            $extras[$extraKey] = [
                'uuid' => $uuid,
                'name' => $rawName !== '' ? $rawName : (string) $uuid,
                'online' => true,
                'operator' => false,
                'op_level' => null,
                'whitelisted' => false,
                'banned' => false,
                'ban_reason' => null,
                'last_seen' => null,
            ];
        }

        $onlineList = array_values($extras);
        $offlineList = [];

        foreach ($roster as $index => $player) {
            if (isset($onlineIndices[$index])) {
                $onlineList[] = $player;
            } else {
                $offlineList[] = $player;
            }
        }

        usort($onlineList, static fn (array $a, array $b): int => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));

        return [...$onlineList, ...$offlineList];
    }

    /**
     * Filters, searches and paginates a player list while computing full-roster filter counts.
     *
     * @param  list<PlayerEntry>  $players
     * @return array{
     *     players: list<PlayerEntry>,
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int,
     *     counts: array{total: int, online: int, ops: int, whitelisted: int, banned: int},
     *     online_players: list<string>,
     * }
     */
    public static function paginate(array $players, string $filter = 'all', string $search = '', int $page = 1, int $perPage = 50): array
    {
        $filter = match (mb_strtolower(mb_trim($filter))) {
            'online' => 'online',
            'ops', 'operators' => 'ops',
            'whitelisted', 'whitelist' => 'whitelisted',
            'banned' => 'banned',
            default => 'all',
        };

        $needle = mb_strtolower(mb_trim($search));
        $perPage = max(1, min(100, $perPage));

        $counts = ['total' => count($players), 'online' => 0, 'ops' => 0, 'whitelisted' => 0, 'banned' => 0];
        $onlinePlayers = [];
        $matched = [];

        foreach ($players as $player) {
            if ($player['online']) {
                $counts['online']++;

                if (count($onlinePlayers) < self::MAX_ONLINE_NAMES) {
                    $onlinePlayers[] = $player['name'];
                }
            }

            if ($player['operator']) {
                $counts['ops']++;
            }

            if ($player['whitelisted']) {
                $counts['whitelisted']++;
            }

            if ($player['banned']) {
                $counts['banned']++;
            }

            $matchesFilter = match ($filter) {
                'online' => $player['online'],
                'ops' => $player['operator'],
                'whitelisted' => $player['whitelisted'],
                'banned' => $player['banned'],
                default => true,
            };

            if (! $matchesFilter) {
                continue;
            }

            if (
                $needle !== ''
                && ! str_contains(mb_strtolower($player['name']), $needle)
                && ($player['uuid'] === null || ! str_contains($player['uuid'], $needle))
            ) {
                continue;
            }

            $matched[] = $player;
        }

        $total = count($matched);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));

        return [
            'players' => array_slice($matched, ($page - 1) * $perPage, $perPage),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'counts' => $counts,
            'online_players' => $onlinePlayers,
        ];
    }

    /** @param array<string, mixed> $entry */
    private static function string(array $entry, string $key): ?string
    {
        return isset($entry[$key]) && is_scalar($entry[$key]) && (string) $entry[$key] !== '' ? (string) $entry[$key] : null;
    }
}
