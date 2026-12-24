import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { httpErrorToHuman, toast, useCurrentServerRequired, useServerResources } from '@pterodactyl/sdk';
import {
    deletePlayerItem,
    getPlayers,
    keys,
    movePlayerItem,
    runPlayerAction,
    type PlayerAction,
    type PlayerDetails,
    type PlayersQuery,
    type SlotLocation,
} from '../api';

export function useServerIdentifiers() {
    const { identifier, uuid } = useCurrentServerRequired().attributes;

    return { identifier, uuid };
}

export function useIsRunning(): boolean {
    const { uuid } = useServerIdentifiers();

    return useServerResources(uuid, (data) => data.attributes.current_state).data === 'running';
}

export function usePlayers(query: PlayersQuery = {}) {
    const { identifier } = useServerIdentifiers();

    return useQuery({
        queryKey: keys.players(identifier, query),
        queryFn: () => getPlayers(identifier, query),
        placeholderData: keepPreviousData,
        refetchInterval: 30_000,
    });
}

export function usePlayerAction() {
    const { identifier } = useServerIdentifiers();
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: ({ action, input }: { action: PlayerAction; input?: Record<string, unknown> }) => runPlayerAction(identifier, action, input),
        onSuccess: ({ message }) => {
            toast.success(message);

            // Commands take a moment to reach the server and its files.
            setTimeout(() => queryClient.invalidateQueries({ queryKey: keys.playersRoot(identifier) }), 1500);
        },
        onError: (error) => toast.error(httpErrorToHuman(error)),
    });
}

export function useMovePlayerItem(playerUuid: string | null) {
    const { identifier } = useServerIdentifiers();
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: ({ from, to }: { from: SlotLocation; to: SlotLocation }) => movePlayerItem(identifier, playerUuid!, from, to),
        onSuccess: ({ message, data }) => {
            if (playerUuid) {
                queryClient.setQueryData<PlayerDetails>(keys.player(identifier, playerUuid), (current) =>
                    current ? { ...current, data } : current
                );
            }

            toast.success(message);
        },
        onError: (error) => toast.error(httpErrorToHuman(error)),
    });
}

export function useDeletePlayerItem(playerUuid: string | null) {
    const { identifier } = useServerIdentifiers();
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (target: SlotLocation) => deletePlayerItem(identifier, playerUuid!, target),
        onSuccess: ({ message, data }) => {
            if (playerUuid) {
                queryClient.setQueryData<PlayerDetails>(keys.player(identifier, playerUuid), (current) =>
                    current ? { ...current, data } : current
                );
            }

            toast.success(message);
        },
        onError: (error) => toast.error(httpErrorToHuman(error)),
    });
}
