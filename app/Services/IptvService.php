<?php

namespace App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

class IptvService
{
    private $params;

    public function __construct()
    {
        $this->params = [
            'username' => config('services.iptv.username'),
            'password' => config('services.iptv.password'),
        ];
    }

    private function returnAPI($response)
    {
        //Log::info(json_encode($response->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response->throwUnlessStatus(200);
    }

    public function getMovieCategoriesList()
    {
        $params = Arr::add($this->params, 'action', 'get_vod_categories');

        $response = Http::get(
            config('services.iptv.base_url').'/player_api.php',
            $params
        );

        return $this->returnAPI($response);
    }

    public function getSeriesCategoriesList()
    {
        $params = Arr::add($this->params, 'action', 'get_series_categories');

        $response = Http::get(
            config('services.iptv.base_url').'/player_api.php',
            $params
        );

        return $this->returnAPI($response);
    }

    public function getMovieList($category_id = null)
    {
        $params = Arr::add($this->params, 'action', 'get_vod_streams');
        if (!is_null($category_id)) {
            $params = Arr::add($this->params, 'category_id', $category_id);
        }

        $response = Http::timeout(300)
            ->get(
                config('services.iptv.base_url').'/player_api.php',
                $params
            );

        return $this->returnAPI($response);
    }

    public function getSeriesList($category_id = null)
    {
        $params = Arr::add($this->params, 'action', 'get_series');
        if (!is_null($category_id)) {
            $params = Arr::add($this->params, 'category_id', $category_id);
        }

        $response = Http::timeout(300)
            ->get(
                config('services.iptv.base_url').'/player_api.php',
                $params
            );

        return $this->returnAPI($response);
    }

    public function getMovieDetails($movie_id)
    {
        $params = Arr::add($this->params, 'action', 'get_vod_info');
        $params = Arr::add($params, 'vod_id', $movie_id);

        $response = Http::get(
            config('services.iptv.base_url').'/player_api.php',
            $params
        );

        return $this->returnAPI($response);
    }

    public function getSeriesDetails($series_id)
    {
        $params = Arr::add($this->params, 'action', 'get_series_info');
        $params = Arr::add($params, 'series_id', $series_id);

        $response = Http::get(
            config('services.iptv.base_url').'/player_api.php',
            $params
        );

        return $this->returnAPI($response);
    }
}
