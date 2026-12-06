# CLAUDE.md

Guidance for Claude Code when working in this repository. User-facing setup and usage docs live in [README.md](README.md); keep that file in sync when behaviour or env vars change.

## What this is

A Laravel 12 (PHP 8.2+) tool with a mobile-friendly web UI and console commands. It searches an Xtream Codes–style IPTV provider's movie/series catalogue and hands the chosen files to a download manager, naming them so Jellyfin/Emby/Plex can match them (`title.[tmdbid-123]`, `S01E02`). There is no queue and no MySQL: the only database is a rebuildable SQLite search index (connection `catalogue`). The skeleton's users/cache/jobs migrations are unused.

## Commands

```bash
composer install
php artisan iptv:assets      # fetch catalogue + categories -> storage/app/private/json/, then rebuild the index (--all: no prompts)
php artisan iptv:index       # rebuild storage/app/private/catalogue.sqlite from the JSON (~2 s)
php artisan iptv:genres      # movie genres from TMDB into storage/app/private/tmdb.sqlite, then re-index (--limit=N; ~20 movies/s, resumable)
php artisan iptv:export      # interactive search + send to a downloader
npm install && npm run build # web UI assets (Tailwind 4 + Alpine via Vite)
php artisan docker:compose-env [--check]  # regenerate docker-compose.yml env from .env.example
./vendor/bin/pint            # code style (Laravel Pint, default preset)
php artisan test             # PHPUnit 11: tests/Unit (naming, normalization) + tests/Feature/WebUiTest (fixtures in tests/Fixtures, temp index, Http::fake)
```

`iptv:export` is interactive (`laravel/prompts`), so it can't be run non-interactively for verification. Use the `Test` downloader for a dry run that only prints URL/path/package; in the web UI `Test` is the last downloader option and `POST /download` with `downloader=Test` returns the paths.

## Architecture

- [app/Services/ExportService.php](app/Services/ExportService.php): **all naming and downloader dispatch**, shared by the console and the web UI. `movieJob()`, `episodeJobs($details, $folder, $seasons, $episode_ids)`, `send($downloader, $job)` (switches on `DownloaderTypeEnum`; returns the url/path/package the console prints), `targetPath()` for previews. Change naming here only.
- [app/Console/Commands/IptvAssets.php](app/Console/Commands/IptvAssets.php): downloads the VOD/series lists and categories via `IptvService`, writes them with `Storage::put('json/…')` (local disk root is `storage/app/private`), then runs `CatalogueIndexer`. Reports progress through `App\Support\RefreshStatus` (`storage/app/private/refresh-status.json`).
- [app/Services/CatalogueIndexer.php](app/Services/CatalogueIndexer.php): builds the SQLite index (`titles`, `categories`, `category_title`, `meta`) into a temp file and renames it into place, so the UI keeps working during a rebuild. It creates its own schema; there are no migrations for it. [app/Services/Catalogue.php](app/Services/Catalogue.php) queries it.
- [app/Support/TitleName.php](app/Support/TitleName.php): provider prefixes (`AR-EG:`, `4K-AR:`, `FR:`), `hasArabic()`, and `normalize()` (search key: folds Arabic diacritics/tatweel/أإآ/ة/ى and Latin accents). The JS `normalize()` in resources/js/app.js mirrors it.
- Web UI: [routes/web.php](routes/web.php) → `CatalogueController` (home, search, `/movies` `/series` category rows, category grid, detail pages), `DownloadController` (`POST /download/preview` and `POST /download`), `RefreshController` (starts `iptv:assets --all` / `iptv:index` as a detached `nohup` process; there's no queue), `AuthController` + `RequireWebPassword` (single `WEB_PASSWORD`, open when empty). `TitleDetails` loads IPTV details (cached 10 min), TMDB data and folder-name suggestions. Views: Blade in resources/views, Alpine components in resources/js/app.js. Download buttons dispatch `open-download` with `{type, id, scope: movie|series|season|episode|selection, season?, episode_id?, episode_ids?}`. The series page uses the `seriesPicker` Alpine component (tick seasons/episodes, long-press or Shift+click range) and sends `scope: selection` with `episode_ids`. Posters and person pages have no download button. `seriesPicker` and `jellyfinMovie` run the Jellyfin check from `init()`, and Download waits for it. When Jellyfin has the title, the dispatch carries `jellyfin: {folder, title, root, root_known, season_dirs, path}` from `JellyfinController` (`JellyfinService::location()` + `seasonDirs()`). `DownloadController::locked()` then ignores the client's `folder_title`/`root` (`exclude_with:jellyfin`), uses `new ExportService($type, $root, $folder, $season_dirs)`, and returns `locked` for the panel's read-only card. Folder names are checked by `safeFolder()` (no separators or `..`); the Arabic-name rule doesn't apply to a locked folder. If Jellyfin's parent folder isn't a download root, the default root is used and `jellyfin_hint` says so.
- Genres: `App\Support\Genres` folds the provider's multilingual series genres to English (`split()`, `canonical()`, `slug()`). Movie genres come from TMDB via `iptv:genres` ([app/Console/Commands/IptvGenres.php](app/Console/Commands/IptvGenres.php), `Http::pool` batches of 20 with a 0.5 s floor, retries 429s with backoff and stops after 10 fully failed batches in a row; a shutdown handler and `RefreshStatus::STALE_AFTER_LAST_STEP` (120 s) turn a crashed or killed run into a `failed` status instead of a frozen one). They are stored by `TmdbGenres` in the separate **persistent** `tmdb` connection (storage/app/private/tmdb.sqlite), which is never rebuilt. `iptv:assets` runs it as its last step, after the new index is live. `CatalogueIndexer` writes `genres`/`genre_title` per type (movie Drama ≠ series Drama) and reads movie genres from tmdb.sqlite; routes `/movies/genre/{slug}`, `/series/genre/{slug}` reuse the category view.
- People: `PersonController` `/person/{tmdbId}` merges TMDB `combined_credits` (cast + crew job Director) into works, and `Catalogue::copiesByTmdb()` attaches every catalogue copy, with categories and badges, for the options sheet. `/people?name=` searches the series-only normalized `titles.people` column (provider cast + director) for names without a TMDB id. `TitleDetails` cast entries carry the TMDB person `id`; `director`/`director_id` come from TMDB (crew Director, or `created_by` for TV) when available.
- PWA: [public/manifest.webmanifest](public/manifest.webmanifest), [public/sw.js](public/sw.js), [public/offline.html](public/offline.html) and the icons in public/icons/ (drawn from [public/icons/icon.svg](public/icons/icon.svg); the picker is [resources/mockup/icons.html](resources/mockup/icons.html)). The service worker caches only `/build/assets/`, `/icons/` and the offline page. It must never cache pages, API responses or POSTs. Bump `VERSION` in sw.js when offline.html or the icons change. The phone layout (bottom tab bar in `partials/tab-bar.blade.php`, slim header) applies only below `sm`, and tablets keep the desktop layout. login.blade.php also loads app.js so the service worker registers before login.
- `type` on `/movie/{id}`, `/series/{id}` and the category routes is a route **default**. Laravel passes route values to controllers by position, so read it with `$request->route('type')`; don't add it as a method parameter.
- Folder names containing Arabic letters are refused (`DownloadController::validateTarget` and the panel). The default folder is the first non-Arabic of provider `info.name` / TMDB English title / catalogue name.
- [resources/mockup/](resources/mockup/): the static UI mockup the web UI was built from (its `sample-data.js` is generated and gitignored).
- [app/Console/Commands/IptvExport.php](app/Console/Commands/IptvExport.php): the interactive console flow:
  1. Pick type (`series` / `movie`), load the matching JSON file (offers to run `iptv:assets` if it's missing).
  2. Live substring search on `name`; the key is `series_id` for series and `stream_id` for movies.
  3. Fetch details (`get_series_info` / `get_vod_info`), ask for a folder title, pick a downloader.
  4. Series: optionally narrow to seasons, then episodes; jobs come from `ExportService` and are sent one by one.
  - Naming helpers (in `ExportService`): `toLowerWithSpaces()` (spaces → dots, lowercased), `getMoviePackage`, `getSeriesPath`, `getEpisodePackage`, `getFileUrl`.
  - Stream URL format: `{IPTV_BASE_URL}/{movie|series}/{username}/{password}/{id}.{ext}`.
- [app/Services/](app/Services/): one class per backend, each instantiated with `new` (no container bindings or interfaces):
  - `IptvService`: Xtream Codes `player_api.php` client (`Http` facade; list calls have a 300 s timeout; `throwUnlessStatus(200)`).
  - `TmdbService`: optional themoviedb.org client (`TMDB_API_KEY`, v3 key or v4 token), cached a week; no-op without a key.
  - `JellyfinService`: optional Jellyfin client (`JELLYFIN_BASE_URL`, `JELLYFIN_API_KEY`; header `Authorization: MediaBrowser Token="…"`). `findItem()` matches TMDB id → `[tmdbid-N]` in Path → `nameKey()`; the item list is cached 60 s, episodes never. `JellyfinController` (`POST /jellyfin/check`) maps Jellyfin's `season:episode` keys to provider episode ids and always answers 200 with `error` on failure.
  - `GopeedService::createTask`: Gopeed REST `POST /api/v1/tasks`. Every task gets `req.labels` = `GopeedService::LABELS` (`app=iptv-exporter`) plus `type`. `listTasks()` (`GET /api/v1/tasks`) returns only tasks with that label. Both send `GOPEED_API_KEY` as `X-Api-Token` when set. `DownloadsController` serves `/downloads` (page, Alpine `downloadsPage`) and `/downloads/data` (trimmed tasks + counts; 502 with `message` when Gopeed fails). The header button (`gopeedBadge`) polls the data every 30 s off the page. Test fixture: `tests/Fixtures/Gopeed.php`.
  - `Aria2Service::createTask`: JSON-RPC `aria2.addUri` at `/jsonrpc`. `createTaskNew` is a cleaner, currently unused rewrite.
  - `JDownloaderService`: vendored MyJDownloader API client (encrypted calls). It logs in inside the constructor, so constructing it makes network calls (`ExportService` reuses one instance per run). `addLinks($links, $package, $path, $auto_start)`.
  - `GuzzleService` / `CurlFileDownloaderService`: blocking direct downloads to `storage_path($path . $file_name)`.
- [app/Enums/](app/Enums/): class-constant "enums" (not native PHP enums) extending an empty abstract `Enum`. `DownloaderTypeEnum::ALL` drives the downloader menus (console and web), so add new backends there and in the `ExportService::send()` switch.
- [config/services.php](config/services.php): every `IPTV_*`, `GOPEED_*`, `ARIA2_*`, `JDOWNLOADER_*`, `WEB_PASSWORD`, `DEFAULT_DOWNLOADER`, `DOWNLOAD_FOLDERS`, `TMDB_API_KEY` setting. When adding one, also add it to [.env.example](.env.example) with a `#` description comment directly above it, and update the README tables. Do **not** hand-edit the generated blocks in [docker-compose.yml](docker-compose.yml): run `php artisan docker:compose-env` ([app/Console/Commands/DockerComposeEnv.php](app/Console/Commands/DockerComposeEnv.php)) instead, which rewrites the text between the `# >>> generated:env` / `generated:envs` markers. The pre-commit hook in `.githooks/` does this automatically (`composer install` sets `core.hooksPath`).
- `.env.example` deliberately holds only variables the app uses; Laravel's file-based defaults cover cache, session and so on. Everything in it becomes a ZimaOS/CasaOS "Variable".
- `app/Botman/`, `BotManController`, `config/botman/`: experimental chat-bot version of the flow. Its routes are commented out in [routes/web.php](routes/web.php), and the conversation is mostly placeholder code.

## Path conventions

- Movies: path `movies`, package `title.[tmdbid-N]`, file `title.ext`. Gopeed/Aria2 receive `movies/<package>` as the directory.
- Series: path `series/title.[tmdbid-N]/title.sNN/` (trailing slash), package and file `title.SNNEMM[.ext]`.
- `DOWNLOAD_FOLDERS` (`config('services.downloads.folders')`, parsed by `ExportService::folders()`) lists optional extra roots. `new ExportService($type, $root)` with a root swaps `movies`/`series` for it: `kids/title.[tmdbid-N]/…` for both types (one mixed folder). `null` = `defaultRoot()`. Web sends `root` in preview/store; the CLI asks only when the list isn't empty.
- TMDB id comes from `info.tmdb` (series) or `info.tmdb_id` (movies) and defaults to `0`.

## Known quirks (don't "fix" silently; mention them if relevant)

- `IptvService::getMovieList/getSeriesList` with a `$category_id` rebuild params from `$this->params`, which drops `action`. Unused today because no caller passes a category.
- `Aria2Service::createTask` sends the key `"jsonrcp"` (typo); aria2 tolerates it.
- `GuzzleService::downloadAsync` returns nothing, so `outputStatus` always reports success for it.
- For movies with Guzzle/Curl, `storage_path('movies' . $file)` has no separator between path and filename.
- Catalogue JSON files can be large (~65 MB for ~87k titles); [deploy/php.ini](deploy/php.ini) sets `memory_limit=1024M` and `max_execution_time=600` for the container. The indexer peaks around 300 MB.

## Deployment

A multi-stage [Dockerfile](Dockerfile) builds PHP 8.3 FPM + Nginx (alpine), running `npm run build` for the web assets, with [deploy/nginx.conf](deploy/nginx.conf), [deploy/php.ini](deploy/php.ini) and [deploy/entrypoint.sh](deploy/entrypoint.sh). The entrypoint creates and chowns the storage bind mounts and generates `APP_KEY` if it's empty. [docker-compose.yml](docker-compose.yml) is written to be imported into ZimaOS/CasaOS: it uses literal env values (no `${VAR}` interpolation, because the device has no host `.env`), `x-casaos` metadata, and bind mounts under `/DATA/AppData/iptv-exporter/`. The web UI is on port 8001; console usage: `docker exec -it laravelapp php artisan iptv:export`.

- Config is read from container env vars at runtime. **Never add `config:cache`** to the image, because it would freeze env at build time.
- Target devices (ZimaBoard) are x86_64: build with `--platform linux/amd64` on Apple Silicon.

## Conventions

- Code style: snake_case local variables, early `return $this->error(...)` for failures, `Log::info($response)` after downloader HTTP calls.
- Never commit `.env`. It holds real IPTV and downloader credentials.
