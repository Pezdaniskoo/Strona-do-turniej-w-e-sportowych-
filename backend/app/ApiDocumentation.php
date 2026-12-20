<?php

namespace App;

use Dedoc\Scramble\Support\Generator\Encoding;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\RouteInfo;

class ApiDocumentation
{
    public static function document(OpenApi $api): void
    {
        $api->info->setDescription(
            'Call GET /sanctum/csrf-cookie before signing in or registering. Keep the session cookies '
            .'and send the URL-decoded XSRF-TOKEN cookie as X-XSRF-TOKEN on POST, PATCH and DELETE requests.'
        );
        $api->components->addSecurityScheme('session', SecurityScheme::apiKey('cookie', config('session.cookie')));
        $api->components->addSecurityScheme('csrf', SecurityScheme::apiKey('header', 'X-XSRF-TOKEN'));
    }

    public static function operation(Operation $operation, RouteInfo $info): void
    {
        $security = [];
        if (in_array('auth:sanctum', $info->route->gatherMiddleware(), true)) {
            $security['session'] = [];
        }
        if ($operation->method !== 'get') {
            $security['csrf'] = [];
            $operation->addResponse(Response::make(419)->setDescription('Missing or expired CSRF token.'));
        }
        if ($security) {
            $operation->addSecurity(new SecurityRequirement($security));
        }

        // Scramble misses errors inside transactions.
        $uri = $info->route->uri();
        if ($uri === 'api/teams' || $uri === 'api/teams/{id}') {
            $operation->addResponse(Response::make(500)->setDescription('Could not save the team logo.'));
        }
        $match = str_starts_with($uri, 'api/matches/');
        $event = str_starts_with($uri, 'api/competitions/');
        if ($match || $event || $info->methodName() === 'accept') {
            $operation->addResponse(Response::make(403)->setDescription('Your role or team cannot perform this action.'));
            $operation->addResponse(Response::make(404)->setDescription('The requested resource was not found.'));
        }
        if ($event || ($match && ! str_contains($uri, '/comments'))) {
            $operation->addResponse(Response::make(409)->setDescription('The registration period, roster or current status prevents this action.'));
        }
        if ($info->methodName() === 'accept') {
            $operation->addResponse(Response::make(422)->setDescription('This player is already on an opposing roster.'));
        }
        if (str_starts_with($uri, 'api/admin/users/')) {
            $operation->addResponse(Response::make(404)->setDescription('Account not found.'));
        }
        foreach ($info->route->gatherMiddleware() as $middleware) {
            if (str_starts_with($middleware, 'throttle:')) {
                $operation->addResponse(Response::make(429)->setDescription('Request limit reached.'));
            }
        }

        foreach ($operation->parameters as $parameter) {
            if ($parameter->name === 'type' && isset($info->route->wheres['type'])) {
                $parameter->schema->type->enum(explode('|', $info->route->wheres['type']));
            }
        }

        $body = $operation->requestBodyObject;
        if (isset($body->content['multipart/form-data'])) {
            $form = $body->getContent('multipart/form-data');
            foreach (['logo', 'attachment'] as $name) {
                if ($form->schema->type->hasProperty($name)) {
                    $form->schema->type->getProperty($name)->contentMediaType('');
                    $form->addEncoding($name, new Encoding('image/png, image/jpeg'));
                }
            }
            $body->addContent('multipart/form-data', $form);
        }

        if (in_array($info->methodName(), ['logo', 'attachment'], true)) {
            foreach ($operation->responses as $response) {
                if ($response instanceof Response && $response->code === 200) {
                    $image = $response->getContent('application/octet-stream');
                    $response->content = ['image/png' => $image, 'image/jpeg' => $image];
                    $response->removeHeader('Transfer-Encoding');
                }
            }
        }
    }
}
