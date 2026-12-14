<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ProductRepository;
use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfService;
use DomainException;
use flight\database\SimplePdo;
use flight\Engine;

final class ProductController
{
    /** @var Engine */
    private $app;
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
        $this->products = new ProductRepository($db);
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->config = $config;
    }

    public function index(): void
    {
        $query = $this->app->request()->query;
        $pageValue = filter_var($query->page ?? 1, FILTER_VALIDATE_INT);
        $result = $this->products->paginate($pageValue === false ? 1 : (int) $pageValue, [
            'search' => $this->stringValue($query->search ?? null),
            'category' => $this->stringValue($query->category ?? null),
            'sort' => $this->stringValue($query->sort ?? null),
            'direction' => $this->stringValue($query->direction ?? null),
        ]);
        $this->app->render('products/index', array_merge($result, [
            'title' => 'Produits',
            'categories' => $this->products->categories(),
            'auth_user' => $this->auth->currentUser(),
            'flash' => $this->auth->consumeFlash(),
            'filters_query' => http_build_query([
                'search' => $result['search'],
                'category' => $result['category'],
                'sort' => $result['sort'],
                'direction' => $result['direction'],
            ]),
        ]));
    }

    /** @param string|int $id */
    public function show($id): void
    {
        $product = $this->products->findActive((int) $id);
        if ($product === null) {
            $this->notFound();
            return;
        }
        $this->app->render('products/show', [
            'title' => (string) $product['nom'],
            'product' => $product,
            'auth_user' => $this->auth->currentUser(),
            'filters_query' => $this->currentFiltersQuery(),
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    public function createForm(): void
    {
        $this->renderForm('Nouveau produit', $this->emptyForm(), []);
    }

    public function store(): void
    {
        if (!$this->validateCsrf()) {
            return;
        }
        $form = $this->submittedForm();
        $errors = $this->validate($form);
        if ($form['nom'] !== '' && $this->products->nameExists($form['nom'])) {
            $errors['nom'] = 'Un produit porte déjà ce nom.';
        }
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Nouveau produit', $form, $errors);
            return;
        }
        try {
            $id = $this->products->create($form);
        } catch (DomainException $exception) {
            $this->app->response()->status(422);
            $this->renderForm('Nouveau produit', $form, ['categorie_id' => $exception->getMessage()]);
            return;
        }
        $this->auth->setFlash('success', 'Le produit a été créé.');
        $this->app->redirect($this->config->baseUrl() . 'produits/' . $id);
    }

    /** @param string|int $id */
    public function editForm($id): void
    {
        $product = $this->products->findActive((int) $id);
        if ($product === null) {
            $this->notFound();
            return;
        }
        $this->renderForm('Modifier le produit', [
            'id' => (int) $product['id'],
            'nom' => (string) $product['nom'],
            'categorie_id' => (string) $product['categorie_id'],
            'prix' => (string) $product['prix'],
            'stock' => (string) $product['stock'],
            'disponible' => (int) $product['disponible'],
        ], []);
    }

    /** @param string|int $id */
    public function update($id): void
    {
        if (!$this->validateCsrf()) {
            return;
        }
        $productId = (int) $id;
        if ($this->products->findActive($productId) === null) {
            $this->notFound();
            return;
        }
        $form = $this->submittedForm();
        $form['id'] = $productId;
        $errors = $this->validate($form);
        if ($form['nom'] !== '' && $this->products->nameExists($form['nom'], $productId)) {
            $errors['nom'] = 'Un produit porte déjà ce nom.';
        }
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Modifier le produit', $form, $errors);
            return;
        }
        try {
            $this->products->update($productId, $form);
        } catch (DomainException $exception) {
            $this->app->response()->status(422);
            $this->renderForm('Modifier le produit', $form, ['categorie_id' => $exception->getMessage()]);
            return;
        }
        $this->auth->setFlash('success', 'Le produit a été mis à jour.');
        $this->app->redirect($this->config->baseUrl() . 'produits/' . $productId . $this->querySuffix());
    }

    /** @param string|int $id */
    public function delete($id): void
    {
        if (!$this->validateCsrf()) {
            return;
        }
        if (!$this->products->softDelete((int) $id)) {
            $this->notFound();
            return;
        }
        $this->auth->setFlash('success', 'Le produit a été archivé.');
        $this->app->redirect($this->config->baseUrl() . 'produits');
    }

    /**
     * @param array<string,mixed> $form
     * @param array<string,string> $errors
     */
    private function renderForm(string $title, array $form, array $errors): void
    {
        $this->app->render('products/form', [
            'title' => $title,
            'form' => $form,
            'errors' => $errors,
            'editing' => isset($form['id']),
            'categories' => $this->products->categories(),
            'filters_query' => $this->currentFiltersQuery(),
            'auth_user' => $this->auth->currentUser(),
            'flash' => $this->auth->consumeFlash(),
        ]);
    }

    /** @return array<string,mixed> */
    private function submittedForm(): array
    {
        $data = $this->app->request()->data;
        return [
            'nom' => trim($this->stringValue($data->nom ?? null)),
            'categorie_id' => $this->stringValue($data->categorie_id ?? null),
            'prix' => $this->stringValue($data->prix ?? null),
            'stock' => $this->stringValue($data->stock ?? null),
            'disponible' => $this->stringValue($data->disponible ?? null) === '1' ? 1 : 0,
        ];
    }

    /**
     * @param array<string,mixed> $form
     * @return array<string,string>
     */
    private function validate(array &$form): array
    {
        $errors = [];
        if (strlen((string) $form['nom']) < 2 || strlen((string) $form['nom']) > 120) {
            $errors['nom'] = 'Le nom doit contenir entre 2 et 120 caractères.';
        }
        $categoryId = filter_var($form['categorie_id'], FILTER_VALIDATE_INT);
        if ($categoryId === false || $categoryId < 1) {
            $errors['categorie_id'] = 'Choisissez une catégorie.';
        } else {
            $form['categorie_id'] = $categoryId;
            $validCategories = array_column($this->products->categories(), 'id');
            if (!in_array($categoryId, $validCategories, true)) {
                $errors['categorie_id'] = 'La catégorie choisie est invalide.';
            }
        }
        $price = filter_var($form['prix'], FILTER_VALIDATE_INT);
        if ($price === false || $price < 0 || $price > 999999999) {
            $errors['prix'] = 'Le prix doit être un nombre entier positif ou nul.';
        } else {
            $form['prix'] = (float) $price;
        }
        $stock = filter_var($form['stock'], FILTER_VALIDATE_INT);
        if ($stock === false || $stock < 0 || $stock > 1000000000) {
            $errors['stock'] = 'Le stock doit être un nombre entier positif ou nul.';
        } else {
            $form['stock'] = $stock;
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
            'title' => 'Produit introuvable',
            'auth_user' => $this->auth->currentUser(),
            'flash' => null,
        ]);
    }

    /** @return array{nom:string,categorie_id:string,prix:string,stock:string,disponible:int} */
    private function emptyForm(): array
    {
        return ['nom' => '', 'categorie_id' => '', 'prix' => '', 'stock' => '0', 'disponible' => 1];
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
