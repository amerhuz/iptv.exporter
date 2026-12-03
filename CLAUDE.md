# CLAUDE.md

Guidance for Claude Code when working in this repository. User-facing setup and usage docs live in [README.md](README.md); keep that file in sync when behaviour or env vars change.

## What this is

A Laravel 12 (PHP 8.2+) **console-only** tool. It searches an Xtream Codes–style IPTV provider's movie/series catalogue and hands the chosen files to a download manager, naming them so Jellyfin/Emby/Plex can match them (`title.[tmdbid-123]`, `S01E02`). There is no real web UI, no database usage, and no queue; the Laravel skeleton (users table, welcome view, Vite) is unused boilerplate.

## Commands

```bash
composer install
php artisan iptv:assets      # fetch catalogue -> storage/app/private/json/{movies,series}.json
php artisan iptv:export      # interactive search + send to a downloader
php artisan docker:compose-env [--check]  # regenerate docker-compose.yml env from .env.example
./vendor/bin/pint            # code style (Laravel Pint, default preset)
php artisan test             # PHPUnit 11; only the stock ExampleTests exist
```

Both artisan commands are interactive (`laravel/prompts`: `select`, `search`, `multiselect`, `spin`, `confirm`), so they can't be run non-interactively for verification. Use the `Test` downloader option for a dry run that only prints URL/path/package.

## Architecture

- [app/Console/Commands/IptvAssets.php](app/Console/Commands/IptvAssets.php): downloads the full VOD/series lists via `IptvService` and writes them with `Storage::put('json/…')` (local disk root is `storage/app/private`).
- [app/Console/Commands/IptvExport.php](app/Console/Commands/IptvExport.php): the main flow and where nearly all the logic lives:
  1. Pick type (`series` / `movie`), load the matching JSON file (offers to run `iptv:assets` if it's missing).
  2. Live substring search on `name`; the key is `series_id` for series and `stream_id` for movies.
  3. Fetch details (`get_series_info` / `get_vod_info`), ask for a folder title, pick a downloader.
  4. Series: optionally narrow to seasons, then episodes. Build URL, path, package and filename per item, then call `downloadFile()`, which switches on `DownloaderTypeEnum`.
  - Naming helpers: `toLowerWithSpaces()` (spaces → dots, lowercased), `getMoviePackage`, `getSeriesPath`, `getEpisodePackage`, `getFileUrl`.
  - Stream URL format: `{IPTV_BASE_URL}/{movie|series}/{username}/{password}/{id}.{ext}`.
- [app/Services/](app/Services/): one class per backend, each instantiated with `new` (no container bindings or interfaces):
  - `IptvService`: Xtream Codes `player_api.php` client (`Http` facade; list calls have a 300 s timeout; `throwUnlessStatus(200)`).
  - `GopeedService::createTask`: Gopeed REST `POST /api/v1/tasks`.
  - `Aria2Service::createTask`: JSON-RPC `aria2.addUri` at `/jsonrpc`. `createTaskNew` is a cleaner, currently unused rewrite.
  - `JDownloaderService`: vendored MyJDownloader API client (encrypted calls). It logs in inside the constructor, so constructing it makes network calls. `addLinks($links, $package, $path, $auto_start)`.
  - `GuzzleService` / `CurlFileDownloaderService`: blocking direct downloads to `storage_path($path . $file_name)`.
- [app/Enums/](app/Enums/): class-constant "enums" (not native PHP enums) extending an empty abstract `Enum`. `DownloaderTypeEnum::ALL` drives the downloader menu, so add new backends there and in the `downloadFile()` switch.
- [config/services.php](config/services.php): every `IPTV_*`, `GOPEED_*`, `ARIA2_*`, `JDOWNLOADER_*` setting. When adding one, also add it to [.env.example](.env.example) with a `#` description comment directly above it, and update the README tables. Do **not** hand-edit the generated blocks in [docker-compose.yml](docker-compose.yml): run `php artisan docker:compose-env` ([app/Console/Commands/DockerComposeEnv.php](app/Console/Commands/DockerComposeEnv.php)) instead, which rewrites the text between the `# >>> generated:env` / `generated:envs` markers. The pre-commit hook in `.githooks/` does this automatically (`composer install` sets `core.hooksPath`).
- `.env.example` deliberately holds only variables the app uses; Laravel's file-based defaults cover cache, session and so on. Everything in it becomes a ZimaOS/CasaOS "Variable".
- `app/Botman/`, `BotManController`, `config/botman/`: experimental chat-bot version of the flow. Its routes are commented out in [routes/web.php](routes/web.php), and the conversation is mostly placeholder code.

## Path conventions

- Movies: path `movies`, package `title.[tmdbid-N]`, file `title.ext`. Gopeed/Aria2 receive `movies/<package>` as the directory.
- Series: path `series/title.[tmdbid-N]/title.sNN/` (trailing slash), package and file `title.SNNEMM[.ext]`.
- TMDB id comes from `info.tmdb` (series) or `info.tmdb_id` (movies) and defaults to `0`.

## Known quirks (don't "fix" silently; mention them if relevant)

- `IptvService::getMovieList/getSeriesList` with a `$category_id` rebuild params from `$this->params`, which drops `action`. Unused today because no caller passes a category.
- `Aria2Service::createTask` sends the key `"jsonrcp"` (typo); aria2 tolerates it.
- `GuzzleService::downloadAsync` returns nothing, so `outputStatus` always reports success for it.
- For movies with Guzzle/Curl, `storage_path('movies' . $file)` has no separator between path and filename.
- Catalogue JSON files can be large; [deploy/php.ini](deploy/php.ini) sets `memory_limit=1024M` and `max_execution_time=600` for the container.

## Deployment

A multi-stage [Dockerfile](Dockerfile) builds PHP 8.3 FPM + Nginx (alpine) with [deploy/nginx.conf](deploy/nginx.conf), [deploy/php.ini](deploy/php.ini) and [deploy/entrypoint.sh](deploy/entrypoint.sh). The entrypoint creates and chowns the storage bind mounts and generates `APP_KEY` if it's empty. [docker-compose.yml](docker-compose.yml) is written to be imported into ZimaOS/CasaOS: it uses literal env values (no `${VAR}` interpolation, because the device has no host `.env`), `x-casaos` metadata, and bind mounts under `/DATA/AppData/iptv-exporter/`. Usage: `docker exec -it laravelapp php artisan iptv:export`.

- Config is read from container env vars at runtime. **Never add `config:cache`** to the image, because it would freeze env at build time.
- Target devices (ZimaBoard) are x86_64: build with `--platform linux/amd64` on Apple Silicon.

## Conventions

- Code style: snake_case local variables, early `return $this->error(...)` for failures, `Log::info($response)` after downloader HTTP calls.
- Never commit `.env`. It holds real IPTV and downloader credentials.
