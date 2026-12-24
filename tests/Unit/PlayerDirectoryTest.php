<?php

declare(strict_types=1);

namespace Minecraft\Tests\Unit;

use Minecraft\Support\PlayerDirectory;
use PHPUnit\Framework\TestCase;

final class PlayerDirectoryTest extends TestCase
{
    public function test_merges_all_lists_into_one_entry_per_player(): void
    {
        $players = PlayerDirectory::build(
            usercache: [['name' => 'Alex', 'uuid' => 'ec561538-f3fd-461d-aff5-086b22154bce', 'expiresOn' => '2026-11-01 10:00:00 +0000']],
            ops: [['name' => 'alex', 'uuid' => 'EC561538F3FD461DAFF5086B22154BCE', 'level' => 4]],
            whitelist: [['name' => 'Steve', 'uuid' => '8667ba71-b85a-4004-af54-457a9734eed7']],
            bans: [['name' => 'Griefer', 'uuid' => '00000000-0000-0000-0000-000000000001', 'reason' => 'Griefing']],
            savedUuids: ['11111111-1111-1111-1111-111111111111'],
            online: [['name' => 'Steve', 'uuid' => null], ['name' => 'Newbie', 'uuid' => null]],
        );

        $byName = array_column($players, null, 'name');

        $this->assertCount(5, $players);
        $this->assertTrue($byName['Alex']['operator']);
        $this->assertSame(4, $byName['Alex']['op_level']);
        $this->assertTrue($byName['Steve']['online'] && $byName['Steve']['whitelisted']);
        $this->assertSame('Griefing', $byName['Griefer']['ban_reason']);
        $this->assertNull($byName['Newbie']['uuid']);
        $this->assertSame('11111111-1111-1111-1111-111111111111', $byName['11111111-1111-1111-1111-111111111111']['uuid']);
        $this->assertSame(['Newbie', 'Steve'], [$players[0]['name'], $players[1]['name']]);
    }

    public function test_merges_live_online_players_onto_cached_roster(): void
    {
        $roster = PlayerDirectory::build(
            usercache: [
                ['name' => 'Alex', 'uuid' => 'ec561538-f3fd-461d-aff5-086b22154bce'],
                ['name' => 'Steve', 'uuid' => '8667ba71-b85a-4004-af54-457a9734eed7'],
            ],
            ops: [['name' => 'Alex', 'uuid' => 'ec561538-f3fd-461d-aff5-086b22154bce', 'level' => 4]],
            whitelist: [],
            bans: [],
            savedUuids: ['11111111-1111-1111-1111-111111111111'],
            online: [],
        );

        $merged = PlayerDirectory::mergeOnline($roster, [
            ['name' => 'Steve', 'uuid' => null],
            ['name' => 'SavedPlayer', 'uuid' => '11111111-1111-1111-1111-111111111111'],
            ['name' => 'BrandNew', 'uuid' => null],
        ]);

        $this->assertSame(['BrandNew', 'SavedPlayer', 'Steve', 'Alex'], array_column($merged, 'name'));
        $this->assertTrue($merged[0]['online']);
        $this->assertTrue($merged[1]['online']);
        $this->assertSame('11111111-1111-1111-1111-111111111111', $merged[1]['uuid']);
        $this->assertTrue($merged[2]['online']);
        $this->assertFalse($merged[3]['online']);
        $this->assertTrue($merged[3]['operator']);
    }

    public function test_filters_searches_and_paginates_with_full_roster_counts(): void
    {
        $players = PlayerDirectory::build(
            usercache: [
                ['name' => 'Alpha', 'uuid' => '00000000-0000-0000-0000-000000000001'],
                ['name' => 'Bravo', 'uuid' => '00000000-0000-0000-0000-000000000002'],
                ['name' => 'Charlie', 'uuid' => '00000000-0000-0000-0000-000000000003'],
                ['name' => 'Delta', 'uuid' => '00000000-0000-0000-0000-000000000004'],
            ],
            ops: [['name' => 'Alpha', 'uuid' => '00000000-0000-0000-0000-000000000001', 'level' => 4]],
            whitelist: [['name' => 'Bravo', 'uuid' => '00000000-0000-0000-0000-000000000002']],
            bans: [['name' => 'Delta', 'uuid' => '00000000-0000-0000-0000-000000000004', 'reason' => 'Spam']],
            savedUuids: [],
            online: [['name' => 'Charlie', 'uuid' => '00000000-0000-0000-0000-000000000003']],
        );

        $page2 = PlayerDirectory::paginate($players, filter: 'all', search: '', page: 2, perPage: 2);
        $this->assertSame(['Bravo', 'Delta'], array_column($page2['players'], 'name'));
        $this->assertSame(4, $page2['total']);
        $this->assertSame(2, $page2['page']);
        $this->assertSame(2, $page2['total_pages']);
        $this->assertSame(['total' => 4, 'online' => 1, 'ops' => 1, 'whitelisted' => 1, 'banned' => 1], $page2['counts']);
        $this->assertSame(['Charlie'], $page2['online_players']);

        $banned = PlayerDirectory::paginate($players, filter: 'banned', search: '', page: 1, perPage: 50);
        $this->assertSame(['Delta'], array_column($banned['players'], 'name'));
        $this->assertSame(1, $banned['total']);
        $this->assertSame(4, $banned['counts']['total']);

        $opsAlias = PlayerDirectory::paginate($players, filter: 'operators', search: '', page: 1, perPage: 50);
        $this->assertSame(['Alpha'], array_column($opsAlias['players'], 'name'));

        $byUuid = PlayerDirectory::paginate($players, filter: 'all', search: '000000000002', page: 1, perPage: 50);
        $this->assertSame(['Bravo'], array_column($byUuid['players'], 'name'));

        // Out-of-bounds page clamps to total_pages
        $clamped = PlayerDirectory::paginate($players, filter: 'banned', search: '', page: 99, perPage: 50);
        $this->assertSame(1, $clamped['page']);
        $this->assertCount(1, $clamped['players']);
    }

    public function test_handles_large_player_rosters_quickly(): void
    {
        $savedUuids = [];

        for ($i = 0; $i < 10_000; $i++) {
            $savedUuids[] = sprintf('00000000-0000-4000-8000-%012x', $i);
        }

        $online = [];

        for ($i = 0; $i < 50; $i++) {
            $online[] = ['name' => "Player{$i}", 'uuid' => null];
        }

        $roster = PlayerDirectory::build([], [], [], [], $savedUuids, []);
        $merged = PlayerDirectory::mergeOnline($roster, $online);
        $page = PlayerDirectory::paginate($merged, filter: 'all', search: 'Player4', page: 1, perPage: 20);

        $this->assertSame(10_050, $page['counts']['total']);
        $this->assertSame(50, $page['counts']['online']);
        $this->assertSame(11, $page['total']); // Player4, Player40..Player49
        $this->assertCount(11, $page['players']);
    }
}
