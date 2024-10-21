<?php

namespace App\Botman;

use BotMan\BotMan\Messages\Conversations\Conversation;
use BotMan\BotMan\Messages\Incoming\Answer;
use BotMan\BotMan\Messages\Incoming\IncomingMessage;
use BotMan\BotMan\Messages\Outgoing\Actions\Button;
use BotMan\BotMan\Messages\Outgoing\Question;

class IptvDownloadConversation extends Conversation
{
    //1. Choose from the list Series/Movie? [series | movie]
    //2. provide the [series | movie] title:
    //3. return the best 10 titles (Question)
    //4. Use this [series | movie] title for folder naming:
    //5. Choose from the downloader available? [Gopeed | JDownloader]
    //6. Series ONLY
        //a. Note that all Season(s) will be downloaded, is that ok? [yes | no]
    public function askForDatabase()
    {
        $question = Question::create('Do you need a database?')
            ->fallback('Unable to create a new database')
            ->callbackId('create_database')
            ->addButtons([
                Button::create('Of course')->value('yes'),
                Button::create('Hell no!')->value('no'),
            ]);

        $this->ask($question, function (Answer $answer) {
            // Detect if button was clicked:
            if ($answer->isInteractiveMessageReply()) {
                $selectedValue = $answer->getValue(); // will be either 'yes' or 'no'
                $selectedText = $answer->getText(); // will be either 'Of course' or 'Hell no!'
                $this->reply('Cool - you said ' . $selectedText);
            }
        });
    }

    public function skipsConversation(IncomingMessage $message)
	{
		if ($message->getText() == 'skip') {
			return true;
		}

		return false;
	}

    public function stopsConversation(IncomingMessage $message)
	{
		if ($message->getText() == 'exit') {
			return true;
		}

		return false;
	}

    public function run()
    {
        $this->askForDatabase();
    }
}
