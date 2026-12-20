<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\ApiAuthController;
use App\AuthService;
use App\UserRepository;
use App\Log;
use App\Request;
use App\Response;
use App\Router;

$request = Request::fromGlobals();
$auth = new AuthService(new UserRepository());
$apiAuth = new ApiAuthController($auth);
$router = (new Router())
    ->add('GET', '/api/auth/csrf', $apiAuth)
    ->add('GET', '/api/auth/me', $apiAuth)
    ->add('POST', '/api/auth/register', $apiAuth)
    ->add('POST', '/api/auth/login', $apiAuth)
    ->add('POST', '/api/auth/logout', $apiAuth);

$isApi = $request->path === '/api' || str_starts_with($request->path, '/api/');
try {
    $response = $router->dispatch($request);
    // Persist sessions before sending any successful response, and never log secrets.
    if (session_status() === PHP_SESSION_ACTIVE && !session_write_close()) {
        throw new RuntimeException('Session persistence failed.');
    }
    Log::info('HTTP request completed', ['method' => $request->method, 'status' => $response->status]);
    $response->send();
} catch (\JsonException) {
    $response = $isApi
        ? Response::json(['error' => ['code' => 'INVALID_JSON', 'message' => 'Тело запроса должно быть корректным JSON-объектом.']], 400)
        : new Response('Некорректное тело запроса', 400, ['Content-Type' => 'text/plain; charset=utf-8']);
    $response->send();
} catch (\Throwable $e) {
    Log::error('request failed', ['exception' => $e::class]);
    $response = $isApi
        ? Response::json(['error' => ['code' => 'INTERNAL_SERVER_ERROR', 'message' => 'Внутренняя ошибка сервера.']], 500)
        : new Response('Внутренняя ошибка сервера', 500, ['Content-Type' => 'text/plain; charset=utf-8']);
    $response->send();
}
