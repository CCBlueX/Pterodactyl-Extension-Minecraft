import { useEffect, useState, type DragEvent } from 'react';
import {
    Alert,
    Button,
    Dialog,
    Empty,
    EmptyDescription,
    EmptyHeader,
    EmptyMedia,
    EmptyTitle,
    NamedIcon,
} from '@pterodactyl/sdk';
import type { Item, Slot, SlotLocation } from '../api';
import ItemSlot from '../components/ItemSlot';
import {
    containerItemCount,
    isBundleItem,
    isContainerItem,
    itemName,
    sameSlotLocation,
    slotLocationLabel,
} from '../lib/format';

interface ContainerDialogProps {
    open: boolean;
    item: Item | null;
    parentLocation: SlotLocation | null;
    canManage: boolean;
    playerOnline: boolean;
    pending: boolean;
    onClose: () => void;
    onMove: (from: SlotLocation, to: SlotLocation) => Promise<void>;
    onRequestDelete: (target: SlotLocation, label: string) => void;
    onSelectForOuterMove: (location: SlotLocation) => void;
}

const DRAG_MIME = 'application/x-mc-container-slot';

export default function ContainerDialog({
    open,
    item,
    parentLocation,
    canManage,
    playerOnline,
    pending,
    onClose,
    onMove,
    onRequestDelete,
    onSelectForOuterMove,
}: ContainerDialogProps) {
    const [selected, setSelected] = useState<SlotLocation | null>(null);

    useEffect(() => {
        if (!open) {
            setSelected(null);
        }
    }, [open]);

    const isContainer = item !== null && isContainerItem(item);
    const isBundle = item !== null && isBundleItem(item);
    const title = item ? item.name ?? itemName(item.id) : 'Container';
    const count = item ? containerItemCount(item) : 0;
    const description = item
        ? isContainer
            ? `${itemName(item.id)} · ${count} of 27 slots used`
            : `${itemName(item.id)} · ${count} ${count === 1 ? 'stack' : 'stacks'} inside`
        : undefined;

    const selectedItem: Slot = (() => {
        if (!item || !selected) {
            return null;
        }

        if (selected.container_slot !== undefined) {
            return item.container?.[selected.container_slot] ?? null;
        }

        if (selected.bundle_index !== undefined) {
            return item.bundle?.[selected.bundle_index] ?? null;
        }

        return null;
    })();

    const handleContainerClick = async (slotIndex: number, slotItem: Slot) => {
        if (!canManage || !parentLocation || pending) {
            return;
        }

        const location: SlotLocation = {
            section: parentLocation.section,
            slot: parentLocation.slot,
            container_slot: slotIndex,
        };

        if (selected !== null) {
            if (sameSlotLocation(selected, location)) {
                setSelected(null);

                return;
            }

            await onMove(selected, location);
            setSelected(null);

            return;
        }

        if (slotItem !== null) {
            setSelected(location);
        }
    };

    const handleDragStart = (slotIndex: number) => (event: DragEvent<HTMLButtonElement>) => {
        if (!canManage || !parentLocation) {
            return;
        }

        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData(DRAG_MIME, String(slotIndex));
    };

    const handleDragOver = (event: DragEvent<HTMLButtonElement>) => {
        if (!canManage) {
            return;
        }

        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
    };

    const handleDrop = (targetIndex: number) => async (event: DragEvent<HTMLButtonElement>) => {
        if (!canManage || !parentLocation || pending) {
            return;
        }

        event.preventDefault();
        const raw = event.dataTransfer.getData(DRAG_MIME);
        const sourceIndex = Number.parseInt(raw, 10);

        if (Number.isNaN(sourceIndex) || sourceIndex === targetIndex) {
            return;
        }

        await onMove(
            { section: parentLocation.section, slot: parentLocation.slot, container_slot: sourceIndex },
            { section: parentLocation.section, slot: parentLocation.slot, container_slot: targetIndex }
        );
        setSelected(null);
    };

    const handleBundleClick = (index: number) => {
        if (!canManage || !parentLocation || pending) {
            return;
        }

        const location: SlotLocation = {
            section: parentLocation.section,
            slot: parentLocation.slot,
            bundle_index: index,
        };

        setSelected((current) => (sameSlotLocation(current, location) ? null : location));
    };

    return (
        <Dialog open={open && item !== null} onClose={onClose} title={title} description={description}>
            {item && parentLocation && (
                <div className='mc:grid mc:gap-3'>
                    {canManage && playerOnline && (
                        <Alert type='warning'>
                            This player is online. Minecraft overwrites saved data when it next saves or they disconnect.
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
                                {selected.container_slot !== undefined && (
                                    <p className='mc:text-[0.7rem] mc:text-muted-foreground'>
                                        Click another slot to move or swap.
                                    </p>
                                )}
                            </div>
                            <div className='mc:flex mc:flex-wrap mc:items-center mc:gap-1.5'>
                                {selected.container_slot !== undefined && (
                                    <Button
                                        size='small'
                                        isSecondary
                                        disabled={pending}
                                        onClick={() => {
                                            onSelectForOuterMove(selected);
                                            onClose();
                                        }}
                                    >
                                        Move out
                                    </Button>
                                )}
                                <Button.Danger
                                    size='small'
                                    disabled={pending}
                                    onClick={() => {
                                        onRequestDelete(selected, selectedItem.name ?? itemName(selectedItem.id));
                                        setSelected(null);
                                    }}
                                >
                                    Delete
                                </Button.Danger>
                                <Button.Text size='small' disabled={pending} onClick={() => setSelected(null)}>
                                    Cancel
                                </Button.Text>
                            </div>
                        </div>
                    )}

                    {isContainer && item.container && (
                        <div className='mc:grid mc:grid-cols-9 mc:gap-1'>
                            {item.container.map((slot, index) => {
                                const location: SlotLocation = {
                                    section: parentLocation.section,
                                    slot: parentLocation.slot,
                                    container_slot: index,
                                };

                                return (
                                    <ItemSlot
                                        key={index}
                                        item={slot}
                                        label={`Slot ${index + 1}`}
                                        selected={sameSlotLocation(selected, location)}
                                        dropTarget={canManage && selected !== null && !sameSlotLocation(selected, location)}
                                        draggable={canManage && slot !== null}
                                        interactive={canManage}
                                        disabled={pending}
                                        onClick={() => void handleContainerClick(index, slot)}
                                        onDragStart={handleDragStart(index)}
                                        onDragOver={handleDragOver}
                                        onDrop={(event) => void handleDrop(index)(event)}
                                    />
                                );
                            })}
                        </div>
                    )}

                    {isBundle && item.bundle && (
                        item.bundle.length === 0 ? (
                            <Empty size='compact'>
                                <EmptyHeader>
                                    <EmptyMedia variant='icon'>
                                        <NamedIcon name='package-open' />
                                    </EmptyMedia>
                                    <EmptyTitle>Empty bundle</EmptyTitle>
                                    <EmptyDescription>This bundle does not hold any items.</EmptyDescription>
                                </EmptyHeader>
                            </Empty>
                        ) : (
                            <div className='mc:grid mc:grid-cols-6 mc:gap-1 mc:sm:grid-cols-9'>
                                {item.bundle.map((entry, index) => {
                                    const location: SlotLocation = {
                                        section: parentLocation.section,
                                        slot: parentLocation.slot,
                                        bundle_index: index,
                                    };

                                    return (
                                        <ItemSlot
                                            key={index}
                                            item={entry}
                                            label={`Bundle item ${index + 1}`}
                                            selected={sameSlotLocation(selected, location)}
                                            interactive={canManage}
                                            disabled={pending}
                                            onClick={() => handleBundleClick(index)}
                                        />
                                    );
                                })}
                            </div>
                        )
                    )}
                </div>
            )}
            <Dialog.Footer>
                {canManage && item && parentLocation && (
                    <>
                        <Button
                            size='small'
                            isSecondary
                            disabled={pending}
                            onClick={() => {
                                onSelectForOuterMove(parentLocation);
                                onClose();
                            }}
                        >
                            Move {isBundle ? 'bundle' : 'box'}
                        </Button>
                        <Button.Danger
                            size='small'
                            disabled={pending}
                            onClick={() => {
                                onRequestDelete(parentLocation, item.name ?? itemName(item.id));
                                onClose();
                            }}
                        >
                            Delete {isBundle ? 'bundle' : 'box'}
                        </Button.Danger>
                    </>
                )}
                <Button.Text size='small' onClick={onClose}>
                    Close
                </Button.Text>
            </Dialog.Footer>
        </Dialog>
    );
}
