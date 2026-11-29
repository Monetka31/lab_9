<?php
use App\Controllers\Api\AuthController;
use App\Controllers\Api\BookingController;
use App\Controllers\Api\EmployeeController;
use App\Controllers\Api\WorkspaceController;
use App\Controllers\HomeController;

$router->get('/', [HomeController::class, 'index']);
$router->post('/api/auth/login', [AuthController::class, 'login']);
$router->get('/api/auth/me', [AuthController::class, 'me']);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);

foreach (['bookings' => BookingController::class, 'workspaces' => WorkspaceController::class,
          'employees' => EmployeeController::class] as $resource => $controller) {
    $path = '/api/' . $resource;
    $router->get($path, [$controller, 'index']);
    $router->post($path, [$controller, 'store']);
    $router->get($path . '/{id}', [$controller, 'show']);
    $router->put($path . '/{id}', [$controller, 'update']);
    $router->patch($path . '/{id}', [$controller, 'update']);
    $router->delete($path . '/{id}', [$controller, 'destroy']);
    if ($resource !== 'bookings') {
        $router->get($path . '/{id}/bookings', [$controller, 'bookings']);
    }
}
