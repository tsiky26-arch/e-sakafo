<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfService;
use flight\Engine;

final class AuthController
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

    public function showLogin(): void
    {
        if ($this->redirectIfAuthenticated()) {
            return;
        }

        $this->app->render('auth/login', [
            'title' => 'Connexion',
            'errors' => [],
            'form' => ['email' => ''],
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    public function login(): void
    {
        if ($this->redirectIfAuthenticated()) {
            return;
        }

        $data = $this->app->request()->data;
        if (!$this->csrf->isValid($data->csrf_token ?? null)) {
            $this->app->halt(403, 'Requête expirée. Rechargez la page puis réessayez.');
            return;
        }

        $email = strtolower(trim($this->stringValue($data->email ?? null)));
        $password = $this->stringValue($data->password ?? null);
        $passwordLength = $this->passwordLength($password);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($password) > 72
            || $passwordLength === null
            || $passwordLength > 64
            || !$this->auth->authenticate($email, $password)) {
            $this->app->response()->status(422);
            $this->app->render('auth/login', [
                'title' => 'Connexion',
                'errors' => ['credentials' => 'Adresse e-mail ou mot de passe incorrect.'],
                'form' => ['email' => $email],
                'flash' => null,
            ]);
            return;
        }

        $this->csrf->rotate();
        $this->auth->setFlash('success', 'Connexion réussie.');
        $this->app->redirect($this->config->baseUrl() . 'tableau-de-bord');
    }

    public function showRegister(): void
    {
        if ($this->redirectIfAuthenticated()) {
            return;
        }

        $this->app->render('auth/register', [
            'title' => 'Créer un compte',
            'errors' => [],
            'form' => ['nom' => '', 'email' => ''],
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    public function register(): void
    {
        if ($this->redirectIfAuthenticated()) {
            return;
        }

        $data = $this->app->request()->data;
        if (!$this->csrf->isValid($data->csrf_token ?? null)) {
            $this->app->halt(403, 'Requête expirée. Rechargez la page puis réessayez.');
            return;
        }

        $form = [
            'nom' => trim($this->stringValue($data->nom ?? null)),
            'email' => strtolower(trim($this->stringValue($data->email ?? null))),
        ];
        $password = $this->stringValue($data->password ?? null);
        $passwordLength = $this->passwordLength($password);
        $errors = [];

        if (strlen($form['nom']) < 2 || strlen($form['nom']) > 100) {
            $errors['nom'] = 'Le nom doit contenir entre 2 et 100 caractères.';
        }
        if (strlen($form['email']) > 254 || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Saisissez une adresse e-mail valide.';
        } elseif ($this->auth->emailExists($form['email'])) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        }
        if ($passwordLength === null || $passwordLength < 15 || $passwordLength > 64
            || strlen($password) > 72) {
            $errors['password'] = 'Le mot de passe doit contenir entre 15 et 64 caractères et 72 octets maximum.';
        }

        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->app->render('auth/register', [
                'title' => 'Créer un compte',
                'errors' => $errors,
                'form' => $form,
                'flash' => null,
            ]);
            return;
        }

        if (!$this->auth->register($form['nom'], $form['email'], $password)) {
            $this->app->response()->status(422);
            $this->app->render('auth/register', [
                'title' => 'Créer un compte',
                'errors' => ['email' => 'Cette adresse e-mail est déjà utilisée.'],
                'form' => $form,
                'flash' => null,
            ]);
            return;
        }

        $this->auth->setFlash('success', 'Compte créé. Vous pouvez maintenant vous connecter.');
        $this->app->redirect($this->config->baseUrl() . 'connexion');
    }

    public function logout(): void
    {
        $data = $this->app->request()->data;
        if (!$this->csrf->isValid($data->csrf_token ?? null)) {
            $this->app->halt(403, 'Requête expirée. Rechargez la page puis réessayez.');
            return;
        }

        $this->auth->logout();
        $this->auth->setFlash('success', 'Vous êtes déconnecté.');
        $this->app->redirect($this->config->baseUrl() . 'connexion');
    }

    /**
     * @param mixed $value
     */
    private function stringValue($value): string
    {
        return is_string($value) ? $value : '';
    }

    private function redirectIfAuthenticated(): bool
    {
        if ($this->auth->currentUser() === null) {
            return false;
        }

        $this->app->redirect($this->config->baseUrl() . 'clients');
        return true;
    }

    private function passwordLength(string $password): ?int
    {
        $length = preg_match_all('/./us', $password);
        return $length === false ? null : $length;
    }
}
