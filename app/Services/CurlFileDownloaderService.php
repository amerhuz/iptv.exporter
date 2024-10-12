<?php

namespace App\Services;

use Curl\Client;
use CurlDownloader\CurlDownloader;
use GuzzleHttp\Exception\RequestException;

class CurlFileDownloaderService
{
    public function download($url, $file_name, $path = "")
    {
        $downloader = new CurlDownloader(new Client());
        $file_path = storage_path($path . $file_name);

        try {
            $response = $downloader->download($url, function ($filename) use ($file_path) {
                return $file_path;
            });

            if ($response->status == 200) {
                //echo number_format($response->info->size_download) . ' bytes downloaded in ' . $response->info->total_time . ' seconds';
                //Storage::disk('sftp')->put(($path . $file_name), fopen($file_path, 'r+'));
                return true;
            }

            return false;
        } catch (RequestException $e) {
            return false;
            //"Error: " . $e->getMessage();
        }
    }
}
