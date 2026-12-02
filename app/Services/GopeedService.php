<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GopeedService
{
    public function createTask($url, $file_name, $path = "")
    {
        $data = [
            "req" => [
                "url" => $url,
            ],
            "opts" => [
                "name" => $file_name,
                "path" => config('services.gopeed.default_path') . $path,
                "extra" => [
                    "connections" => 1
                ],
            ]
        ];

        $response = Http::post(
            config('services.gopeed.base_url').'/api/v1/tasks',
            $data
        );

        Log::info($response);

        return ($response->status() == 200) ? true : false;
    }
}
