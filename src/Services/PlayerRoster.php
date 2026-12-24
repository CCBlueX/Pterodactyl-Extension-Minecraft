<?php

declare(strict_types=1);

namespace Minecraft\Services;

use Illuminate\Support\Facades\Cache;
use Minecraft\Panel\Panel;
use Minecraft\Support\PlayerDirectory;
use Minecraft\Support\Uuid;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * Loads and caches a server's offline player roster with graceful fallback for large playerdata directories.
 */
final readonly class PlayerRoster
{
    private const int CACHE_SECONDS = 60;

    private const int PLAYERDATA_BACKOFF_SECONDS = 300;

    private const int MAX_SAVED_UUIDS = 10_000;

    private const int MAX_MODIFIED_TRACKED = 2_000;

    private const int USERCACHE_MAX_BYTES = 8 * 1024 * 1024;

    public function __construct(private Panel $panel, private ServerFiles $files) {}

    /**
     * @param  array<string, string>  $properties
     * @return array{
     *     players: list<array{uuid: string|null, name: string, online: bool, operator: bool, op_level: int|null, whitelisted: bool, banned: bool, ban_reason: string|null, last_seen: string|null}>,
     *     banned_ips: list<array{ip: string, reason: string|null, created: string|null}>,
     *     saved_modified: array<string, string>,
     *     partial: bool,
     *     partial_reason: string|null,
     * }
     */
    public function load(Server $server, array $properties, bool $fresh = false): array
    {
        if ($fresh) {
            $this->forget($server);
            Cache::forget(self::backoffKey($server));
        } else {
            $cached = Cache::get(self::key($server));

            if (is_array($cached) && isset($cached['players'], $cached['banned_ips'])) {
                return $cached;
            }
        }

        $roster = $this->assemble($server, $properties);

        try {
            Cache::put(self::key($server), $roster, self::CACHE_SECONDS);
        } catch (Throwable $exception) {
            report($exception);
        }

        return $roster;
    }

    public function forget(Server $server): void
    {
        Cache::forget(self::key($server));
    }

    public function savedAt(Server $server, string $uuid): ?string
    {
        $cached = Cache::get(self::key($server));

        if (! is_array($cached) || ! is_array($cached['saved_modified'] ?? null)) {
            return null;
        }

        $modified = $cached['saved_modified'][$uuid] ?? null;

        return is_string($modified) && $modified !== '' ? $modified : null;
    }

    private static function key(Server $server): string
    {
        return "ext:minecraft:roster:{$server->uuid}";
    }

    private static function backoffKey(Server $server): string
    {
        return "ext:minecraft:roster:playerdata_backoff:{$server->uuid}";
    }

    /**
     * @param  array<string, string>  $properties
     * @return array{
     *     players: list<array{uuid: string|null, name: string, online: bool, operator: bool, op_level: int|null, whitelisted: bool, banned: bool, ban_reason: string|null, last_seen: string|null}>,
     *     banned_ips: list<array{ip: string, reason: string|null, created: string|null}>,
     *     saved_modified: array<string, string>,
     *     partial: bool,
     *     partial_reason: string|null,
     * }
     */
    private function assemble(Server $server, array $properties): array
    {
        $partial = false;
        $partialReason = null;

        try {
            $usercache = $this->listFile($server, 'usercache.json', self::USERCACHE_MAX_BYTES);
        } catch (Throwable $exception) {
            report($exception);
            $usercache = [];
            $partial = true;
            $partialReason = 'usercache.json was too large or could not be read. Showing online, operator, whitelist and banned players.';
        }

        $ops = $this->listFile($server, 'ops.json');
        $whitelist = $this->listFile($server, 'whitelist.json');
        $bans = $this->listFile($server, 'banned-players.json');
        $bannedIps = array_map(static fn (array $entry): array => [
            'ip' => (string) ($entry['ip'] ?? ''),
            'reason' => isset($entry['reason']) ? (string) $entry['reason'] : null,
            'created' => isset($entry['created']) ? (string) $entry['created'] : null,
        ], $this->listFile($server, 'banned-ips.json'));

        $savedUuids = [];
        $savedModified = [];

        if (Cache::get(self::backoffKey($server)) === true) {
            $partial = true;
            $partialReason ??= 'Offline player files were skipped because the playerdata directory is too large or timed out. Showing online, cached, operator, whitelist and banned players.';
        } else {
            $directories = $this->files->playerDirectories($server, $this->files->level($properties));

            try {
                $entries = $this->panel->listDirect($server, $directories['data']);
                $trackModified = count($entries) <= self::MAX_MODIFIED_TRACKED;

                foreach ($entries as $entry) {
                    if (preg_match('/^([0-9a-f-]{36})\.dat$/i', $entry['name'], $match) !== 1) {
                        continue;
                    }

                    if (count($savedUuids) >= self::MAX_SAVED_UUIDS) {
                        $partial = true;
                        $partialReason ??= sprintf(
                            'Showing the first %s saved player files alongside online, cached, operator, whitelist and banned players.',
                            number_format(self::MAX_SAVED_UUIDS),
                        );
                        break;
                    }

                    $uuid = Uuid::normalize($match[1]);
                    $savedUuids[] = $uuid;

                    if ($trackModified && $entry['modified'] !== null) {
                        $savedModified[$uuid] = $entry['modified'];
                    }
                }

                unset($entries);
            } catch (Throwable $exception) {
                report($exception);
                Cache::put(self::backoffKey($server), true, self::PLAYERDATA_BACKOFF_SECONDS);
                $partial = true;
                $partialReason ??= 'Offline player files could not be listed (directory too large or timed out). Showing online, cached, operator, whitelist and banned players.';
            }
        }

        return [
            'players' => PlayerDirectory::build($usercache, $ops, $whitelist, $bans, $savedUuids, []),
            'banned_ips' => $bannedIps,
            'saved_modified' => $savedModified,
            'partial' => $partial,
            'partial_reason' => $partialReason,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function listFile(Server $server, string $file, int $maxBytes = 4 * 1024 * 1024): array
    {
        $entries = $this->panel->readJson($server, $file, $maxBytes) ?? [];

        return array_values(array_filter($entries, is_array(...)));
    }
}
