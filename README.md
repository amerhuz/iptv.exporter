# IPTV Exporter

An interactive Laravel console tool that searches an Xtream Codes–style IPTV provider's movie and series catalogue and sends the chosen titles to a download manager (Gopeed, Aria2, JDownloader) or downloads them directly.

Files are named so that media servers like Jellyfin, Emby and Plex can match them automatically (`title.[tmdbid-123]`, `S01E02`, and so on).

## Requirements

- PHP 8.2+ and Composer
- An IPTV subscription that offers the Xtream Codes `player_api.php` API
- At least one download backend (optional, see [Downloaders](#downloaders))

## Installation

```bash
git clone <repo-url> iptv.exporter
cd iptv.exporter
composer install
cp .env.example .env
php artisan key:generate
```

## Configuration

Set these in `.env`. All the settings are listed in [config/services.php](config/services.php).

### IPTV provider (required)

| Variable        | Description                                   |
| --------------- | --------------------------------------------- |
| `IPTV_BASE_URL` | Provider URL including port, e.g. `http://example.com:80` |
| `IPTV_USERNAME` | Your IPTV username                            |
| `IPTV_PASSWORD` | Your IPTV password                            |

### Gopeed

| Variable              | Default                      |
| --------------------- | ---------------------------- |
| `GOPEED_BASE_URL`     | `http://casaos.local:9999`   |
| `GOPEED_API_KEY`      | –                            |
| `GOPEED_DEFAULT_PATH` | `/app/Downloads/`            |

### Aria2

| Variable             | Default                     |
| -------------------- | --------------------------- |
| `ARIA2_BASE_URL`     | `http://casaos.local:6800`  |
| `ARIA2_TOKEN`        | RPC secret (`--rpc-secret`) |
| `ARIA2_DEFAULT_PATH` | `/`                         |

### JDownloader (via MyJDownloader)

| Variable                | Default                       |
| ----------------------- | ----------------------------- |
| `JDOWNLOADER_BASE_URL`  | `http://api.jdownloader.org`  |
| `JDOWNLOADER_APP_KEY`   | `MYJDAPI_php`                 |
| `JDOWNLOADER_USE_HTTPS` | `false`                       |
| `JDOWNLOADER_EMAIL`     | MyJDownloader account email   |
| `JDOWNLOADER_PASSWORD`  | MyJDownloader account password|
| `JDOWNLOADER_DEVICE`    | Device name in MyJDownloader  |

## Usage

### 1. Download the catalogue

```bash
php artisan iptv:assets
```

This fetches the provider's movie and/or series lists and saves them as `storage/app/private/json/movies.json` and `series.json`. These local files are what you search against. Run it again whenever you want to pick up new titles.

### 2. Search and export

```bash
php artisan iptv:export
```

The command walks you through:

1. **Type**: Series or Movie.
2. **Search**: type part of a title and pick from the live-filtered list. If the catalogue file doesn't exist yet, you're offered to run `iptv:assets`.
3. **Folder name**: defaults to the provider's title. You can edit it.
4. **Downloader**: choose one of the backends below.
5. **Series only**: download every season, or pick specific seasons and then specific episodes.

Each queued item prints its URL, target path and package name.

## Downloaders

| Option               | How it works                                                              |
| -------------------- | ------------------------------------------------------------------------- |
| `Test`               | Dry run: prints the URL and paths without downloading anything             |
| `Gopeed`             | Creates a task through the Gopeed REST API                                |
| `Aria2`              | Calls `aria2.addUri` over JSON-RPC (`<ARIA2_BASE_URL>/jsonrpc`)           |
| `JDownloader`        | Adds links to a MyJDownloader device                                      |
| `Guzzle`             | Downloads directly into `storage/` (blocks until done)                    |
| `CurlFileDownloader` | Downloads directly into `storage/` with cURL (blocks until done)          |

Pick `Test` first to check the generated paths.

## Output layout

Movies:

```
movies/
└── the.matrix.[tmdbid-603]/
    └── the.matrix.mkv
```

Series:

```
series/
└── breaking.bad.[tmdbid-1396]/
    └── breaking.bad.s01/
        ├── breaking.bad.S01E01.mkv
        └── breaking.bad.S01E02.mkv
```

Paths are relative to the downloader's base path (`GOPEED_DEFAULT_PATH`, `ARIA2_DEFAULT_PATH`, the JDownloader download folder, or `storage/` for direct downloads).

## Docker

A multi-stage [Dockerfile](Dockerfile) builds a PHP 8.3 FPM + Nginx image. [docker-compose.yml](docker-compose.yml) runs it on port `8001` and passes in the IPTV and downloader variables.

```bash
docker build -t iptv-exporter:v0.0.4 .
docker compose up -d
docker exec -it laravelapp php artisan iptv:export
```

PHP settings for the container (1 GB memory limit, 600 s execution time) are in [deploy/php.ini](deploy/php.ini).

## Project structure

```
app/
├── Console/Commands/
│   ├── IptvAssets.php       # iptv:assets: fetch catalogue JSON
│   └── IptvExport.php       # iptv:export: search and send to a downloader
├── Enums/                   # IptvTypeEnum, DownloaderTypeEnum
├── Services/
│   ├── IptvService.php      # Xtream Codes API client
│   ├── GopeedService.php
│   ├── Aria2Service.php
│   ├── JDownloaderService.php
│   ├── GuzzleService.php
│   └── CurlFileDownloaderService.php
└── Botman/                  # Experimental chat bot conversation (routes disabled)
```

## Experimental: BotMan chat

`app/Botman` and `BotManController` hold an early BotMan web/Telegram conversation for the same flow. Its routes are commented out in [routes/web.php](routes/web.php), and the Telegram token in [config/botman/telegram.php](config/botman/telegram.php) is a placeholder.

## License

MIT
