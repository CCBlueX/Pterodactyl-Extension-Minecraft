import { useEffect, useMemo, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import {
    Alert,
    Button,
    Empty,
    EmptyDescription,
    EmptyHeader,
    EmptyMedia,
    EmptyTitle,
    Input,
    NamedIcon,
    ServerContentBlock,
    ServerError,
    Spinner,
    httpErrorToHuman,
} from '@pterodactyl/sdk';
import { getPlayers, keys, type Player, type PlayerFilter } from '../api';
import { WIDE, matchesMedia } from '../lib/media';
import Activity from '../players/Activity';
import AddPlayer from '../players/AddPlayer';
import BannedIps from '../players/BannedIps';
import { FilterChips, PaginationBar, PlayerList, type Filter } from '../players/PlayerList';
import PlayerPanel from '../players/PlayerPanel';
import ServerOverview from '../players/ServerOverview';
import { usePlayers, useServerIdentifiers } from '../players/hooks';

const PER_PAGE = 50;

export default function PlayersScreen() {
    const { identifier } = useServerIdentifiers();
    const queryClient = useQueryClient();
    const [filter, setFilter] = useState<Filter>('all');
    const [search, setSearch] = useState('');
    const [debouncedSearch, setDebouncedSearch] = useState('');
    const [page, setPage] = useState(1);
    const [selectedPlayer, setSelectedPlayer] = useState<Player | null>(null);
    const [retrying, setRetrying] = useState(false);
    const details = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(search.trim());
            setPage(1);
        }, 250);

        return () => clearTimeout(timer);
    }, [search]);

    const apiFilter: PlayerFilter = filter === 'banned-ips' ? 'all' : filter;
    const queryParams = useMemo(
        () => ({ filter: apiFilter, q: debouncedSearch, page, per_page: PER_PAGE }),
        [apiFilter, debouncedSearch, page]
    );
    const players = usePlayers(queryParams);

    const list = players.data?.players ?? [];
    const selectedKey = selectedPlayer ? (selectedPlayer.uuid ?? selectedPlayer.name) : null;

    // Keep the selected player's badges live whenever they appear in fresh results.
    const current = useMemo(() => {
        if (!selectedPlayer) {
            return null;
        }

        return list.find((player) => (player.uuid ?? player.name) === selectedKey) ?? selectedPlayer;
    }, [list, selectedKey, selectedPlayer]);

    const counts = useMemo<Record<Filter, number>>(() => {
        const apiCounts = players.data?.counts;

        if (apiCounts) {
            return {
                all: apiCounts.total,
                online: apiCounts.online,
                banned: apiCounts.banned,
                whitelisted: apiCounts.whitelisted,
                ops: apiCounts.ops,
                'banned-ips': apiCounts.banned_ips,
            };
        }

        return {
            all: list.length,
            online: list.filter((p) => p.online).length,
            banned: list.filter((p) => p.banned).length,
            whitelisted: list.filter((p) => p.whitelisted).length,
            ops: list.filter((p) => p.operator).length,
            'banned-ips': players.data?.banned_ips.length ?? 0,
        };
    }, [players.data, list]);

    const onlineNames = players.data?.online_players ?? list.filter((player) => player.online).map((player) => player.name);

    // In the stacked layout the details sit below the list, so bring them into view after a pick.
    const pick = (player: Player) => {
        setSelectedPlayer(player);

        if (!matchesMedia(WIDE)) {
            requestAnimationFrame(() => details.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        }
    };

    const handleFilter = (next: Filter) => {
        setFilter(next);
        setPage(1);
    };

    const retryFullList = async () => {
        setRetrying(true);

        try {
            const fresh = await getPlayers(identifier, { ...queryParams, fresh: true });
            queryClient.setQueryData(keys.players(identifier, queryParams), fresh);
        } finally {
            setRetrying(false);
        }
    };

    if (players.isError) {
        return <ServerError title='Could not load players' message={httpErrorToHuman(players.error)} onRetry={() => players.refetch()} />;
    }

    return (
        <ServerContentBlock title='Players'>
            {!players.data ? (
                <Spinner centered size={Spinner.Size.LARGE} />
            ) : (
                <>
                    <div className='mc:grid mc:gap-6 mc:lg:grid-cols-[20rem_minmax(0,1fr)]'>
                        <div className='mc:grid mc:content-start mc:gap-3'>
                            <ServerOverview data={players.data} />
                            <FilterChips filter={filter} counts={counts} onFilter={handleFilter} />
                            {filter === 'banned-ips' ? (
                                <BannedIps entries={players.data.banned_ips} />
                            ) : (
                                <>
                                    <Input
                                        placeholder='Search players...'
                                        aria-label='Search players'
                                        value={search}
                                        onChange={(event) => setSearch(event.currentTarget.value)}
                                    />
                                    {players.data.partial && (
                                        <Alert type='info'>
                                            <div className='mc:grid mc:gap-2'>
                                                <p className='mc:text-xs'>
                                                    {players.data.partial_reason ?? 'Some offline player files were skipped due to directory size.'}
                                                </p>
                                                <div>
                                                    <Button size='small' isSecondary isLoading={retrying} onClick={() => void retryFullList()}>
                                                        Retry
                                                    </Button>
                                                </div>
                                            </div>
                                        </Alert>
                                    )}
                                    <PlayerList
                                        players={list}
                                        selected={selectedKey}
                                        loading={players.isPlaceholderData}
                                        onSelect={pick}
                                    />
                                    <PaginationBar
                                        page={players.data.page}
                                        perPage={players.data.per_page}
                                        total={players.data.total}
                                        totalPages={players.data.total_pages}
                                        loading={players.isPlaceholderData}
                                        onPageChange={setPage}
                                    />
                                    <AddPlayer />
                                </>
                            )}
                        </div>
                        <div ref={details} className='mc:grid mc:min-w-0 mc:scroll-mt-4 mc:grid-cols-1'>
                            {current ? (
                                <PlayerPanel key={selectedKey} player={current} onlinePlayers={onlineNames} />
                            ) : (
                                <Empty className='mc:border mc:bg-card'>
                                    <EmptyHeader>
                                        <EmptyMedia variant='icon'>
                                            <NamedIcon name='user-round' />
                                        </EmptyMedia>
                                        <EmptyTitle>Select a player</EmptyTitle>
                                        <EmptyDescription>Pick a player from the list to see their inventory, statistics and actions.</EmptyDescription>
                                    </EmptyHeader>
                                </Empty>
                            )}
                        </div>
                    </div>
                    <div className='mc:mt-6'>
                        <Activity />
                    </div>
                </>
            )}
        </ServerContentBlock>
    );
}
