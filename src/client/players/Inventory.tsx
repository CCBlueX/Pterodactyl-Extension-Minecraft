import type { DragEvent } from 'react';
import type { ArmorPart, InventorySection, PlayerInventoryData, Slot, SlotLocation } from '../api';
import ItemSlot from '../components/ItemSlot';
import { sameSlotLocation } from '../lib/format';

const DRAG_MIME = 'application/x-mc-slot';

interface InventoryViewProps {
    data: PlayerInventoryData;
    canManage: boolean;
    selected: SlotLocation | null;
    pending: boolean;
    onSlotClick: (location: SlotLocation, item: Slot) => void;
    onMove: (from: SlotLocation, to: SlotLocation) => void;
}

function Caption({ children }: { children: string }) {
    return <p className='mc:mb-1 mc:text-xs mc:text-muted-foreground'>{children}</p>;
}

function makeDragHandlers(
    location: SlotLocation,
    canManage: boolean,
    pending: boolean,
    onMove: (from: SlotLocation, to: SlotLocation) => void
) {
    return {
        onDragStart: (event: DragEvent<HTMLButtonElement>) => {
            if (!canManage || pending) {
                return;
            }

            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData(DRAG_MIME, JSON.stringify(location));
        },
        onDragOver: (event: DragEvent<HTMLButtonElement>) => {
            if (!canManage || pending) {
                return;
            }

            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
        },
        onDrop: (event: DragEvent<HTMLButtonElement>) => {
            if (!canManage || pending) {
                return;
            }

            event.preventDefault();
            const raw = event.dataTransfer.getData(DRAG_MIME);

            if (!raw) {
                return;
            }

            try {
                const from = JSON.parse(raw) as SlotLocation;

                if (!sameSlotLocation(from, location)) {
                    onMove(from, location);
                }
            } catch {
                // Ignore malformed drag payloads from outside the inventory.
            }
        },
    };
}

function Grid({
    section,
    slots,
    labelPrefix,
    canManage,
    selected,
    pending,
    onSlotClick,
    onMove,
}: {
    section: InventorySection;
    slots: Slot[];
    labelPrefix: string;
    canManage: boolean;
    selected: SlotLocation | null;
    pending: boolean;
    onSlotClick: (location: SlotLocation, item: Slot) => void;
    onMove: (from: SlotLocation, to: SlotLocation) => void;
}) {
    return (
        <div className='mc:grid mc:grid-cols-9 mc:gap-1'>
            {slots.map((slot, index) => {
                const location: SlotLocation = { section, slot: index };
                const drag = makeDragHandlers(location, canManage, pending, onMove);

                return (
                    <ItemSlot
                        key={index}
                        item={slot}
                        label={`${labelPrefix} ${index + 1}`}
                        selected={sameSlotLocation(selected, location)}
                        dropTarget={canManage && selected !== null && !sameSlotLocation(selected, location)}
                        draggable={canManage && slot !== null}
                        interactive={canManage}
                        disabled={pending}
                        onClick={() => onSlotClick(location, slot)}
                        {...drag}
                    />
                );
            })}
        </div>
    );
}

const ARMOR_SLOTS: { part: ArmorPart; label: string }[] = [
    { part: 'head', label: 'Helmet' },
    { part: 'chest', label: 'Chestplate' },
    { part: 'legs', label: 'Leggings' },
    { part: 'feet', label: 'Boots' },
];

export function Inventory({ data, canManage, selected, pending, onSlotClick, onMove }: InventoryViewProps) {
    const { armor, offhand, main, hotbar } = data.inventory;
    const offhandLocation: SlotLocation = { section: 'offhand', slot: 0 };
    const offhandDrag = makeDragHandlers(offhandLocation, canManage, pending, onMove);

    return (
        <div className='mc:flex mc:gap-4'>
            <div>
                <Caption>Armor</Caption>
                <div className='mc:grid mc:w-10 mc:gap-1'>
                    {ARMOR_SLOTS.map(({ part, label }) => {
                        const location: SlotLocation = { section: 'armor', slot: part };
                        const slotItem = armor[part];
                        const drag = makeDragHandlers(location, canManage, pending, onMove);

                        return (
                            <ItemSlot
                                key={part}
                                item={slotItem}
                                label={label}
                                selected={sameSlotLocation(selected, location)}
                                dropTarget={canManage && selected !== null && !sameSlotLocation(selected, location)}
                                draggable={canManage && slotItem !== null}
                                interactive={canManage}
                                disabled={pending}
                                onClick={() => onSlotClick(location, slotItem)}
                                {...drag}
                            />
                        );
                    })}
                </div>
            </div>
            <div>
                <Caption>Off-hand</Caption>
                <div className='mc:w-10'>
                    <ItemSlot
                        item={offhand}
                        label='Off-hand'
                        selected={sameSlotLocation(selected, offhandLocation)}
                        dropTarget={canManage && selected !== null && !sameSlotLocation(selected, offhandLocation)}
                        draggable={canManage && offhand !== null}
                        interactive={canManage}
                        disabled={pending}
                        onClick={() => onSlotClick(offhandLocation, offhand)}
                        {...offhandDrag}
                    />
                </div>
            </div>
            <div className='mc:flex-1'>
                <Caption>Main inventory</Caption>
                <Grid
                    section='main'
                    slots={main}
                    labelPrefix='Inventory'
                    canManage={canManage}
                    selected={selected}
                    pending={pending}
                    onSlotClick={onSlotClick}
                    onMove={onMove}
                />
                <div className='mc:mt-3'>
                    <Caption>Hotbar</Caption>
                    <Grid
                        section='hotbar'
                        slots={hotbar}
                        labelPrefix='Hotbar'
                        canManage={canManage}
                        selected={selected}
                        pending={pending}
                        onSlotClick={onSlotClick}
                        onMove={onMove}
                    />
                </div>
            </div>
        </div>
    );
}

export function EnderChest({ data, canManage, selected, pending, onSlotClick, onMove }: InventoryViewProps) {
    return (
        <div>
            <Caption>Ender chest</Caption>
            <Grid
                section='ender_chest'
                slots={data.ender_chest}
                labelPrefix='Ender Chest'
                canManage={canManage}
                selected={selected}
                pending={pending}
                onSlotClick={onSlotClick}
                onMove={onMove}
            />
        </div>
    );
}
