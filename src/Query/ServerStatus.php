<?php

declare(strict_types=1);

namespace Minecraft\Query;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettingsRegistry;
use Throwable;

/**
 * Live player count and names for a server, from the query protocol when enabled and the status ping otherwise.
 */
final readonly class ServerStatus
{
    private const int CACHE_SECONDS = 15;

    private const int HOST_CACHE_SECONDS = 600;

    public function __construct(private ExtensionSettingsRegistry $settings) {}

    /**
     * Ordered, deduplicated host candidates to ping.
     *
     * @return list<string>
     */
    public static function hostCandidates(string $override, ?string $ipAlias, ?string $ip, ?string $nodeFqdn): array
    {
        $override = mb_trim($override);

        if ($override !== '') {
            return [$override];
        }

        $candidates = [];
        $add = static function (?string $host) use (&$candidates): void {
            $host = mb_trim((string) $host);

            if ($host === '' || in_array($host, ['0.0.0.0', '::', '[::]'], true)) {
                return;
            }

            foreach ($candidates as $existing) {
                if (mb_strtolower($existing) === mb_strtolower($host)) {
                    return;
                }
            }

            $candidates[] = $host;
        };

        $primary = ($ipAlias !== null && mb_trim($ipAlias) !== '') ? $ipAlias : $ip;
        $add($primary);
        $add($nodeFqdn);
        $add($ip);

        return $candidates;
    }

    /**
     * @param  array<string, string>  $properties
     * @return array{online: bool, players: int, max: int, version: string|null, motd: string|null, names: list<array{name: string, uuid: string|null}>, source: string}
     */
    public function read(Server $server, array $properties = [], bool $fresh = false): array
    {
        if ($fresh) {
            $this->forget($server);
        }

        return Cache::remember(self::key($server), self::CACHE_SECONDS, fn (): array => $this->query($server, $properties));
    }

    public function forget(Server $server): void
    {
        Cache::forget(self::key($server));
    }

    private static function key(Server $server): string
    {
        return "ext:minecraft:status:{$server->uuid}";
    }

    private static function hostKey(Server $server): string
    {
        return "ext:minecraft:status_host:{$server->uuid}";
    }

    private static function plainText(mixed $component): ?string
    {
        if (is_string($component)) {
            return mb_trim((string) preg_replace('/§./u', '', $component));
        }

        if (! is_array($component)) {
            return null;
        }

        $text = (string) ($component['text'] ?? '');

        foreach ($component['extra'] ?? [] as $child) {
            $text .= self::plainText($child) ?? '';
        }

        return mb_trim((string) preg_replace('/§./u', '', $text));
    }

    /**
     * @param  array<string, string>  $properties
     * @return array{online: bool, players: int, max: int, version: string|null, motd: string|null, names: list<array{name: string, uuid: string|null}>, source: string}
     */
    private function query(Server $server, array $properties): array
    {
        $candidates = $this->hosts($server);
        $port = (int) $server->allocation->port;
        $result = ['online' => false, 'players' => 0, 'max' => 0, 'version' => null, 'motd' => null, 'names' => [], 'source' => 'none'];
        $matchedHost = null;
        $timeout = count($candidates) > 1 ? 2.0 : 3.0;

        foreach ($candidates as $host) {
            try {
                $status = ServerListPing::ping($host, $port, $timeout);
                $matchedHost = $host;
                $result = [
                    'online' => true,
                    'players' => (int) ($status['players']['online'] ?? 0),
                    'max' => (int) ($status['players']['max'] ?? 0),
                    'version' => isset($status['version']['name']) ? (string) $status['version']['name'] : null,
                    'motd' => self::plainText($status['description'] ?? null),
                    'names' => array_values(array_map(
                        static fn (array $player): array => ['name' => (string) ($player['name'] ?? ''), 'uuid' => isset($player['id']) ? (string) $player['id'] : null],
                        array_filter($status['players']['sample'] ?? [], static fn (mixed $player): bool => is_array($player) && isset($player['name']) && $player['name'] !== 'Anonymous Player'),
                    )),
                    'source' => 'ping',
                ];
                break;
            } catch (Throwable) {
            }
        }

        if ($matchedHost === null) {
            return $result;
        }

        if (count($candidates) > 1) {
            Cache::put(self::hostKey($server), $matchedHost, self::HOST_CACHE_SECONDS);
        }

        if (($properties['enable-query'] ?? 'false') !== 'true' || $result['players'] === 0) {
            return $result;
        }

        try {
            $query = GameSpyQuery::query($matchedHost, (int) ($properties['query.port'] ?? $port));
            $result['names'] = array_map(static fn (string $name): array => ['name' => $name, 'uuid' => null], $query['players']);
            $result['source'] = 'query';
        } catch (Throwable) {
        }

        return $result;
    }

    /** @return list<string> */
    private function hosts(Server $server): array
    {
        $allocation = $server->allocation;
        $candidates = self::hostCandidates(
            (string) ($this->settings->get('minecraft')?->get('query_host') ?? ''),
            $allocation->ip_alias,
            $allocation->ip,
            $server->node->fqdn,
        );

        if (count($candidates) <= 1) {
            return $candidates;
        }

        $remembered = Cache::get(self::hostKey($server));

        if (is_string($remembered) && in_array($remembered, $candidates, true)) {
            return [$remembered, ...array_values(array_filter($candidates, static fn (string $host): bool => $host !== $remembered))];
        }

        return $candidates;
    }
}
