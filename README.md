# IPTV Exporter

A Laravel app that searches an Xtream Codes–style IPTV provider's movie and series catalogue and sends the chosen titles to a download manager (Gopeed, Aria2, JDownloader) or downloads them directly. Use it from a mobile-friendly web page or from the console.

Files are named so that media servers like Jellyfin, Emby and Plex can match them automatically (`title.[tmdbid-123]`, `S01E02`, and so on).

## Requirements

- PHP 8.2+ (with `pdo_sqlite`) and Composer
- Node.js 20+ to build the web UI assets (`npm install && npm run build`)
- An IPTV subscription that offers the Xtream Codes `player_api.php` API
- At least one download backend (optional, see [Downloaders](#downloaders))

## Installation

```bash
git clone <repo-url> iptv.exporter
cd iptv.exporter
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
```

## Configuration

Set these in `.env` locally, or as container environment variables in Docker (ZimaOS/CasaOS "Variables"). [.env.example](.env.example) is the single list of supported variables, and [config/services.php](config/services.php) reads them.

### IPTV provider (required)

| Variable        | Description                                   |
| --------------- | --------------------------------------------- |
| `IPTV_BASE_URL` | Provider URL including port, e.g. `http://example.com:80` |
| `IPTV_USERNAME` | Your IPTV username                            |
| `IPTV_PASSWORD` | Your IPTV password                            |

### Web UI

| Variable             | Default  | Description |
| -------------------- | -------- | ----------- |
| `WEB_PASSWORD`       | –        | Password for the web UI. Leave empty for no login page (only on a trusted network). |
| `DEFAULT_DOWNLOADER` | `Gopeed` | Downloader preselected in the download panel. |
| `DOWNLOAD_FOLDERS`   | –        | Extra download folders to choose from, comma-separated, e.g. `kids,family` (see [Output layout](#output-layout)). Empty = only `movies/` and `series/`. |
| `TMDB_API_KEY`       | –        | Optional [themoviedb.org](https://www.themoviedb.org/settings/api) API key (v3 key or v4 read access token). Adds English titles (useful for Arabic-only titles), cast photos and backdrops. |
| `JELLYFIN_BASE_URL`  | –        | Optional Jellyfin server URL, e.g. `http://192.168.1.10:8096`. Adds **Check Jellyfin** (see below). |
| `JELLYFIN_API_KEY`   | –        | Jellyfin API key: Jellyfin Dashboard → API Keys → +. |

### Gopeed

| Variable              | Default                      |
| --------------------- | ---------------------------- |
| `GOPEED_BASE_URL`     | `http://casaos.local:9999`   |
| `GOPEED_API_KEY`      | –                            |
| `GOPEED_DEFAULT_PATH` | `/app/Downloads/`            |

`GOPEED_API_KEY` is sent as Gopeed's `X-Api-Token` header. Set it if Gopeed has an API token configured.

### Aria2

| Variable             | Default                     |
| -------------------- | --------------------------- |
| `ARIA2_BASE_URL`     | `http://casaos.local:6800`  |
| `ARIA2_TOKEN`        | RPC secret (`--rpc-secret`) |
| `ARIA2_DEFAULT_PATH` | `/Downloads`                |

### JDownloader (via MyJDownloader)

| Variable                | Default                       |
| ----------------------- | ----------------------------- |
| `JDOWNLOADER_BASE_URL`  | `http://api.jdownloader.org`  |
| `JDOWNLOADER_APP_KEY`   | `MYJDAPI_php`                 |
| `JDOWNLOADER_USE_HTTPS` | `false`                       |
| `JDOWNLOADER_EMAIL`     | MyJDownloader account email   |
| `JDOWNLOADER_PASSWORD`  | MyJDownloader account password|
| `JDOWNLOADER_DEVICE`    | Device name in MyJDownloader  |

## Web UI

Open the app in a browser (`http://<device-ip>:8001` in Docker, or `php artisan serve` locally).

- **Home** shows the 10 latest movies and series. Search accepts English or Arabic and ignores Arabic diacritics and أ/إ/آ variants.
- **Movies / Series** list every provider category as a row of posters. Filter the categories, or tap **See all** for a category's full list.
- **Detail pages** show the plot, cast, trailer and, for series, each season with its episodes.
- **Series pages** work by selection: tick everything (the box next to **Seasons**), whole seasons, or single episodes (tap the row). To tick a range, long-press the first episode and tap the last; on a computer, Shift+click works too. The bar at the bottom shows what is selected (`S01 E05–E09 · S02 all`) and has the one **Download** button.
- **Download buttons** are on movie pages and in the series bottom bar. Posters and the actor/director pages only open the title, so every download goes through the detail page and its Jellyfin check. Each button opens a check panel first:
  - edit the folder/file name, or pick a suggestion (provider name, TMDB English title, catalogue name);
  - see exactly which files will be created;
  - pick the downloader (`Test` is a dry run).
  
  **Names with Arabic letters are refused**, both in the panel and on the server.
- **Jellyfin check** (when `JELLYFIN_*` is set) runs automatically when a movie or series page opens; **Check again** repeats it. It asks your Jellyfin server what it already has:
  - on a series it replaces the selection with only the **missing** episodes and marks the rest "In library", so a running series is one tap away from downloading just the new episodes;
  - on a movie it says whether the movie is already in the library;
  - if the title is in Jellyfin, the download panel **locks** the target to Jellyfin's own folder, whatever its name (`kids/Mais (2020)/`). The top folder (`kids`, `series`, … from `DOWNLOAD_FOLDERS`) is taken from where Jellyfin has it. Seasons Jellyfin already has keep their season folder (`Season 1`, `mais.s01`, or none); new seasons get this app's naming (`mais.s02`). New files are named `mais.S01E05.mkv`. If Jellyfin's copy sits in a folder that isn't a download folder (e.g. `tv/`), the files go to the default `series/` or `movies/` with the same folder name, and the panel says so.

  The series or movie is matched by its TMDB id, then by the `[tmdbid-N]` folder name this app creates, then by title. Episodes still downloading, or not yet scanned by Jellyfin, show as missing; run **Scan library** in Jellyfin first. If Jellyfin can't be reached, you get a warning and nothing changes.
- **Genres:** Movies and Series each have a row of genre chips, kept separate for each type: movie "Drama" and series "Drama" are different pages.
  - Series genres come from the provider and are merged across languages ("Drame", "Dramma" and "драма" all count as Drama).
  - Movie genres come from TMDB (`TMDB_API_KEY` required). They are fetched in the background at the end of each refresh and stored in `storage/app/private/tmdb.sqlite`. The first run takes about 30 minutes for ~34k movies; later runs only fetch new movies. If it stops (TMDB outage, container restart), the refresh shows why; press Refresh again, or run `php artisan iptv:genres` (in Docker: `docker exec -u www-data laravelapp php artisan iptv:genres`), and it continues where it stopped.
- **Actor and director pages:** tap a cast member or the director on a detail page.
  - With TMDB, the page shows the person's whole filmography. Works in your catalogue are marked "Available · N options"; the others are dimmed.
  - Tapping an available work lists every copy the provider has (badges such as `AR-SUBS`, `4K-AR`, `FR`, `4K`, `HDR`), each with Open.
  - Names without a TMDB profile (common for Arabic series) list the series whose cast or director mentions the name.
- **Downloads** (the Gopeed logo, top right) lists what this app sent to Gopeed, in three tabs: **Active** (downloading, queued, paused), **Completed** and **Failed**. Series episodes are grouped under their show folder. It's view-only: pause, retry and delete in Gopeed. The badge counts files that aren't finished yet: downloading, queued or paused. Tasks are recognised by the Gopeed label `app=iptv-exporter`, which this app adds to every task it creates. Downloads sent before this feature, or added in Gopeed by hand, don't appear. The button only shows when `GOPEED_BASE_URL` is set.
- **Refresh catalogue** (top right) downloads the movie and series lists again in the background and rebuilds the search index. Progress shows under the header.

The search uses a SQLite index at `storage/app/private/catalogue.sqlite`, built from the JSON files. `php artisan iptv:index` rebuilds it from the existing JSON without downloading anything.

On phones (narrower than 640 px) the UI switches to an app layout with a bottom tab bar (Home, Movies, Series, Search). Tablets and desktops keep the normal layout. When the password is set, a login lasts 30 days (`SESSION_LIFETIME`, in minutes).

### Install on Android

The web UI is an installable app (PWA): it gets its own icon, opens without the browser bars, and shows an "offline" page when the server is unreachable. Chrome only installs apps from HTTPS or localhost, so on a home network over plain `http://<device-ip>:8001` you need one setting on the phone first:

1. In Chrome on the phone, open `chrome://flags/#unsafely-treat-insecure-origin-as-secure`.
2. Enter `http://<device-ip>:8001` in the box, set the flag to **Enabled**, and tap **Relaunch**.
3. Open `http://<device-ip>:8001`, then tap **Install app** in the header, or use **⋮ → Add to Home screen → Install**.

The app then appears in the app drawer. Without the flag, "Add to Home screen" only creates a shortcut that opens in a Chrome tab.

**Alternative: Tailscale.** If the device and phone are on [Tailscale](https://tailscale.com), run `tailscale serve --bg 8001` on the device. It gives the app an `https://<device>.<tailnet>.ts.net` address that installs without the flag and also works away from home.

## Console usage

### 1. Download the catalogue

```bash
php artisan iptv:assets
```

This fetches the provider's movie and/or series lists and their categories into `storage/app/private/json/` (`movies.json`, `series.json`, `movie_categories.json`, `series_categories.json`), then rebuilds the web UI's search index. With `TMDB_API_KEY` set, it then fetches genres for movies it hasn't seen before (`iptv:genres`, see Web UI above). Run it again whenever you want to pick up new titles. `--all` fetches both without prompting.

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

If `DOWNLOAD_FOLDERS` is set (e.g. `kids,family`), the web download panel shows **Save to** and `iptv:export` asks *Download to which folder?*. The default is still `movies/` or `series/`. A chosen folder replaces that top level, and movies and series share it:

```
kids/
├── the.lion.king.[tmdbid-8587]/
│   └── the.lion.king.mkv
└── bluey.[tmdbid-82728]/
    └── bluey.s01/
        └── bluey.S01E01.mkv
```

The folders must already exist in, or be creatable by, the downloader's base path. This app can't see that folder, so it doesn't check.

Paths are relative to the downloader's base path (`GOPEED_DEFAULT_PATH`, `ARIA2_DEFAULT_PATH`, the JDownloader download folder, or `storage/` for direct downloads).

## Docker

A multi-stage [Dockerfile](Dockerfile) builds a PHP 8.3 FPM + Nginx image. All configuration comes from container environment variables at runtime: the image contains no `.env`, and `config:cache` is never run, so changing a variable only needs a container restart, not a rebuild.

ZimaBoard and most NAS boxes are x86_64, so build for `linux/amd64` (this matters if you build on an Apple Silicon Mac). Push the image somewhere the device can pull from, and set that name as `image:` in [docker-compose.yml](docker-compose.yml):

```bash
docker buildx build --platform linux/amd64,linux/arm64 \
  -t <registry>/iptv-exporter:latest --push .
```

Run it locally:

```bash
docker compose up -d
# then open http://localhost:8001 and press "Download catalogue", or use the console:
docker exec -it laravelapp php artisan iptv:assets
docker exec -it laravelapp php artisan iptv:export
```

- If `APP_KEY` is empty, [deploy/entrypoint.sh](deploy/entrypoint.sh) generates one when the container starts.
- The catalogue JSON, its search index (`storage/app/private`) and logs (`storage/logs`) are bind-mounted from `/DATA/AppData/iptv-exporter/`, so they survive updates.
- PHP settings (1 GB memory limit, 600 s execution time) are in [deploy/php.ini](deploy/php.ini).

### ZimaOS / CasaOS

1. In the App Store choose **+ → Install a customized app**, then import [docker-compose.yml](docker-compose.yml).
2. Fill in the **Variables** (IPTV credentials plus your downloader). Each one has a description.
3. Use your device's IP address for downloader URLs (e.g. `http://192.168.1.10:9999`). `casaos.local` often doesn't resolve inside containers.
4. Open `http://<device-ip>:8001`, set `WEB_PASSWORD` first if other people use your network, and press **Download catalogue**. The console commands still work over SSH (`docker exec -it laravelapp php artisan iptv:export`).

### Adding a new variable

The `environment:` and `x-casaos.envs` blocks in `docker-compose.yml` are generated from `.env.example`. Don't edit them by hand.

1. Add the key to `.env.example` with a one-line `#` comment directly above it. That comment becomes its description in ZimaOS.
2. Read it in [config/services.php](config/services.php).
3. Run `php artisan docker:compose-env`, or just commit: the pre-commit hook in [.githooks/](.githooks/) (enabled by `composer install`) regenerates and stages `docker-compose.yml`. `php artisan docker:compose-env --check` exits non-zero when the file is out of date.

## Project structure

```
app/
├── Console/Commands/
│   ├── IptvAssets.php       # iptv:assets: fetch catalogue JSON + categories, rebuild the index
│   ├── IptvIndex.php        # iptv:index: rebuild the search index from the JSON
│   ├── IptvGenres.php       # iptv:genres: movie genres from TMDB (resumable), then re-index
│   ├── DockerComposeEnv.php # docker:compose-env: sync docker-compose.yml from .env.example
│   └── IptvExport.php       # iptv:export: search and send to a downloader
├── Enums/                   # IptvTypeEnum, DownloaderTypeEnum
├── Http/Controllers/        # Web UI: catalogue pages, download panel, refresh, login
├── Support/                 # TitleName (prefixes, Arabic normalization), Genres (genre names -> English), RefreshStatus
├── Services/
│   ├── ExportService.php    # Naming + sending to downloaders (shared by web and console)
│   ├── CatalogueIndexer.php # Builds the SQLite search index from the JSON
│   ├── Catalogue.php        # Queries the search index
│   ├── TitleDetails.php     # IPTV details + TMDB for detail pages and name suggestions
│   ├── TmdbService.php      # Optional themoviedb.org client
│   ├── JellyfinService.php  # Optional Jellyfin client ("Check Jellyfin")
│   ├── TmdbGenres.php       # Persistent movie-genre store (tmdb.sqlite)
│   ├── IptvService.php      # Xtream Codes API client
│   ├── GopeedService.php
│   ├── Aria2Service.php
│   ├── JDownloaderService.php
│   ├── GuzzleService.php
│   └── CurlFileDownloaderService.php
└── Botman/                  # Experimental chat bot conversation (routes disabled)
public/
├── manifest.webmanifest     # PWA manifest (install as an app)
├── sw.js                    # Service worker: offline page + cached assets/icons
├── offline.html
└── icons/                   # App icons (icon.svg is the source)
```

## Experimental: BotMan chat

`app/Botman` and `BotManController` hold an early BotMan web/Telegram conversation for the same flow. Its routes are commented out in [routes/web.php](routes/web.php), and the Telegram token in [config/botman/telegram.php](config/botman/telegram.php) is a placeholder.

## License

MIT
