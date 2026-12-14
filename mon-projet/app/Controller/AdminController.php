<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfService;
use DomainException;
use flight\Engine;

final class AdminController
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    /** @var CsrfService */
    private $csrf;

    /** @var Config */
    private $config;

    /**
     * @param Engine $app
     */
    public function __construct(
        Engine $app,
        AuthService $auth,
        CsrfService $csrf,
        Config $config
    ) {
        $this->app = $app;
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->config = $config;
    }

    public function users(): void
    {
        $this->app->render('admin/users', [
            'title' => 'Gestion des comptes',
            'users' => $this->auth->allUsers(),
            'auth_user' => $this->auth->currentUser(),
            'roles' => [
                AuthService::ROLE_USER => 'Utilisateur',
                AuthService::ROLE_MANAGER => 'Gestionnaire',
                AuthService::ROLE_ADMIN => 'Administrateur',
            ],
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function changeRole($id): void
    {
        $data = $this->app->request()->data;
        if (!$this->csrf->isValid($data->csrf_token ?? null)) {
            $this->app->halt(403, 'Requête expirée. Rechargez la page puis réessayez.');
            return;
        }

        $currentUser = $this->auth->currentUser();
        if ($currentUser === null) {
            $this->app->halt(401, 'Connexion requise.');
            return;
        }

        try {
            $this->auth->changeRole(
                (int) $id,
                is_string($data->role ?? null) ? $data->role : '',
                $currentUser['id']
            );
            $this->auth->setFlash('success', 'Le rôle du compte a été mis à jour.');
        } catch (DomainException $exception) {
            $this->auth->setFlash('error', $exception->getMessage());
        }

        $this->app->redirect($this->config->baseUrl() . 'admin/utilisateurs');
    }
}
