<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\RequestInterface;
use UnexpectedValueException;

final class DiscordEgress
{
    public static function client(): Client
    {
        $stack = HandlerStack::create();
        $stack->push(Middleware::mapRequest(static function (RequestInterface $request) {
            $path = match ($request->getMethod().' '.$request->getUri()) {
                'POST https://discord.com/api/oauth2/token' => '/api/oauth2/token',
                'GET https://discord.com/api/users/@me' => '/api/users/@me',
                default => throw new UnexpectedValueException('Unexpected Discord request.'),
            };

            return $request->withUri(new Uri('http://discord-egress:8080'.$path));
        }));

        return new Client([
            'handler' => $stack, 'allow_redirects' => false, 'proxy' => '',
            'connect_timeout' => 3, 'timeout' => 8,
        ]);
    }
}
