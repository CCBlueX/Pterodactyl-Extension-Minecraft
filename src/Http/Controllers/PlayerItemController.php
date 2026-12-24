<?php

declare(strict_types=1);

namespace Minecraft\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Minecraft\Panel\Panel;
use Minecraft\Services\ServerFiles;
use Minecraft\Support\Nbt;
use Minecraft\Support\NbtTag;
use Minecraft\Support\PlayerData;
use Minecraft\Support\PlayerInventory;
use Minecraft\Support\Uuid;
use Pterodactyl\Models\Server;
use UnexpectedValueException;

final class PlayerItemController extends Controller
{
    private const int PLAYER_DATA_MAX_BYTES = 2 * 1024 * 1024;

    private const array SECTIONS = ['hotbar', 'main', 'armor', 'offhand', 'ender_chest'];

    public function __construct(
        private readonly Panel $panel,
        private readonly ServerFiles $files,
    ) {}

    public function move(Request $request, Server $server, string $uuid): JsonResponse
    {
        $this->authorize($request, $server, 'players-manage');
        abort_unless(Uuid::isValid($uuid), 404);

        $validated = $request->validate([
            ...self::locationRules('from'),
            ...self::locationRules('to'),
        ]);

        return $this->mutate($server, Uuid::normalize($uuid), static function (NbtTag $tag) use ($validated): string {
            PlayerInventory::move($tag, $validated['from'], $validated['to']);

            return 'Item moved.';
        });
    }

    public function delete(Request $request, Server $server, string $uuid): JsonResponse
    {
        $this->authorize($request, $server, 'players-manage');
        abort_unless(Uuid::isValid($uuid), 404);

        $validated = $request->validate(self::locationRules('target', allowBundle: true));

        return $this->mutate($server, Uuid::normalize($uuid), static function (NbtTag $tag) use ($validated): string {
            $deleted = PlayerInventory::delete($tag, $validated['target']);
            abort_unless($deleted, 422, 'That slot is already empty.');

            return 'Item deleted.';
        });
    }

    /** @return array<string, list<mixed>> */
    private static function locationRules(string $prefix, bool $allowBundle = false): array
    {
        $rules = [
            $prefix => ['required', 'array'],
            "{$prefix}.section" => ['required', 'string', Rule::in(self::SECTIONS)],
            "{$prefix}.slot" => ['required'],
            "{$prefix}.container_slot" => ['nullable', 'integer', 'min:0', 'max:26'],
        ];

        if ($allowBundle) {
            $rules["{$prefix}.bundle_index"] = ['nullable', 'integer', 'min:0', 'max:512'];
        }

        return $rules;
    }

    /** @param callable(NbtTag): string $edit */
    private function mutate(Server $server, string $uuid, callable $edit): JsonResponse
    {
        $directories = $this->files->playerDirectories($server, $this->files->level($this->files->properties($server)));
        $path = "{$directories['data']}/{$uuid}.dat";
        $raw = $this->panel->readDirect($server, $path, self::PLAYER_DATA_MAX_BYTES);

        abort_if($raw === null, 404, 'This player has no saved player data.');

        try {
            $parsed = Nbt::parse($raw);
            $message = $edit($parsed['tag']);
            $encoded = Nbt::encode($parsed['tag'], gzip: $parsed['gzip'], name: $parsed['name']);
        } catch (InvalidArgumentException|UnexpectedValueException $exception) {
            abort(422, $exception->getMessage());
        }

        $this->panel->write($server, $path, $encoded);

        return new JsonResponse([
            'message' => $message,
            'data' => PlayerData::fromNbt($parsed['tag']->toPlain()),
        ]);
    }
}
