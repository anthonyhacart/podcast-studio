<?php

declare(strict_types=1);

/*
 * A voice server for the browser tests: the "POST /v1/audio/speech" of OpenAI, answering a few
 * seconds of silence, and refusing the lines that say "forbidden" like a moderation would.
 */
$request = json_decode((string) file_get_contents('php://input'), true);
$input = is_array($request) && is_string($request['input'] ?? null) ? $request['input'] : '';

if (str_contains($input, 'forbidden')) {
    http_response_code(422);
    header('Content-Type: application/json');
    echo '{"message": "refused"}';

    return;
}

header('Content-Type: audio/mpeg');
echo str_repeat((string) file_get_contents(__DIR__.'/../../../resources/audio/pause-22050.mp3'), 10);
