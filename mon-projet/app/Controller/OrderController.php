<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ClientRepository;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfService;
use DomainException;
use flight\database\SimplePdo;
use flight\Engine;

final class OrderController
{
    /** @var Engine */
    private $app;
    /** @var OrderRepository */
    private $orders;
    /** @var ClientRepository */
    private $clients;
    /** @var ProductRepository */
    private $products;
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
        $this->orders = new OrderRepository($db);
        $this->clients = new ClientRepository($db);
        $this->products = new ProductRepository($db);
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->config = $config;
    }

    public function index(): void
    {
        $user = $this->currentUser();
        $query = $this->app->request()->query;
        $pageValue = filter_var($query->page ?? 1, FILTER_VALIDATE_INT);
        $result = $this->orders->paginate($pageValue === false ? 1 : (int) $pageValue, [
            'search' => $this->stringValue($query->search ?? null),
            'status' => $this->stringValue($query->status ?? null),
            'from' => $this->stringValue($query->from ?? null),
            'to' => $this->stringValue($query->to ?? null),
            'category' => $this->stringValue($query->category ?? null),
            'sort' => $this->stringValue($query->sort ?? null),
            'direction' => $this->stringValue($query->direction ?? null),
        ], $user['id'], $this->isManager($user));
        $this->app->render('orders/index', array_merge($result, [
            'title' => 'Commandes',
            'categories' => $this->products->categories(),
            'auth_user' => $user,
            'flash' => $this->auth->consumeFlash(),
            'filters_query' => http_build_query([
                'search' => $result['search'],
                'status' => $result['status'],
                'from' => $result['from'],
                'to' => $result['to'],
                'category' => $result['category'],
                'sort' => $result['sort'],
                'direction' => $result['direction'],
            ]),
        ]));
    }

    /** @param string|int $id */
    public function show($id): void
    {
        $user = $this->currentUser();
        $order = $this->orders->find((int) $id, $user['id'], $this->isManager($user));
        if ($order === null) {
            $this->notFound();
            return;
        }
        $query = $this->app->request()->query;
        $filterQuery = http_build_query([
            'search' => $this->stringValue($query->search ?? null),
            'status' => $this->stringValue($query->status ?? null),
            'from' => $this->stringValue($query->from ?? null),
            'to' => $this->stringValue($query->to ?? null),
            'category' => $this->stringValue($query->category ?? null),
            'sort' => $this->stringValue($query->sort ?? null),
            'direction' => $this->stringValue($query->direction ?? null),
        ]);
        $this->app->render('orders/show', [
            'title' => 'Commande #' . (int) $order['id'],
            'order' => $order,
            'auth_user' => $user,
            'is_manager' => $this->isManager($user),
            'filters_query' => $filterQuery,
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    public function createForm(): void
    {
        $this->renderForm('Nouvelle commande', $this->emptyForm(), []);
    }

    public function store(): void
    {
        if (!$this->validateCsrf()) {
            return;
        }
        $user = $this->currentUser();
        [$form, $items, $errors] = $this->submittedForm();
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Nouvelle commande', $form, $errors);
            return;
        }
        try {
            $id = $this->orders->create($user['id'], (int) $form['client_id'], (string) $form['mode_conso'], $items);
        } catch (DomainException $exception) {
            $this->app->response()->status(422);
            $this->renderForm('Nouvelle commande', $form, ['general' => $exception->getMessage()]);
            return;
        }
        $this->auth->setFlash('success', 'La commande brouillon a été créée.');
        $this->app->redirect($this->config->baseUrl() . 'commandes/' . $id);
    }

    /** @param string|int $id */
    public function editForm($id): void
    {
        $user = $this->currentUser();
        $order = $this->orders->find((int) $id, $user['id'], $this->isManager($user));
        if ($order === null) {
            $this->notFound();
            return;
        }
        if ($order['status'] !== 'draft') {
            $this->auth->setFlash('error', 'Seul un brouillon peut être modifié.');
            $this->app->redirect($this->config->baseUrl() . 'commandes/' . (int) $id);
            return;
        }
        $lines = [];
        foreach ($order['lines'] as $line) {
            $lines[] = ['product_id' => (string) $line['plat_id'], 'quantity' => (string) $line['quantite']];
        }
        $this->renderForm('Modifier la commande #' . (int) $id, [
            'id' => (int) $id,
            'client_id' => (string) $order['client_id'],
            'mode_conso' => (string) $order['mode_conso'],
            'items' => $lines,
        ], []);
    }

    /** @param string|int $id */
    public function update($id): void
    {
        if (!$this->validateCsrf()) {
            return;
        }
        $user = $this->currentUser();
        $orderId = (int) $id;
        if ($this->orders->find($orderId, $user['id'], $this->isManager($user)) === null) {
            $this->notFound();
            return;
        }
        [$form, $items, $errors] = $this->submittedForm();
        $form['id'] = $orderId;
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Modifier la commande #' . $orderId, $form, $errors);
            return;
        }
        try {
            $this->orders->updateDraft(
                $orderId,
                $user['id'],
                $this->isManager($user),
                (int) $form['client_id'],
                (string) $form['mode_conso'],
                $items
            );
        } catch (DomainException $exception) {
            $this->app->response()->status(422);
            $this->renderForm('Modifier la commande #' . $orderId, $form, ['general' => $exception->getMessage()]);
            return;
        }
        $this->auth->setFlash('success', 'La commande a été mise à jour.');
        $this->app->redirect($this->config->baseUrl() . 'commandes/' . $orderId . $this->querySuffix());
    }

    /** @param string|int $id */
    public function changeStatus($id): void
    {
        if (!$this->validateCsrf()) {
            return;
        }
        $user = $this->currentUser();
        $data = $this->app->request()->data;
        $target = $this->stringValue($data->status ?? null);
        try {
            $this->orders->transitionStatus(
                (int) $id,
                $user['id'],
                $this->isManager($user),
                $target
            );
            $this->auth->setFlash('success', 'Le statut de la commande a été mis à jour.');
        } catch (DomainException $exception) {
            $this->auth->setFlash('error', $exception->getMessage());
        }
        $this->app->redirect($this->config->baseUrl() . 'commandes/' . (int) $id);
    }

    /** @param string|int $id */
    public function delete($id): void
    {
        if (!$this->validateCsrf()) {
            return;
        }
        $user = $this->currentUser();
        try {
            if (!$this->orders->softDelete((int) $id, $user['id'], $this->isManager($user))) {
                $this->notFound();
                return;
            }
            $this->auth->setFlash('success', 'La commande a été archivée.');
        } catch (DomainException $exception) {
            $this->auth->setFlash('error', $exception->getMessage());
        }
        $this->app->redirect($this->config->baseUrl() . 'commandes');
    }

    /**
     * @param array<string,mixed> $form
     * @param array<string,string> $errors
     */
    private function renderForm(string $title, array $form, array $errors): void
    {
        $this->app->render('orders/form', [
            'title' => $title,
            'form' => $form,
            'errors' => $errors,
            'editing' => isset($form['id']),
            'clients' => $this->clients->activeOptions(),
            'products' => $this->products->availableForOrder(),
            'filters_query' => $this->currentFiltersQuery(),
            'auth_user' => $this->auth->currentUser(),
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    /**
     * @return array{0:array<string,mixed>,1:array<int,array{product_id:int,quantity:int}>,2:array<string,string>}
     */
    private function submittedForm(): array
    {
        $data = $this->app->request()->data;
        $clientRaw = $this->stringValue($data->client_id ?? null);
        $mode = $this->stringValue($data->mode_conso ?? null);
        $rawProducts = is_array($data->product_id ?? null) ? $data->product_id : [];
        $rawQuantities = is_array($data->quantity ?? null) ? $data->quantity : [];
        $items = [];
        $errors = [];
        if (count($rawProducts) > 30 || count($rawQuantities) > 30) {
            $errors['items'] = 'Une commande ne peut pas dépasser 30 lignes.';
        } else {
            $quantitiesByProduct = [];
            $count = max(count($rawProducts), count($rawQuantities));
            for ($index = 0; $index < $count; $index++) {
                $productRaw = $this->stringValue($rawProducts[$index] ?? null);
                $quantityRaw = $this->stringValue($rawQuantities[$index] ?? null);
                if ($productRaw === '' && $quantityRaw === '') {
                    continue;
                }
                $productId = filter_var($productRaw, FILTER_VALIDATE_INT);
                $quantity = filter_var($quantityRaw, FILTER_VALIDATE_INT);
                if ($productId === false || $productId < 1 || $quantity === false || $quantity < 1 || $quantity > 999) {
                    $errors['items'] = 'Chaque ligne doit avoir un produit et une quantité entière positive.';
                    continue;
                }
                $quantitiesByProduct[$productId] = ($quantitiesByProduct[$productId] ?? 0) + $quantity;
            }
            foreach ($quantitiesByProduct as $productId => $quantity) {
                if ($quantity > 999) {
                    $errors['items'] = 'La quantité totale d’un produit ne peut pas dépasser 999.';
                } else {
                    $items[] = ['product_id' => (int) $productId, 'quantity' => $quantity];
                }
            }
        }
        $clientId = filter_var($clientRaw, FILTER_VALIDATE_INT);
        if ($clientId === false || $clientId < 1) {
            $errors['client_id'] = 'Choisissez un client.';
        }
        if (!in_array($mode, ['sur_place', 'a_emporter', 'livraison'], true)) {
            $errors['mode_conso'] = 'Choisissez un mode de consommation.';
        }
        if ($items === [] && !isset($errors['items'])) {
            $errors['items'] = 'Ajoutez au moins un produit à la commande.';
        }

        return [
            [
                'client_id' => $clientRaw,
                'mode_conso' => $mode,
                'items' => $this->submittedLines($rawProducts, $rawQuantities),
            ],
            $items,
            $errors,
        ];
    }

    /**
     * @param array<int,mixed> $products
     * @param array<int,mixed> $quantities
     * @return array<int,array{product_id:string,quantity:string}>
     */
    private function submittedLines(array $products, array $quantities): array
    {
        $lines = [];
        for ($index = 0; $index < min(max(count($products), count($quantities)), 30); $index++) {
            $lines[] = [
                'product_id' => $this->stringValue($products[$index] ?? null),
                'quantity' => $this->stringValue($quantities[$index] ?? null),
            ];
        }
        return $lines !== [] ? $lines : [['product_id' => '', 'quantity' => '1']];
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

    /** @param array{id:int,nom:string,email:string,role:string,cree_le:string} $user */
    private function isManager(array $user): bool
    {
        return in_array($user['role'], [AuthService::ROLE_MANAGER, AuthService::ROLE_ADMIN], true);
    }

    private function notFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('errors/not_found', [
            'title' => 'Commande introuvable',
            'auth_user' => $this->auth->currentUser(),
            'flash' => null,
        ]);
    }

    /** @return array{client_id:string,mode_conso:string,items:array<int,array{product_id:string,quantity:string}>} */
    private function emptyForm(): array
    {
        return [
            'client_id' => '',
            'mode_conso' => 'sur_place',
            'items' => [['product_id' => '', 'quantity' => '1']],
        ];
    }

    /** @param mixed $value */
    private function stringValue($value): string
    {
        return is_string($value) ? $value : '';
    }

    private function currentFiltersQuery(): string
    {
        $query = $this->app->request()->query;
        return http_build_query([
            'search' => $this->stringValue($query->search ?? null),
            'status' => $this->stringValue($query->status ?? null),
            'from' => $this->stringValue($query->from ?? null),
            'to' => $this->stringValue($query->to ?? null),
            'category' => $this->stringValue($query->category ?? null),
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
