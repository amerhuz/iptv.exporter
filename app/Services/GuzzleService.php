<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GuzzleService
{
    public function downloadAsync($url, $file_name, $path = "")
    {
        $file_path = storage_path($path . $file_name);
        try {
            $promise = (new Client())->requestAsync (
                'GET',
                $url, [
                    'sink' => $file_path,
                ]
            );
            $response = $promise->wait();
            //Storage::disk('sftp')->put(($path . $file_name), fopen($file_path, 'r+'));
        } catch (RequestException $e) {
            echo "Error: " . $e->getMessage();
            if ($e->hasResponse()) {
                echo "\nHTTP Status Code: " . $e->getResponse()->getStatusCode();
            }
        }
    }
}
