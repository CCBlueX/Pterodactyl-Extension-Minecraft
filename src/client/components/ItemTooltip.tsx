import type { Item } from '../api';
import {
    enchantmentLabel,
    isBundleItem,
    isContainerItem,
    isCurseEnchantment,
    itemName,
    potionEffectLabel,
} from '../lib/format';

export default function ItemTooltip({ item }: { item: Item }) {
    const baseName = itemName(item.id);
    const displayName = item.name ?? baseName;
    const enchantments = item.enchantments ?? [];
    const storedEnchantments = item.stored_enchantments ?? [];
    const lore = item.lore ?? [];
    const potionEffects = item.potion_effects ?? [];
    const containerItems = (item.container ?? []).filter((entry): entry is Item => entry !== null);
    const bundleItems = item.bundle ?? [];
    const previewItems = isContainerItem(item) ? containerItems : isBundleItem(item) ? bundleItems : [];
    const hasContents = isContainerItem(item) || isBundleItem(item);
    const maxDamage = item.max_damage ?? null;

    return (
        <div className='mc:grid mc:min-w-40 mc:max-w-72 mc:gap-1 mc:text-left mc:text-xs mc:leading-snug'>
            <div className='mc:flex mc:items-baseline mc:justify-between mc:gap-3'>
                <span
                    className={`mc:font-semibold ${item.custom_name ? 'mc:italic' : ''} ${
                        item.enchanted ? 'mc:text-primary' : 'mc:text-popover-foreground'
                    }`}
                >
                    {displayName}
                </span>
                {item.count > 1 && <span className='mc:shrink-0 mc:font-mono mc:text-[0.7rem] mc:text-muted-foreground'>×{item.count}</span>}
            </div>

            {item.name && item.name !== baseName && (
                <p className='mc:text-[0.7rem] mc:text-muted-foreground'>{baseName}</p>
            )}

            {enchantments.length > 0 && (
                <ul className='mc:grid mc:gap-0.5'>
                    {enchantments.map((ench, index) => (
                        <li
                            key={`${ench.id}-${index}`}
                            className={isCurseEnchantment(ench.id) ? 'mc:text-destructive' : 'mc:text-popover-foreground/85'}
                        >
                            {enchantmentLabel(ench.id, ench.level)}
                        </li>
                    ))}
                </ul>
            )}

            {storedEnchantments.length > 0 && (
                <ul className='mc:grid mc:gap-0.5'>
                    {storedEnchantments.map((ench, index) => (
                        <li
                            key={`${ench.id}-${index}`}
                            className={isCurseEnchantment(ench.id) ? 'mc:text-destructive' : 'mc:text-popover-foreground/85'}
                        >
                            {enchantmentLabel(ench.id, ench.level)}
                        </li>
                    ))}
                </ul>
            )}

            {(item.potion || potionEffects.length > 0) && (
                <div className='mc:grid mc:gap-0.5 mc:text-popover-foreground/85'>
                    {item.potion && <p>{itemName(item.potion)}</p>}
                    {potionEffects.map((effect, index) => (
                        <p key={`${effect.id}-${index}`}>{potionEffectLabel(effect.id, effect.amplifier, effect.duration)}</p>
                    ))}
                </div>
            )}

            {item.trim && (
                <div className='mc:grid mc:gap-0.5 mc:text-muted-foreground'>
                    <p>Upgrade:</p>
                    <p className='mc:pl-2 mc:text-popover-foreground/85'>{itemName(item.trim.pattern)} Armor Trim</p>
                    <p className='mc:pl-2 mc:text-popover-foreground/85'>{itemName(item.trim.material)} Material</p>
                </div>
            )}

            {item.dyed_color && (
                <div className='mc:flex mc:items-center mc:gap-1.5 mc:text-muted-foreground'>
                    <span
                        className='mc:inline-block mc:h-2.5 mc:w-2.5 mc:rounded-xs mc:border mc:border-border'
                        style={{ backgroundColor: item.dyed_color }}
                    />
                    <span>Dyed {item.dyed_color.toUpperCase()}</span>
                </div>
            )}

            {item.unbreakable && <p className='mc:font-medium mc:text-primary'>Unbreakable</p>}

            {lore.length > 0 && (
                <div className='mc:grid mc:gap-0.5 mc:border-t mc:border-border/60 mc:pt-1 mc:italic mc:text-muted-foreground'>
                    {lore.map((line, index) => (
                        <p key={index} className={line === '' ? 'mc:h-2' : 'mc:break-words'}>
                            {line}
                        </p>
                    ))}
                </div>
            )}

            {hasContents && (
                <div className='mc:grid mc:gap-0.5 mc:border-t mc:border-border/60 mc:pt-1'>
                    {previewItems.length === 0 ? (
                        <p className='mc:italic mc:text-muted-foreground'>Empty</p>
                    ) : (
                        <>
                            {previewItems.slice(0, 5).map((entry, index) => (
                                <p key={index} className='mc:flex mc:justify-between mc:gap-2 mc:text-popover-foreground/90'>
                                    <span className='mc:truncate'>{entry.name ?? itemName(entry.id)}</span>
                                    <span className='mc:shrink-0 mc:font-mono mc:text-muted-foreground'>×{entry.count}</span>
                                </p>
                            ))}
                            {previewItems.length > 5 && (
                                <p className='mc:italic mc:text-muted-foreground'>and {previewItems.length - 5} more...</p>
                            )}
                        </>
                    )}
                    <p className='mc:pt-0.5 mc:text-[0.68rem] mc:text-primary'>Click to inspect</p>
                </div>
            )}

            {item.damage > 0 && (
                <p className='mc:text-muted-foreground'>
                    {maxDamage !== null
                        ? `Durability: ${Math.max(0, maxDamage - item.damage)} / ${maxDamage}`
                        : `Damage: ${item.damage}`}
                </p>
            )}

            <p className='mc:font-mono mc:text-[0.65rem] mc:text-muted-foreground/80'>{item.id}</p>
        </div>
    );
}
