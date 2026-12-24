import { Button, Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle, NamedIcon } from '@pterodactyl/sdk';
import type { Player, PlayerFilter } from '../api';
import PlayerHead from '../components/PlayerHead';
import PlayerBadges from './PlayerBadges';

export type Filter = PlayerFilter | 'banned-ips';

export const FILTERS: { id: Filter; label: string }[] = [
    { id: 'all', label: 'All' },
    { id: 'online', label: 'Online' },
    { id: 'banned', label: 'Banned' },
    { id: 'whitelisted', label: 'Whitelist' },
    { id: 'ops', label: 'Operators' },
    { id: 'banned-ips', label: 'Banned IPs' },
];

interface FilterChipsProps {
    filter: Filter;
    counts: Record<Filter, number>;
    onFilter: (filter: Filter) => void;
}

export function FilterChips({ filter, counts, onFilter }: FilterChipsProps) {
    return (
        <div className='mc:grid mc:grid-cols-2 mc:gap-2'>
            {FILTERS.map((chip) => (
                <button
                    key={chip.id}
                    type='button'
                    aria-pressed={chip.id === filter}
                    onClick={() => onFilter(chip.id)}
                    className={
                        chip.id === filter
                            ? 'mc:rounded-sm mc:bg-primary mc:px-3 mc:py-1.5 mc:text-left mc:text-xs mc:text-primary-foreground'
                            : 'mc:rounded-sm mc:border mc:border-border mc:bg-card mc:px-3 mc:py-1.5 mc:text-left mc:text-xs mc:text-muted-foreground mc:transition-colors mc:hover:text-foreground'
                    }
                >
                    {chip.label} ({counts[chip.id]})
                </button>
            ))}
        </div>
    );
}

interface PlayerListProps {
    players: Player[];
    selected: string | null;
    loading?: boolean;
    onSelect: (player: Player) => void;
}

export function PlayerList({ players, selected, loading = false, onSelect }: PlayerListProps) {
    if (players.length === 0) {
        return (
            <Empty>
                <EmptyHeader>
                    <EmptyMedia variant='icon'>
                        <NamedIcon name='users' />
                    </EmptyMedia>
                    <EmptyTitle>No players found</EmptyTitle>
                    <EmptyDescription>Players show up here once they join or are added to a list.</EmptyDescription>
                </EmptyHeader>
            </Empty>
        );
    }

    return (
        <ul className={`mc:grid mc:gap-2 ${loading ? 'mc:opacity-60 mc:transition-opacity' : ''}`}>
            {players.map((player) => {
                const key = player.uuid ?? player.name;

                return (
                    <li key={key}>
                        <button
                            type='button'
                            onClick={() => onSelect(player)}
                            aria-current={key === selected}
                            className={`mc:flex mc:w-full mc:items-center mc:gap-3 mc:rounded-sm mc:border mc:bg-card mc:p-2 mc:text-left mc:shadow-sm mc:transition-colors ${
                                key === selected ? 'mc:border-primary' : 'mc:border-transparent mc:hover:border-border'
                            }`}
                        >
                            <span className='mc:relative'>
                                <PlayerHead player={player} size={32} />
                                {player.online && (
                                    <span className='mc:absolute mc:-right-0.5 mc:-bottom-0.5 mc:h-2.5 mc:w-2.5 mc:rounded-full mc:border-2 mc:border-card mc:bg-success' />
                                )}
                            </span>
                            <span className='mc:min-w-0'>
                                <span className='mc:block mc:truncate mc:text-sm mc:text-foreground'>{player.name}</span>
                                <PlayerBadges player={player} />
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}

interface PaginationBarProps {
    page: number;
    perPage: number;
    total: number;
    totalPages: number;
    loading?: boolean;
    onPageChange: (page: number) => void;
}

export function PaginationBar({ page, perPage, total, totalPages, loading = false, onPageChange }: PaginationBarProps) {
    if (totalPages <= 1) {
        return null;
    }

    const start = (page - 1) * perPage + 1;
    const end = Math.min(page * perPage, total);

    return (
        <div className='mc:flex mc:items-center mc:justify-between mc:gap-2 mc:rounded-sm mc:border mc:border-border mc:bg-card mc:px-2.5 mc:py-1.5'>
            <span className='mc:text-xs mc:text-muted-foreground'>
                {start}–{end} of {total}
            </span>
            <div className='mc:flex mc:items-center mc:gap-1'>
                <Button
                    size='small'
                    isSecondary
                    disabled={loading || page <= 1}
                    aria-label='Previous page'
                    onClick={() => onPageChange(page - 1)}
                >
                    <NamedIcon name='chevron-left' className='mc:h-3.5 mc:w-3.5' />
                </Button>
                <span className='mc:px-1.5 mc:font-mono mc:text-xs mc:text-foreground'>
                    {page} / {totalPages}
                </span>
                <Button
                    size='small'
                    isSecondary
                    disabled={loading || page >= totalPages}
                    aria-label='Next page'
                    onClick={() => onPageChange(page + 1)}
                >
                    <NamedIcon name='chevron-right' className='mc:h-3.5 mc:w-3.5' />
                </Button>
            </div>
        </div>
    );
}
