<?php

namespace App\Http\Controllers;

use App\Botman\IptvDownloadConversation;
use BotMan\BotMan\BotMan;

class BotManController extends Controller
{
    /**
     * Handle the incoming messages from the Botman chatbot.
     */
    public function handle()
    {
        $botman = app('botman');

        $botman->hears('download', function(BotMan $bot) {
            $bot->startConversation(new IptvDownloadConversation);
        });

        /*$botman->hears('exit', function(BotMan $bot) {
            $bot->reply('Exit, bye bye..');
        })->stopsConversation();*/

        $botman->listen();
    }
}
