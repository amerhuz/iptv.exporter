<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GopeedService
{
    /** Gopeed request labels on every task this app creates; the downloads page lists only tasks that have them. */
    public const LABELS = ['app' => 'iptv-exporter'];

    /**
     * @param  array<string, string>  $labels  extra labels, e.g. ['type' => 'series']
     */
    public function createTask($url, $file_name, $path = '', array $labels = [])
    {
        $data = [
            'req' => [
                'url' => $url,
                'labels' => self::LABELS + $labels,
            ],
            'opts' => [
                'name' => $file_name,
                'path' => config('services.gopeed.default_path').$path,
                'extra' => [
                    'connections' => 1,
                ],
            ],
        ];

        $response = $this->http()->post(config('services.gopeed.base_url').'/api/v1/tasks', $data);

        Log::info($response);

        return ($response->status() == 200) ? true : false;
    }

    /**
     * Raw Gopeed tasks that this app created (labels.app = iptv-exporter).
     *
     * @throws RuntimeException when Gopeed can't be reached or returns an error
     */
    public function listTasks(): array
    {
        try {
            $response = $this->http()->timeout(10)->get(config('services.gopeed.base_url').'/api/v1/tasks');
        } catch (\Throwable $e) {
            throw new RuntimeException("Can't reach Gopeed at ".config('services.gopeed.base_url').'.', 0, $e);
        }
        if ($response->status() === 401) {
            throw new RuntimeException('Gopeed refused the request: check GOPEED_API_KEY.');
        }
        if (! $response->successful() || (int) $response->json('code', 0) !== 0) {
            throw new RuntimeException('Gopeed error: '.($response->json('msg') ?: 'HTTP '.$response->status()));
        }

        return array_values(array_filter(
            (array) $response->json('data', []),
            fn ($task) => data_get($task, 'meta.req.labels.app') === self::LABELS['app'],
        ));
    }

    /** Sends GOPEED_API_KEY as Gopeed's X-Api-Token header when it is set. */
    private function http(): PendingRequest
    {
        $request = Http::acceptJson();
        $token = config('services.gopeed.api_key');

        return filled($token) ? $request->withHeaders(['X-Api-Token' => $token]) : $request;
    }
}
