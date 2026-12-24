<?php

declare(strict_types=1);

namespace Minecraft\Support;

final class ItemIcons
{
    /** @var list<string> */
    public const array DEFAULTS = [
        'https://mc.nerothe.com/img/1.21.11/minecraft_{name}.png',
        'https://assets.mcasset.cloud/latest/assets/minecraft/textures/item/{name}.png',
        'https://assets.mcasset.cloud/latest/assets/minecraft/textures/block/{name}.png',
    ];

    public const string URL_PATTERN = '#^https?://[^\s/]+(?:/[^\s]*)?$#i';

    /** @var list<string> */
    public const array RULES = ['required', 'string', 'max:255', 'regex:'.self::URL_PATTERN];
}
