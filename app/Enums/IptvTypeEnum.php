<?php

namespace App\Enums;

class IptvTypeEnum extends Enum
{
    public const LIVE = 'live';

    public const SERIES = 'series';

    public const MOVIE = 'movie';

    public const LIST = [
        self::LIVE,
        self::SERIES,
        self::MOVIE,
    ];
}
