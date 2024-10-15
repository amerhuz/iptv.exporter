<?php

namespace App\Enums;

class IptvTypeEnum extends Enum
{
    public const LIVE = 'live';

    public const SERIES = 'series';

    public const MOVIE = 'movie';

    public const ALL = [
        self::LIVE,
        self::SERIES,
        self::MOVIE,
    ];

    public const MOVIES_SERIES = [
        self::SERIES,
        self::MOVIE,
    ];
}
