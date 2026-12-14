<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\TrashRepository;
use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfService;
use DomainException;
use flight\database\SimplePdo;
use flight\Engine;

final class TrashController
{
    /** @var Engine */
    private $app;
    /** @var TrashRepository */
    private $trash;
    /** @var AuthService */
    private $auth;
    /** @var CsrfService */
    private $csrf;
    /** @var Config */
    private $config;

    public function __construct(
        Engine $app,
        SimplePdo $db,
        AuthService $auth,
        CsrfService $csrf,
        Config $config
    ) {
        $this->app = $app;
        $this->trash = new TrashRepository($db);
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->config = $config;
    }

    public function index(): void
    {
        $this->app->render('admin/trash', array_merge($this->trash->all(), [
            'title' => 'Corbeille',
            'auth_user' => $this->auth->currentUser(),
            'flash' => $this->auth->consumeFlash(),
        ]));
    }

    /**
     * @param string $type
     * @param string|int $id
     */
    public function delete(string $type, $id): void
    {
        $data = $this->app->request()->data;
        if (!$this->csrf->isValid($data->csrf_token ?? null)) {
            $this->app->halt(403, 'Requête expirée. Rechargez la page puis réessayez.');
            return;
        }
        try {
            $this->trash->permanentlyDelete($type, (int) $id);
            $this->auth->setFlash('success', 'L’élément a été supprimé définitivement.');
        } catch (DomainException $exception) {
            $this->auth->setFlash('error', $exception->getMessage());
        }
        $this->app->redirect($this->config->baseUrl() . 'admin/corbeille');
    }
}
