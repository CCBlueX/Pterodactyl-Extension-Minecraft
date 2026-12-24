import { useState, type DragEvent } from 'react';
import { NamedIcon, Tooltip } from '@pterodactyl/sdk';
import type { Slot } from '../api';
import { itemIconUrls } from '../config';
import { containerItemCount, isBundleItem, isContainerItem, itemName } from '../lib/format';
import ItemTooltip from './ItemTooltip';

export interface ItemSlotProps {
    item: Slot;
    label?: string;
    selected?: boolean;
    dropTarget?: boolean;
    draggable?: boolean;
    interactive?: boolean;
    disabled?: boolean;
    onClick?: () => void;
    onDragStart?: (event: DragEvent<HTMLButtonElement>) => void;
    onDragOver?: (event: DragEvent<HTMLButtonElement>) => void;
    onDrop?: (event: DragEvent<HTMLButtonElement>) => void;
}

export default function ItemSlot({
    item,
    label,
    selected = false,
    dropTarget = false,
    draggable = false,
    interactive = false,
    disabled = false,
    onClick,
    onDragStart,
    onDragOver,
    onDrop,
}: ItemSlotProps) {
    const base =
        'mc:relative mc:flex mc:aspect-square mc:w-full mc:min-w-8 mc:max-w-12 mc:items-center mc:justify-center mc:rounded-sm mc:border mc:bg-sunken mc:p-0 mc:transition-colors mc:focus-visible:outline-none mc:focus-visible:ring-2 mc:focus-visible:ring-primary';

    const borderClass = selected
        ? 'mc:border-primary mc:ring-2 mc:ring-primary'
        : dropTarget
          ? 'mc:border-primary/60 mc:hover:border-primary mc:hover:bg-primary/5'
          : item?.enchanted
            ? 'mc:border-border mc:ring-1 mc:ring-primary/60'
            : 'mc:border-border';

    if (item === null) {
        if (interactive || dropTarget) {
            return (
                <button
                    type='button'
                    disabled={disabled}
                    aria-label={label ? `Empty ${label} slot` : 'Empty slot'}
                    title={label}
                    onClick={onClick}
                    onDragOver={onDragOver}
                    onDrop={onDrop}
                    className={`${base} ${borderClass} mc:cursor-pointer`}
                />
            );
        }

        return <div className={`${base} ${borderClass}`} title={label} />;
    }

    const name = item.name ?? itemName(item.id);
    const isContainer = isContainerItem(item) || isBundleItem(item);
    const containedCount = isContainer ? containerItemCount(item) : 0;
    const maxDamage = item.max_damage ?? null;
    const durabilityRatio =
        item.damage > 0 && maxDamage !== null && maxDamage > 0 ? Math.max(0, Math.min(1, (maxDamage - item.damage) / maxDamage)) : null;
    const durabilityTone =
        durabilityRatio === null ? '' : durabilityRatio > 0.5 ? 'mc:bg-success' : durabilityRatio > 0.2 ? 'mc:bg-warning' : 'mc:bg-destructive';

    const clickable = interactive || isContainer;

    return (
        <Tooltip content={<ItemTooltip item={item} />} placement='top'>
            <button
                type='button'
                disabled={disabled}
                draggable={draggable && !disabled}
                aria-label={label ? `${label}: ${name}` : name}
                aria-pressed={selected || undefined}
                onClick={clickable ? onClick : undefined}
                onDragStart={onDragStart}
                onDragOver={onDragOver}
                onDrop={onDrop}
                className={`${base} ${borderClass} ${clickable ? 'mc:cursor-pointer mc:hover:border-primary/80' : 'mc:cursor-default'}`}
            >
                <ItemIcon key={item.id} id={item.id} name={name} />

                {isContainer && (
                    <span
                        className='mc:absolute mc:top-0.5 mc:left-0.5 mc:flex mc:items-center mc:gap-0.5 mc:rounded-[2px] mc:bg-card/90 mc:px-0.5 mc:text-[0.55rem] mc:leading-tight mc:font-semibold mc:text-primary'
                        aria-hidden
                    >
                        {containedCount > 0 ? containedCount : <NamedIcon name='box' className='mc:h-2.5 mc:w-2.5' />}
                    </span>
                )}

                {item.count > 1 && (
                    <span className='mc:absolute mc:right-0.5 mc:bottom-0 mc:font-mono mc:text-xs mc:font-semibold mc:text-foreground mc:drop-shadow'>
                        {item.count}
                    </span>
                )}

                {durabilityRatio !== null && (
                    <span className='mc:absolute mc:right-1 mc:bottom-0.5 mc:left-1 mc:h-0.5 mc:overflow-hidden mc:rounded-full mc:bg-background/80'>
                        <span className={`mc:block mc:h-full ${durabilityTone}`} style={{ width: `${Math.round(durabilityRatio * 100)}%` }} />
                    </span>
                )}
            </button>
        </Tooltip>
    );
}

function ItemIcon({ id, name }: { id: string; name: string }) {
    const urls = itemIconUrls(id);
    const [attempt, setAttempt] = useState(0);

    if (attempt >= urls.length) {
        return <span className='mc:px-0.5 mc:text-center mc:text-[0.6rem] mc:leading-tight mc:text-muted-foreground'>{name}</span>;
    }

    return (
        <img
            alt={name}
            src={urls[attempt]}
            loading='lazy'
            draggable={false}
            onError={() => setAttempt((current) => current + 1)}
            className='mc:h-3/4 mc:w-3/4 mc:object-contain'
            style={{ imageRendering: 'pixelated' }}
        />
    );
}
