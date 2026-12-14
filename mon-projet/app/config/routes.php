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
use App\Controller\DashboardController;
use App\Controller\OrderController;
use App\Controller\ProductController;
use App\Controller\ProfileController;
use App\Controller\TrashController;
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
            $router->get('/tableau-de-bord', [DashboardController::class, 'index']);
            $router->get('/profil', [ProfileController::class, 'show']);
            $router->post('/profil', [ProfileController::class, 'update']);
            $router->post('/profil/mot-de-passe', [ProfileController::class, 'changePassword']);

            $router->get('/clients', [ClientController::class, 'index']);
            $router->get('/clients/nouveau', [ClientController::class, 'createForm']);
            $router->post('/clients', [ClientController::class, 'store']);
            $router->get('/clients/@id:[0-9]+', [ClientController::class, 'show']);
            $router->get('/clients/@id:[0-9]+/modifier', [ClientController::class, 'editForm']);
            $router->post('/clients/@id:[0-9]+/modifier', [ClientController::class, 'update']);

            $router->get('/produits', [ProductController::class, 'index']);
            $router->get('/produits/@id:[0-9]+', [ProductController::class, 'show']);
            $router->group('/produits', function (Router $router) {
                $router->get('/nouveau', [ProductController::class, 'createForm']);
                $router->post('', [ProductController::class, 'store']);
                $router->get('/@id:[0-9]+/modifier', [ProductController::class, 'editForm']);
                $router->post('/@id:[0-9]+/modifier', [ProductController::class, 'update']);
                $router->post('/@id:[0-9]+/supprimer', [ProductController::class, 'delete']);
            }, [ManagerMiddleware::class]);

            $router->get('/commandes', [OrderController::class, 'index']);
            $router->get('/commandes/nouveau', [OrderController::class, 'createForm']);
            $router->post('/commandes', [OrderController::class, 'store']);
            $router->get('/commandes/@id:[0-9]+', [OrderController::class, 'show']);
            $router->get('/commandes/@id:[0-9]+/modifier', [OrderController::class, 'editForm']);
            $router->post('/commandes/@id:[0-9]+/modifier', [OrderController::class, 'update']);
            $router->post('/commandes/@id:[0-9]+/statut', [OrderController::class, 'changeStatus']);
            $router->post('/commandes/@id:[0-9]+/supprimer', [OrderController::class, 'delete']);

            $router->group('/clients/@id:[0-9]+', function (Router $router) {
                $router->post('/supprimer', [ClientController::class, 'delete']);
            }, [ManagerMiddleware::class]);

            $router->group('/admin', function (Router $router) {
                $router->get('/utilisateurs', [AdminController::class, 'users']);
                $router->post('/utilisateurs/@id:[0-9]+/role', [AdminController::class, 'changeRole']);
                $router->get('/corbeille', [TrashController::class, 'index']);
                $router->post('/corbeille/@type/@id:[0-9]+/supprimer', [TrashController::class, 'delete']);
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
