<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\DhlParcel')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\DhlParcel\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\DhlParcel\Exceptions')
    ->toExtend('Beziworld\DhlParcel\Exceptions\DhlParcelException')
    ->ignoring('Beziworld\DhlParcel\Exceptions\DhlParcelException');
