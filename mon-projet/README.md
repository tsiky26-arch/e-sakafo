# E-sakafo

Application web de gestion pour une gargote, construite avec [FlightPHP](https://docs.flightphp.com), PHP et SQLite (migrations MySQL fournies).

## Pré-requis et démarrage

- PHP 8.2+ recommandé
- Composer
- Extensions PHP `pdo_sqlite` et `json`

Depuis `e-sakafo/mon-projet` :

```bash
composer install
if [ ! -f app/config/config.php ]; then cp app/config/config_sample.php app/config/config.php; fi
php runway migrate
composer start
```

Ouvrir `http://localhost:8000/inscription`, créer un compte puis se connecter. Les migrations créent les tables et quelques clients de démonstration. Pour ajouter les produits et commandes de démonstration, exécuter `sqlite3 database.sqlite < database/seed.sql` depuis la racine du projet. Ce jeu de données ne crée pas de compte ni de mot de passe de démonstration.

### Créer le premier administrateur

L’inscription publique ne permet pas de choisir un rôle privilégié. Après avoir créé un compte, une personne de confiance peut lui attribuer le premier rôle administrateur depuis le répertoire du projet :

```bash
php -r '$db = new PDO("sqlite:database.sqlite"); $email = strtolower(trim(readline("E-mail du compte inscrit à promouvoir : "))); $stmt = $db->prepare("UPDATE users SET role = ? WHERE email = ?"); $stmt->execute(["administrateur", $email]); if ($stmt->rowCount() !== 1) { fwrite(STDERR, "Aucun compte modifié.\n"); exit(1); } echo "Administrateur configuré.\n";'
```

Le compte promu pourra ensuite attribuer les rôles Utilisateur, Gestionnaire ou Administrateur depuis **Comptes**. Ne pas exposer l’accès au terminal ou à la base de production. Les routes de gestion et d’administration sont contrôlées côté serveur.

## Périmètre livré

- Inscription, connexion et déconnexion avec session régénérée ; mots de passe hachés et limitation temporaire des tentatives de connexion.
- **Utilisateurs :** inscription, connexion, déconnexion, mots de passe hachés, limitation temporaire des tentatives, profil et changement du mot de passe avec vérification de l’ancien.
- **Clients :** liste filtrable et paginée côté serveur, détail, création, modification et archivage logique ; une commande conserve son client.
- **Produits :** catégories, détail, recherche, tri, filtre, prix entier en ariary, stock et disponibilité ; écriture réservée aux Gestionnaires et Administrateurs.
- **Commandes :** création et modification de brouillons avec plusieurs lignes, recherche, tri, filtres de statut/date/catégorie, droits par propriétaire, validation et livraison par rôle, réservation de stock à la validation, annulation et archivage.
- **Historique :** le prix unitaire est copié dans chaque ligne ; les totaux sont recalculés côté serveur. Les clients, produits et commandes sont archivés par défaut. La purge définitive est réservée à l’Administrateur, protégée par les clés étrangères et précédée d’une confirmation.
- **Tableau de bord :** indicateurs du jour, période choisie jusqu’à 31 jours et graphique quotidien des commandes livrées.
- **Protection :** jetons CSRF, validation serveur et conservation de saisie, états vides, erreurs près des champs, messages accessibles et retour visuel à l’envoi.
- **Documentation visuelle :** [`docs/charte-graphique.md`](docs/charte-graphique.md), [`docs/maquettes/maquette-niveau-2.svg`](docs/maquettes/maquette-niveau-2.svg), [`docs/modele-donnees-niveau-2.svg`](docs/modele-donnees-niveau-2.svg) et [`docs/note-recherche.md`](docs/note-recherche.md).

La réinitialisation du mot de passe par e-mail, la vérification d’adresse e-mail et l’essai du parcours par une personne extérieure ne sont pas inclus ou restent à confirmer. Les migrations MySQL sont présentes mais le parcours MySQL n’a pas encore été testé.

## Vérifications

```bash
composer test
composer analyse
```

---

## Base technique FlightPHP

Le projet utilise le squelette FlightPHP pour le démarrage, l’injection de dépendances, Twig, les sessions et Runway. Les règles de sécurité et de contribution figurent dans [`AGENTS.md`](AGENTS.md) et [`SECURITY.md`](SECURITY.md).

### Quick start du squelette d’origine

Les sections suivantes décrivent les conventions FlightPHP conservées dans le dépôt ; pour lancer E-sakafo, suivre les commandes de démarrage ci-dessus.

### Who this is for

| You… | Start here |
|------|------------|
| Want to code the app yourself | [How you work day to day](#how-you-work-day-to-day) → [Flight docs ↔ this skeleton](#flight-docs--this-skeleton) |
| Use any AI coding agent | Same as above, then root **`AGENTS.md`** and **`SECURITY.md`** |
| Are comparing to older Flight demos | [Flight docs ↔ this skeleton](#flight-docs--this-skeleton) |

---

## Project structure

```
project-root/
├── README.md             # You are here (humans first)
├── AGENTS.md             # Root AI instructions (source of truth)
├── SECURITY.md           # Security policy (secrets, headers, reporting)
├── public/index.php      # Web entry only
├── app/
│   ├── config/           # bootstrap, routes, services + config_sample.php
│   ├── Utils/            # Config, Env, DatabaseFactory + AGENTS.md
│   ├── Controller/       # App\Controller\* + AGENTS.md
│   ├── Middleware/       # App\Middleware\* + AGENTS.md
│   ├── Model/            # App\Model\* + AGENTS.md
│   ├── Repository/       # Requêtes de lecture/écriture des entités métier
│   ├── commands/         # Runway CLI + AGENTS.md
│   ├── views/            # Twig + AGENTS.md
│   ├── cache/
│   └── log/
├── migrations/           # SQL + AGENTS.md
├── database/             # schema.sql et seed.sql SQLite
├── docs/                 # Maquettes, modèle et note de recherche
└── tests/                # PHPUnit + AGENTS.md
```

Namespaces are **`App\…`** (PascalCase folders: `Controller`, not `controllers`). Framework code stays **`flight\…`**.

---

## How you work day to day

You do not need an AI tool. The loop is:

1. **Route** — add a line in `app/config/routes.php`
2. **Controller** — class under `app/Controller/` with constructor injection
3. **View or JSON** — Twig under `app/views/`, or `$this->app->json(...)`
4. **Database (optional)** — migration in `migrations/`, model under `app/Model/`, inject `SimplePdo`

### Minimal controller

```php
namespace App\Controller;

use flight\Engine;

class HelloController
{
    private $app;

    public function __construct(Engine $app)
    {
        $this->app = $app;
    }

    public function index(): void
    {
        $this->app->render('welcome', [
            'message' => 'Hello from a controller',
        ]);
    }
}
```

```php
// app/config/routes.php
$router->get('/hello', [HelloController::class, 'index']);
```

Dice builds the controller and injects the **same** `Engine` instance used at boot (see `app/config/services.php`). That matches Flight’s dependency-injection and unit-testing guidance: prefer `$app` / injected services over the static `Flight::` facade in application classes.

### Configuration

Three layers:

1. **`.env`** — secrets and deploy overrides (`DB_PASSWORD`, `APP_ENV`, Docker)
2. **`app/config/config.php`** — structured **literal** defaults (safe for `runway config:set`)
3. **Bootstrap merge** — mapped env keys win when set (`App\Utils\Config::mergeEnv`)

| Task | Where |
|------|--------|
| Local defaults / non-secret flags | `config.php` or `php runway config:set …` |
| Secrets / production | `.env` (gitignored) |
| Read file config | `php runway config:get` |

Do **not** put `$_ENV[...]` expressions inside `config.php`. Runway rewrites that file as static PHP and would bake resolved values (including secrets) into the file.

Full env→config map: **`AGENTS.md`**.

### Useful commands

| Command | Purpose |
|---------|---------|
| `composer start` | PHP built-in server on port 8000 |
| `composer test` | PHPUnit |
| `composer analyse` | PHPStan level 8 |
| `composer check` | PHPUnit + PHPStan |
| `php runway migrate` | Apply migrations for active driver (`.sql` / `.mysql.sql`) |
| `php runway --help` | List CLI commands |
| `php runway config:get` / `config:set` | File config helpers |

Only rely on commands that actually appear in `php runway --help` for your install.

---

## Stack (this skeleton’s defaults)

| Concern | Choice | Why this default |
|---------|--------|------------------|
| Framework | [flightphp/core](https://docs.flightphp.com) (`Engine`, `SimplePdo`) | Long-term Flight APIs |
| DI | [Dice](https://docs.flightphp.com/en/v3/learn/dependency-injection-container) + Engine substitutions | Testable controllers; official DI pattern |
| Views | [Twig](https://twig.symfony.com/) | Wide ecosystem; `$app->render()` is mapped to Twig |
| Models | [ActiveRecord](https://docs.flightphp.com/awesome-plugins/active-record) | One model story |
| DB connection | [`SimplePdo`](https://docs.flightphp.com/en/v3/learn/simple-pdo) | Preferred over deprecated PdoWrapper |
| Sessions | [flightphp/session](https://docs.flightphp.com/awesome-plugins/session) | Injectable; avoid raw `$_SESSION` |
| CLI | [Runway](https://docs.flightphp.com/awesome-plugins/runway) | Migrations + scaffolding host |
| Debugger | Tracy (+ tracy-extensions in dev) | Error UX in development |

These are **deliberate product defaults for the official starter**, not the only way to use Flight. A micro app can still be a single file and `Flight::route()` — that path is documented in core docs / zip installs, not duplicated here.

---

## Flight docs ↔ this skeleton

Docs teach the **framework**. The skeleton fixes an **application shape** so copy-paste from tutorials does not fight the tree. When they differ, **prefer this repository’s layout for code you add under `app/`**, and use docs for method names, options, and plugins.

| Topic | Docs often show | This skeleton expects |
|-------|-----------------|------------------------|
| Entry / demo style | `Flight::route(...)`, sometimes one-file | `public/index.php` → bootstrap → `routes.php` + controllers |
| App handle | `Flight::…` static facade | Inject `flight\Engine $app` in controllers/middleware; bootstrap may still call `Flight::app()` |
| Controllers | Various namespaces / ad hoc classes | `App\Controller\…` → `app/Controller/` |
| Routing file | Inline in index or mixed | All HTTP routes in `app/config/routes.php` |
| Views | Built-in PHP views, Latte examples, etc. | **Twig only** under `app/views/`; `$app->render('name', $data)` |
| Database helper | Older **PdoWrapper** examples still around | **`SimplePdo`** (PdoWrapper is deprecated as of core 3.18) |
| Models | Raw SQL, or ActiveRecord in plugin docs | ActiveRecord under `App\Model\`; connection is SimplePdo |
| Config | Arrays, env snippets, register() | Literal `config.php` + `.env` overlay; inject `App\Utils\Config` |
| DI | Optional / several containers | Dice wired in `services.php` with **Engine substitutions** |
| Testing | Construct controller with `new Engine()` + mocks | Same idea; see `tests/Unit/` and the [unit testing guide](https://docs.flightphp.com/en/v3/guides/unit-testing) |

**Reading docs without fighting the skeleton**

1. Learn the API from docs (`request()`, `json()`, `route` patterns, middleware `before`, ActiveRecord methods, SimplePdo helpers).
2. Place new code in this tree (`Controller`, `Middleware`, `Model`, `views`, `routes.php`, `services.php`).
3. Prefer constructor injection over new static `Flight::` calls inside app classes.
4. If a doc example uses `Flight::db()` or `Flight::render()`, the equivalent here is usually injected `SimplePdo` / `$this->app->render()` (render is already mapped to Twig).

**Where docs and skeleton already agree**

Flight’s own [unit testing guide](https://docs.flightphp.com/en/v3/guides/unit-testing) steers away from `Flight::` globals toward `Engine` injection and DI — the same stance this skeleton takes for `app/` code. Short facade examples in learn pages remain valid for quick experiments; they are not the house style for this starter.

**Docs site updates**

Install / structure pages on docs.flightphp.com should stay in sync with this README (especially `App\` namespaces and Twig/SimplePdo defaults) whenever the skeleton ships a breaking layout change. Until then, **this README is the source of truth for create-project layout**.

---

## AI-assisted development (optional)

Nothing in the runtime requires an AI tool. There is **no create-project question** about which assistant you use.

This repo standardizes on the open **`AGENTS.md`** convention only (no separate Copilot / Cursor / Gemini / Windsurf rule files):

| File | Role |
|------|------|
| **[AGENTS.md](AGENTS.md)** | Root rules + **routing table** to scoped files |
| **`app/**/AGENTS.md`**, **`migrations/AGENTS.md`**, **`tests/AGENTS.md`** | Light, area-specific tips (controllers, Twig, Runway, …) loaded when working in that tree |
| **[SECURITY.md](SECURITY.md)** | Secrets, headers, XSS/SQL, reporting — keep security deliberate and separate |

If you use an AI assistant:

1. Point it at root **`AGENTS.md`** (and let it follow links to scoped files when editing those folders).
2. Prefer [docs.flightphp.com](https://docs.flightphp.com) and MCP `https://mcp.flightphp.com/mcp`.
3. Verify APIs under `vendor/flightphp/core` — do not invent Flight methods.
4. **Project AGENTS / SECURITY win** over generic training data.
5. After application-code changes: add/update unit tests and run **`composer check`** (PHPUnit + PHPStan level 8).

Hand-written and AI-generated code should look the same: one controller style, one config path, one view layer.

---

## First customization checklist

1. Add a route in `app/config/routes.php`
2. Add `app/Controller/YourController.php` (constructor injection)
3. Add a Twig template under `app/views/` **or** return JSON from the controller
4. For DB: SQL file in `migrations/` (`.sql` for SQLite, `.mysql.sql` for MySQL), `php runway migrate`, model in `app/Model/`, inject `SimplePdo`
5. After code changes: add/update tests, then run `composer check` (PHPUnit + PHPStan level 8)

---

## License

MIT — see [LICENSE](LICENSE).
