<?php

declare(strict_types=1);

namespace Minecraft\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Minecraft\Panel\Panel;
use Minecraft\Query\ServerStatus;
use Minecraft\Services\PlayerRoster;
use Minecraft\Services\ServerFiles;
use Minecraft\Support\Nbt;
use Minecraft\Support\PlayerData;
use Minecraft\Support\PlayerDirectory;
use Minecraft\Support\Uuid;
use Pterodactyl\Models\Server;
use Throwable;

final class PlayerController extends Controller
{
    private const int PLAYER_DATA_MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private readonly Panel $panel,
        private readonly ServerFiles $files,
        private readonly ServerStatus $status,
        private readonly PlayerRoster $roster,
    ) {}

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->authorize($request, $server, 'players-read');

        $fresh = $request->boolean('fresh');
        $properties = $this->files->properties($server);
        $status = $this->status->read($server, $properties, $fresh);
        $roster = $this->roster->load($server, $properties, $fresh);

        $merged = PlayerDirectory::mergeOnline($roster['players'], $status['names']);
        $page = PlayerDirectory::paginate(
            $merged,
            filter: (string) $request->query('filter', 'all'),
            search: mb_substr((string) $request->query('q', ''), 0, 128),
            page: max(1, $request->integer('page', 1)),
            perPage: max(1, min(100, $request->integer('per_page', 50))),
        );

        return new JsonResponse([
            'status' => $status,
            'whitelist_enabled' => ($properties['white-list'] ?? 'false') === 'true',
            'online_mode' => ($properties['online-mode'] ?? 'true') === 'true',
            'players' => $page['players'],
            'total' => $page['total'],
            'page' => $page['page'],
            'per_page' => $page['per_page'],
            'total_pages' => $page['total_pages'],
            'counts' => $page['counts'] + ['banned_ips' => count($roster['banned_ips'])],
            'online_players' => $page['online_players'],
            'partial' => $roster['partial'],
            'partial_reason' => $roster['partial_reason'],
            'banned_ips' => $roster['banned_ips'],
        ]);
    }

    public function show(Request $request, Server $server, string $uuid): JsonResponse
    {
        $this->authorize($request, $server, 'players-read');
        abort_unless(Uuid::isValid($uuid), 404);

        $uuid = Uuid::normalize($uuid);
        $directories = $this->files->playerDirectories($server, $this->files->level($this->files->properties($server)));
        $data = null;

        try {
            $raw = $this->panel->readDirect($server, "{$directories['data']}/{$uuid}.dat", self::PLAYER_DATA_MAX_BYTES);
            $data = $raw === null ? null : PlayerData::fromNbt(Nbt::decode($raw));
        } catch (Throwable $exception) {
            report($exception);
        }

        $stats = $this->panel->readJsonDirect($server, "{$directories['stats']}/{$uuid}.json") ?? [];
        $advancements = $this->panel->readJsonDirect($server, "{$directories['advancements']}/{$uuid}.json") ?? [];

        return new JsonResponse([
            'uuid' => $uuid,
            'data' => $data,
            'statistics' => PlayerData::statistics($stats) + ['advancements' => PlayerData::completedAdvancements($advancements)],
            'saved_at' => $this->roster->savedAt($server, $uuid),
        ]);
    }
}
