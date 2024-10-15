<?php

namespace App\Enums;

class DownloaderTypeEnum extends Enum
{
    public const GOPEED = 'Gopeed';

    public const JDOWNLOADER = 'JDownloader';

    public const GUZZLE = 'Guzzle';

    public const CURLFILEDOWNLOADER = 'CurlFileDownloader';

    public const ALL = [
        self::GOPEED,
        self::JDOWNLOADER,
        self::GUZZLE,
        self::CURLFILEDOWNLOADER
    ];
}
