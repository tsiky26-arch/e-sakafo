<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\AuthService;
use App\Utils\Config;
use flight\Engine;

final class ManagerMiddleware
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
        $user = $this->auth->currentUser();
        if ($user !== null
            && in_array($user['role'], [AuthService::ROLE_MANAGER, AuthService::ROLE_ADMIN], true)) {
            return true;
        }

        $this->auth->setFlash('error', 'Cette action est réservée aux Gestionnaires et Administrateurs.');
        $this->app->redirect($this->config->baseUrl() . 'clients');
        return false;
    }
}
