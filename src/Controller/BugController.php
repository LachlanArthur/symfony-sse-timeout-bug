<?php

namespace App\Controller;

use Symfony\Component\HttpClient\Chunk\ServerSentEvent;
use Symfony\Component\HttpClient\EventSourceHttpClient;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpFoundation\EventStreamResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ServerEvent;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

class BugController
{
    const int SERVER_START_DELAY = 2;
    const int SERVER_EVENT_SLEEP = 5;

    const int CLIENT_CHUNK_TIMEOUT = 1;

    #[Route('/sse')]
    public function server(): Response
    {
        set_time_limit(0);

        return new EventStreamResponse(function (EventStreamResponse $response): never {
            error_log('SERVER: sleeping for ' . self::SERVER_START_DELAY . ' seconds');
            sleep(self::SERVER_START_DELAY);

            while (true) {
                $data = mt_rand();
                error_log("SERVER: sending event: $data");
                $response->sendEvent(new ServerEvent($data));

                error_log('SERVER: sleeping for ' . self::SERVER_EVENT_SLEEP . ' seconds');
                sleep(self::SERVER_EVENT_SLEEP);
            }
        });
    }

    #[Route('/')]
    public function client(): Response
    {
        set_time_limit(0);

        return new StreamedResponse(function () {
            try {
                $client = new EventSourceHttpClient(HttpClient::create(), 60);
                $source = $client->connect('http://localhost/sse');
                while ($source) {
                    foreach ($client->stream($source, self::CLIENT_CHUNK_TIMEOUT) as $r => $chunk) {
                        if ($chunk->isTimeout()) {
                            error_log("CLIENT: received timeout chunk");
                            echo "⏳";
                            flush();
                            continue;
                        }

                        if ($chunk instanceof ServerSentEvent) {
                            $data = $chunk->getData();
                            error_log("CLIENT: received event: " . $data);
                            echo "<br>$data<br>";
                            flush();
                        }
                    }
                }
            } catch (Throwable $e) {
                echo "<pre>$e";
            }
        });
    }
}
