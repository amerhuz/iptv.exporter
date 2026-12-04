<?php

namespace App\Http\Controllers;

use App\Enums\IptvTypeEnum;
use App\Services\JellyfinService;
use App\Services\TitleDetails;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * "Check Jellyfin": is this title in the library, and which provider episodes are already there.
 * Always answers 200; problems come back in `error` so the page can show them without blocking downloads.
 */
class JellyfinController extends Controller
{
    public function check(Request $request, TitleDetails $details)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(IptvTypeEnum::MOVIE_SERIES)],
            'id' => ['required', 'integer', 'min:1'],
        ]);
        $jellyfin = new JellyfinService;
        if (! $jellyfin->configured()) {
            return response()->json(['message' => 'Jellyfin is not configured.'], 404);
        }

        $answer = ['found' => false, 'name' => null, 'matched_by' => null, 'folder' => null, 'in_library' => [], 'error' => null];
        try {
            $is_series = $data['type'] === IptvTypeEnum::SERIES;
            $title = $details->load($data['type'], (int) $data['id']);
            $names = array_filter([$details->defaultFolder($title), $title['english_name'], $title['provider_name'], $title['title']]);
            $item = $jellyfin->findItem($is_series ? 'Series' : 'Movie', (int) $title['tmdb_id'], $names);
            if (! $item) {
                return response()->json($answer);
            }

            $answer = [
                'found' => true,
                'name' => $item['name'],
                'matched_by' => $item['matched_by'],
                'folder' => JellyfinService::folderTitle($is_series ? 'Series' : 'Movie', $item['path'], (int) $title['tmdb_id']),
            ] + $answer;
            if ($is_series) {
                $have = $jellyfin->episodes($item['id']);
                foreach ($title['seasons'] as $season) {
                    foreach ($season['episodes'] as $episode) {
                        if (isset($have[$season['number'].':'.$episode['number']])) {
                            $answer['in_library'][] = $episode['id'];
                        }
                    }
                }
            }
        } catch (RequestException $e) {
            Log::warning('Jellyfin check: '.$e->getMessage());
            $answer['error'] = in_array($e->response->status(), [401, 403], true)
                ? 'Jellyfin refused the API key (check JELLYFIN_API_KEY).'
                : "Jellyfin answered HTTP {$e->response->status()}.";
        } catch (\Throwable $e) {
            Log::warning('Jellyfin check: '.$e->getMessage());
            $answer['error'] = 'Could not reach Jellyfin (check JELLYFIN_BASE_URL).';
        }

        return response()->json($answer);
    }
}
