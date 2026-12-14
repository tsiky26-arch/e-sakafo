<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\HomeController;
use App\Controller\PostController;
use App\Controller\AuthController;
use App\Controller\ClientController;
use App\Controller\AdminController;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\ManagerMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/connexion', [AuthController::class, 'showLogin']);
        $router->post('/connexion', [AuthController::class, 'login']);
        $router->get('/inscription', [AuthController::class, 'showRegister']);
        $router->post('/inscription', [AuthController::class, 'register']);

        $router->group('', function (Router $router) {
            $router->get('/', [HomeController::class, 'index']);
            $router->post('/deconnexion', [AuthController::class, 'logout']);

            $router->get('/clients', [ClientController::class, 'index']);
            $router->get('/clients/nouveau', [ClientController::class, 'createForm']);
            $router->post('/clients', [ClientController::class, 'store']);
            $router->get('/clients/@id:[0-9]+', [ClientController::class, 'show']);
            $router->get('/clients/@id:[0-9]+/modifier', [ClientController::class, 'editForm']);
            $router->post('/clients/@id:[0-9]+/modifier', [ClientController::class, 'update']);

            $router->group('/clients/@id:[0-9]+', function (Router $router) {
                $router->post('/supprimer', [ClientController::class, 'delete']);
            }, [ManagerMiddleware::class]);

            $router->group('/admin', function (Router $router) {
                $router->get('/utilisateurs', [AdminController::class, 'users']);
                $router->post('/utilisateurs/@id:[0-9]+/role', [AdminController::class, 'changeRole']);
            }, [AdminMiddleware::class]);

            $router->get('/posts', [PostController::class, 'index']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);
            $router->group('/api', function (Router $router) {
                $router->get('/posts', [PostController::class, 'apiIndex']);
                $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
            });
        }, [AuthMiddleware::class]);
    }
}, [SecurityHeadersMiddleware::class]);
