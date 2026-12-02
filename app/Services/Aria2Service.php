<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Aria2Service
{
    public function createTask($url, $file_name, $path = "")
    {
        $data = [
            "jsonrcp" => "2.0",
            "id" => time(),
            "method" => "aria2.addUri",
            "params" => [
                "token:" . config('services.aria2.token'),
                [
                    $url
                ],
                [
                    'dir' => config('services.aria2.default_path') . '/' . $path,
                    "out" => $file_name
                    //"out" => config('services.aria2.default_path') . $path . '/' . $file_name
                ]
            ],
        ];

        $response = Http::post(
            config('services.aria2.base_url').'/jsonrpc',
            $data
        );

        Log::info($response);

        return ($response->status() == 200) ? true : false;
    }

    public function createTaskNew($url, $file_name, $path = "")
    {
        $params = [];

        if ($token = config('services.aria2.token')) {
            $params[] = "token:{$token}";
        }

        $params[] = [$url];
        $params[] = [
            'dir' => rtrim(config('services.aria2.default_path'), '/') . '/' . trim($path, '/'),
            'out' => $file_name,
        ];

        $response = Http::timeout(15)->post(
            config('services.aria2.base_url') . '/jsonrpc',
            [
                'jsonrpc' => '2.0',
                'id'      => (string) time(),
                'method'  => 'aria2.addUri',
                'params'  => $params,
            ]
        );

        Log::info($response);

        return $response->successful() && ! $response->json('error');
    }
}
