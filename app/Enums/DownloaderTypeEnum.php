<?php

namespace App\Enums;

class DownloaderTypeEnum extends Enum
{
    public const GOPEED = 'Gopeed';

    public const ARIA2 = 'Aria2';

    public const JDOWNLOADER = 'JDownloader';

    public const GUZZLE = 'Guzzle';

    public const CURLFILEDOWNLOADER = 'CurlFileDownloader';

    public const TEST = 'Test';

    public const ALL = [
        self::TEST,
        self::GOPEED,
        self::ARIA2,
        self::JDOWNLOADER,
        self::GUZZLE,
        self::CURLFILEDOWNLOADER
    ];
}
