<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfService;
use DomainException;
use flight\Engine;

final class ProfileController
{
    /** @var Engine */
    private $app;
    /** @var AuthService */
    private $auth;
    /** @var CsrfService */
    private $csrf;
    /** @var Config */
    private $config;

    public function __construct(Engine $app, AuthService $auth, CsrfService $csrf, Config $config)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->config = $config;
    }

    public function show(): void
    {
        $this->render([], [], []);
    }

    public function update(): void
    {
        if (!$this->validateCsrf()) {
            return;
        }
        $user = $this->currentUser();
        $data = $this->app->request()->data;
        $form = [
            'nom' => trim($this->stringValue($data->nom ?? null)),
            'email' => strtolower(trim($this->stringValue($data->email ?? null))),
        ];
        $errors = [];
        if (strlen($form['nom']) < 2 || strlen($form['nom']) > 100) {
            $errors['nom'] = 'Le nom doit contenir entre 2 et 100 caractères.';
        }
        if (strlen($form['email']) > 254 || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Saisissez une adresse e-mail valide.';
        }
        $currentPassword = $this->stringValue($data->current_password ?? null);
        if ($currentPassword === '') {
            $errors['current_password'] = 'Saisissez votre mot de passe actuel pour confirmer.';
        }
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->render($form, $errors, []);
            return;
        }
        try {
            $this->auth->updateProfile($user['id'], $form['nom'], $form['email'], $currentPassword);
        } catch (DomainException $exception) {
            $this->app->response()->status(422);
            $this->render($form, ['profile' => $exception->getMessage()], []);
            return;
        }
        $this->auth->setFlash('success', 'Votre profil a été mis à jour.');
        $this->app->redirect($this->config->baseUrl() . 'profil');
    }

    public function changePassword(): void
    {
        if (!$this->validateCsrf()) {
            return;
        }
        $user = $this->currentUser();
        $data = $this->app->request()->data;
        $currentPassword = $this->stringValue($data->current_password ?? null);
        $newPassword = $this->stringValue($data->new_password ?? null);
        $confirmation = $this->stringValue($data->password_confirmation ?? null);
        $errors = [];
        $length = preg_match_all('/./us', $newPassword);
        if ($currentPassword === '') {
            $errors['current_password'] = 'Saisissez votre mot de passe actuel.';
        }
        if ($length === false || $length < 15 || $length > 64 || strlen($newPassword) > 72) {
            $errors['new_password'] = 'Le nouveau mot de passe doit contenir 15 à 64 caractères et 72 octets maximum.';
        }
        if ($confirmation !== $newPassword) {
            $errors['password_confirmation'] = 'La confirmation ne correspond pas au nouveau mot de passe.';
        }
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->render([], [], $errors);
            return;
        }
        try {
            $this->auth->changePassword($user['id'], $currentPassword, $newPassword);
        } catch (DomainException $exception) {
            $this->app->response()->status(422);
            $this->render([], [], ['password' => $exception->getMessage()]);
            return;
        }
        $this->auth->setFlash('success', 'Votre mot de passe a été changé.');
        $this->app->redirect($this->config->baseUrl() . 'profil');
    }

    /**
     * @param array<string,string> $form
     * @param array<string,string> $profileErrors
     * @param array<string,string> $passwordErrors
     */
    private function render(array $form, array $profileErrors, array $passwordErrors): void
    {
        $user = $this->currentUser();
        $this->app->render('profile/index', [
            'title' => 'Mon profil',
            'profile' => $form !== [] ? $form : ['nom' => $user['nom'], 'email' => $user['email']],
            'profile_errors' => $profileErrors,
            'password_errors' => $passwordErrors,
            'auth_user' => $user,
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    /** @return array{id:int,nom:string,email:string,role:string,cree_le:string} */
    private function currentUser(): array
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->halt(401, 'Connexion requise.');
            return ['id' => 0, 'nom' => '', 'email' => '', 'role' => '', 'cree_le' => ''];
        }
        return $user;
    }

    private function validateCsrf(): bool
    {
        $data = $this->app->request()->data;
        if ($this->csrf->isValid($data->csrf_token ?? null)) {
            return true;
        }
        $this->app->halt(403, 'Requête expirée. Rechargez la page puis réessayez.');
        return false;
    }

    /** @param mixed $value */
    private function stringValue($value): string
    {
        return is_string($value) ? $value : '';
    }
}
