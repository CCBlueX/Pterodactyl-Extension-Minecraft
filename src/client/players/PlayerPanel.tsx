import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Alert, Button, CopyOnClick, Dialog, Spinner, httpErrorToHuman, useServerPermission } from '@pterodactyl/sdk';
import { getPlayer, keys, type Player, type Slot, type SlotLocation } from '../api';
import PlayerHead from '../components/PlayerHead';
import Tabs from '../components/Tabs';
import {
    formatDate,
    isBundleItem,
    isContainerItem,
    itemName,
    readSlotItem,
    sameSlotLocation,
    slotLocationLabel,
} from '../lib/format';
import ContainerDialog from './ContainerDialog';
import { EnderChest, Inventory } from './Inventory';
import PlayerActions from './PlayerActions';
import PlayerBadges from './PlayerBadges';
import Statistics from './Statistics';
import {
    useDeletePlayerItem,
    useIsRunning,
    useMovePlayerItem,
    usePlayerAction,
    useServerIdentifiers,
} from './hooks';

export default function PlayerPanel({ player, onlinePlayers }: { player: Player; onlinePlayers: string[] }) {
    const { identifier } = useServerIdentifiers();
    const [tab, setTab] = useState<'inventory' | 'statistics'>('inventory');
    const [ender, setEnder] = useState(false);
    const [selected, setSelected] = useState<SlotLocation | null>(null);
    const [inspecting, setInspecting] = useState<SlotLocation | null>(null);
    const [confirmDelete, setConfirmDelete] = useState<{ target: SlotLocation; label: string } | null>(null);

    const running = useIsRunning();
    const canManage = useServerPermission('ext.minecraft.players-manage');
    const save = usePlayerAction();
    const moveItem = useMovePlayerItem(player.uuid);
    const deleteItem = useDeletePlayerItem(player.uuid);
    const editing = moveItem.isPending || deleteItem.isPending;

    const details = useQuery({
        queryKey: keys.player(identifier, player.uuid ?? ''),
        queryFn: () => getPlayer(identifier, player.uuid!),
        enabled: player.uuid !== null,
    });

    useEffect(() => {
        if (!selected) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && !inspecting && !confirmDelete) {
                setSelected(null);
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [selected, inspecting, confirmDelete]);

    const data = details.data?.data ?? null;
    const selectedItem = data && selected ? readSlotItem(data, selected) : null;
    const inspectedItem = data && inspecting ? readSlotItem(data, inspecting) : null;

    const refresh = async () => {
        if (running && canManage && player.online) {
            await save.mutateAsync({ action: 'save' }).catch(() => undefined);
            await new Promise((done) => setTimeout(done, 1500));
        }

        await details.refetch();
    };

    const handleMove = async (from: SlotLocation, to: SlotLocation) => {
        if (!canManage || editing) {
            return;
        }

        await moveItem
            .mutateAsync({ from, to })
            .then(() => setSelected(null))
            .catch(() => undefined);
    };

    const handleSlotClick = (location: SlotLocation, item: Slot) => {
        if (editing) {
            return;
        }

        if (canManage && selected !== null) {
            if (sameSlotLocation(selected, location)) {
                setSelected(null);

                return;
            }

            void handleMove(selected, location);

            return;
        }

        if (item !== null && (isContainerItem(item) || isBundleItem(item))) {
            setInspecting(location);

            return;
        }

        if (canManage && item !== null) {
            setSelected(location);
        }
    };

    const handleDeleteConfirmed = async () => {
        if (!confirmDelete) {
            return;
        }

        const { target } = confirmDelete;
        await deleteItem
            .mutateAsync(target)
            .then(() => {
                if (sameSlotLocation(selected, target)) {
                    setSelected(null);
                }

                if (sameSlotLocation(inspecting, target)) {
                    setInspecting(null);
                }

                setConfirmDelete(null);
            })
            .catch(() => undefined);
    };

    return (
        <div className='mc:grid mc:gap-4'>
            <div className='mc:flex mc:items-center mc:gap-4 mc:rounded-sm mc:bg-card mc:p-4 mc:shadow-md'>
                <PlayerHead player={player} size={56} />
                <div className='mc:min-w-0'>
                    <h2 className='mc:truncate mc:font-header mc:text-xl mc:font-semibold mc:text-foreground'>{player.name}</h2>
                    {player.uuid && (
                        <CopyOnClick text={player.uuid}>
                            <p className='mc:truncate mc:font-mono mc:text-xs mc:text-muted-foreground'>{player.uuid}</p>
                        </CopyOnClick>
                    )}
                    <div className='mc:mt-1'>
                        <PlayerBadges player={player} />
                    </div>
                </div>
            </div>

            <PlayerActions player={player} onlinePlayers={onlinePlayers} />

            <div className='mc:rounded-sm mc:bg-card mc:shadow-md'>
                <div className='mc:flex mc:flex-wrap mc:items-center mc:justify-between mc:gap-2 mc:px-3 mc:pt-1'>
                    <Tabs
                        active={tab}
                        onChange={setTab}
                        tabs={[
                            { id: 'inventory', label: 'Inventory' },
                            { id: 'statistics', label: 'Statistics' },
                        ]}
                    />
                    <div className='mc:flex mc:gap-2 mc:py-2'>
                        <Button size='small' isSecondary isLoading={details.isFetching || save.isPending} disabled={player.uuid === null} onClick={refresh}>
                            Refresh
                        </Button>
                        {tab === 'inventory' && (
                            <Button size='small' isSecondary onClick={() => setEnder((value) => !value)}>
                                {ender ? 'Inventory' : 'Ender Chest'}
                            </Button>
                        )}
                    </div>
                </div>
                <div className='mc:p-3'>
                    {player.uuid === null ? (
                        <p className='mc:text-sm mc:text-muted-foreground'>The UUID of this player is unknown until they join.</p>
                    ) : details.isLoading ? (
                        <Spinner centered />
                    ) : details.isError ? (
                        <p className='mc:text-sm mc:text-destructive'>{httpErrorToHuman(details.error)}</p>
                    ) : details.data && tab === 'statistics' ? (
                        <Statistics details={details.data} />
                    ) : data ? (
                        <div className='mc:grid mc:gap-3'>
                            {canManage && player.online && (
                                <Alert type='warning'>
                                    {player.name} is currently online. Edits to saved player files are overwritten when Minecraft next saves or the player disconnects.
                                </Alert>
                            )}

                            {canManage && selected && selectedItem && (
                                <div className='mc:flex mc:flex-wrap mc:items-center mc:justify-between mc:gap-2 mc:rounded-sm mc:border mc:border-primary/40 mc:bg-sunken mc:px-3 mc:py-2'>
                                    <div className='mc:min-w-0'>
                                        <p className='mc:truncate mc:text-xs mc:font-medium mc:text-foreground'>
                                            {selectedItem.name ?? itemName(selectedItem.id)}
                                            <span className='mc:ml-1.5 mc:font-normal mc:text-muted-foreground'>
                                                ({slotLocationLabel(selected)})
                                            </span>
                                        </p>
                                        <p className='mc:text-[0.7rem] mc:text-muted-foreground'>
                                            Click any slot in the inventory or ender chest to move or swap.
                                        </p>
                                    </div>
                                    <div className='mc:flex mc:flex-wrap mc:items-center mc:gap-1.5'>
                                        {(isContainerItem(selectedItem) || isBundleItem(selectedItem)) && selected.container_slot === undefined && (
                                            <Button
                                                size='small'
                                                isSecondary
                                                disabled={editing}
                                                onClick={() => {
                                                    setInspecting(selected);
                                                    setSelected(null);
                                                }}
                                            >
                                                Inspect
                                            </Button>
                                        )}
                                        <Button.Danger
                                            size='small'
                                            disabled={editing}
                                            onClick={() =>
                                                setConfirmDelete({
                                                    target: selected,
                                                    label: selectedItem.name ?? itemName(selectedItem.id),
                                                })
                                            }
                                        >
                                            Delete
                                        </Button.Danger>
                                        <Button.Text size='small' disabled={editing} onClick={() => setSelected(null)}>
                                            Cancel
                                        </Button.Text>
                                    </div>
                                </div>
                            )}

                            {ender ? (
                                <EnderChest
                                    data={data}
                                    canManage={canManage}
                                    selected={selected}
                                    pending={editing}
                                    onSlotClick={handleSlotClick}
                                    onMove={(from, to) => void handleMove(from, to)}
                                />
                            ) : (
                                <Inventory
                                    data={data}
                                    canManage={canManage}
                                    selected={selected}
                                    pending={editing}
                                    onSlotClick={handleSlotClick}
                                    onMove={(from, to) => void handleMove(from, to)}
                                />
                            )}

                            {canManage && !selected && (
                                <p className='mc:text-xs mc:text-muted-foreground'>
                                    Click an item to move or delete it, drag items between slots, or click a shulker box or bundle to inspect its contents.
                                </p>
                            )}
                        </div>
                    ) : (
                        <p className='mc:text-sm mc:text-muted-foreground'>{player.name} has no saved player data yet.</p>
                    )}
                    {details.data?.saved_at && (
                        <p className='mc:mt-3 mc:text-xs mc:text-muted-foreground'>
                            Saved by the server at {formatDate(details.data.saved_at)}.
                            {player.online && ' Online players are saved every few minutes.'}
                        </p>
                    )}
                </div>
            </div>

            <ContainerDialog
                open={inspecting !== null && inspectedItem !== null}
                item={inspectedItem}
                parentLocation={inspecting}
                canManage={canManage}
                playerOnline={player.online}
                pending={editing}
                onClose={() => setInspecting(null)}
                onMove={handleMove}
                onRequestDelete={(target, label) => setConfirmDelete({ target, label })}
                onSelectForOuterMove={(location) => setSelected(location)}
            />

            <Dialog.Confirm
                open={confirmDelete !== null}
                onClose={() => setConfirmDelete(null)}
                title={`Delete ${confirmDelete?.label ?? 'item'}?`}
                confirm='Delete item'
                pending={deleteItem.isPending}
                onConfirmed={() => void handleDeleteConfirmed()}
            >
                {confirmDelete && (
                    <>
                        Removes this item from {slotLocationLabel(confirmDelete.target)}. This cannot be undone.
                        {player.online && ' Because the player is currently online, Minecraft may overwrite this change when it saves.'}
                    </>
                )}
            </Dialog.Confirm>
        </div>
    );
}
