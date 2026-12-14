<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\AuthService;
use App\Utils\Config;
use flight\Engine;

final class AuthMiddleware
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    /** @var Config */
    private $config;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, AuthService $auth, Config $config)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->config = $config;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): bool
    {
        if ($this->auth->currentUser() !== null) {
            return true;
        }

        $this->auth->setFlash('error', 'Connectez-vous pour accéder à cette page.');
        $this->app->redirect($this->config->baseUrl() . 'connexion');
        return false;
    }
}
