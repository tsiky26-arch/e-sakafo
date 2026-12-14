<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ClientRepository;
use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfService;
use flight\database\SimplePdo;
use flight\Engine;

final class ClientController
{
    /** @var Engine */
    private $app;

    /** @var ClientRepository */
    private $clients;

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
        SimplePdo $db,
        AuthService $auth,
        CsrfService $csrf,
        Config $config
    ) {
        $this->app = $app;
        $this->clients = new ClientRepository($db);
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->config = $config;
    }

    public function index(): void
    {
        $requestedPage = filter_var(
            $this->app->request()->query->page ?? 1,
            FILTER_VALIDATE_INT
        );
        $page = $requestedPage === false ? 1 : (int) $requestedPage;
        $query = $this->app->request()->query;
        $result = $this->clients->paginateActive($page, [
            'search' => $this->stringValue($query->search ?? null),
            'sort' => $this->stringValue($query->sort ?? null),
            'direction' => $this->stringValue($query->direction ?? null),
        ]);
        $this->app->render('clients/index', array_merge($result, [
            'title' => 'Clients',
            'auth_user' => $this->auth->currentUser(),
            'flash' => $this->auth->consumeFlash(),
            'filters_query' => http_build_query([
                'search' => $result['search'],
                'sort' => $result['sort'],
                'direction' => $result['direction'],
            ]),
        ]));
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $client = $this->clients->findActive((int) $id);
        if ($client === null) {
            $this->notFound();
            return;
        }

        $this->app->render('clients/show', [
            'title' => (string) $client['nom'],
            'client' => $client,
            'auth_user' => $this->auth->currentUser(),
            'filters_query' => $this->currentFiltersQuery(),
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    public function createForm(): void
    {
        $this->renderForm('Nouveau client', $this->emptyForm(), []);
    }

    public function store(): void
    {
        if (!$this->validateCsrf()) {
            return;
        }

        $form = $this->submittedForm();
        $errors = $this->validate($form);
        if ($form['telephone'] !== null && $this->clients->phoneExists($form['telephone'])) {
            $errors['telephone'] = 'Ce numéro de téléphone est déjà associé à un client.';
        }

        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Nouveau client', $form, $errors);
            return;
        }

        $id = $this->clients->create($form);
        $this->auth->setFlash('success', 'Le client a été créé.');
        $this->app->redirect($this->config->baseUrl() . 'clients/' . $id);
    }

    /**
     * @param string|int $id
     */
    public function editForm($id): void
    {
        $client = $this->clients->findActive((int) $id);
        if ($client === null) {
            $this->notFound();
            return;
        }

        $this->renderForm('Modifier le client', [
            'id' => (int) $client['id'],
            'nom' => (string) $client['nom'],
            'telephone' => (string) ($client['telephone'] ?? ''),
            'adresse' => (string) ($client['adresse'] ?? ''),
            'notes' => (string) ($client['notes'] ?? ''),
        ], []);
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        if (!$this->validateCsrf()) {
            return;
        }

        $clientId = (int) $id;
        if ($this->clients->findActive($clientId) === null) {
            $this->notFound();
            return;
        }

        $form = $this->submittedForm();
        $form['id'] = $clientId;
        $errors = $this->validate($form);
        if ($form['telephone'] !== null
            && $this->clients->phoneExists($form['telephone'], $clientId)) {
            $errors['telephone'] = 'Ce numéro de téléphone est déjà associé à un client.';
        }

        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Modifier le client', $form, $errors);
            return;
        }

        $this->clients->update($clientId, $form);
        $this->auth->setFlash('success', 'Les informations du client ont été mises à jour.');
        $this->app->redirect($this->config->baseUrl() . 'clients/' . $clientId . $this->querySuffix());
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        if (!$this->validateCsrf()) {
            return;
        }

        if (!$this->clients->softDelete((int) $id)) {
            $this->notFound();
            return;
        }

        $this->auth->setFlash('success', 'Le client a été archivé.');
        $this->app->redirect($this->config->baseUrl() . 'clients');
    }

    /**
     * @param array<string,mixed> $form
     * @param array<string,string> $errors
     */
    private function renderForm(string $title, array $form, array $errors): void
    {
        $this->app->render('clients/form', [
            'title' => $title,
            'form' => $form,
            'errors' => $errors,
            'editing' => isset($form['id']),
            'filters_query' => $this->currentFiltersQuery(),
            'auth_user' => $this->auth->currentUser(),
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    /**
     * @return array{nom:string,telephone:?string,adresse:?string,notes:?string}
     */
    private function submittedForm(): array
    {
        $data = $this->app->request()->data;
        $telephone = trim($this->stringValue($data->telephone ?? null));
        $adresse = trim($this->stringValue($data->adresse ?? null));
        $notes = trim($this->stringValue($data->notes ?? null));

        return [
            'nom' => trim($this->stringValue($data->nom ?? null)),
            'telephone' => $telephone === '' ? null : $telephone,
            'adresse' => $adresse === '' ? null : $adresse,
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    /**
     * @param array<string,mixed> $form
     * @return array<string,string>
     */
    private function validate(array $form): array
    {
        $errors = [];
        if (strlen((string) $form['nom']) < 2 || strlen((string) $form['nom']) > 120) {
            $errors['nom'] = 'Le nom doit contenir entre 2 et 120 caractères.';
        }
        if ($form['telephone'] !== null && strlen((string) $form['telephone']) > 30) {
            $errors['telephone'] = 'Le numéro de téléphone ne peut pas dépasser 30 caractères.';
        }
        if ($form['adresse'] !== null && strlen((string) $form['adresse']) > 255) {
            $errors['adresse'] = 'L’adresse ne peut pas dépasser 255 caractères.';
        }
        if ($form['notes'] !== null && strlen((string) $form['notes']) > 2000) {
            $errors['notes'] = 'Les notes ne peuvent pas dépasser 2 000 caractères.';
        }

        return $errors;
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

    private function notFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('errors/not_found', [
            'title' => 'Client introuvable',
            'auth_user' => $this->auth->currentUser(),
            'flash' => null,
        ]);
    }

    /**
     * @return array{nom:string,telephone:string,adresse:string,notes:string}
     */
    private function emptyForm(): array
    {
        return ['nom' => '', 'telephone' => '', 'adresse' => '', 'notes' => ''];
    }

    /**
     * @param mixed $value
     */
    private function stringValue($value): string
    {
        return is_string($value) ? $value : '';
    }

    private function currentFiltersQuery(): string
    {
        $query = $this->app->request()->query;
        return http_build_query([
            'search' => $this->stringValue($query->search ?? null),
            'sort' => $this->stringValue($query->sort ?? null),
            'direction' => $this->stringValue($query->direction ?? null),
        ]);
    }

    private function querySuffix(): string
    {
        $query = $this->currentFiltersQuery();
        return $query === '' ? '' : '?' . $query;
    }
}
