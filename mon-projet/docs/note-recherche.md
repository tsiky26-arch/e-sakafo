# Note de recherche — E-sakafo

Contexte : gestion d’une gargote. Les rôles, parcours et indicateurs ci-dessous sont des choix de conception pour le niveau 1 ; ils restent à confirmer par un test avec les personnes qui utiliseront réellement l’application.

## Authentification et autorisation

### Stockage du mot de passe
Un mot de passe ne se chiffre pas pour être relu : on conserve un hachage adaptatif avec un sel, puis on vérifie la saisie avec la fonction de vérification correspondante. PHP recommande `password_hash()` et un champ suffisamment large pour suivre l’évolution de l’algorithme ; E-sakafo utilise `PASSWORD_DEFAULT` et un champ de 255 caractères. Aucun mot de passe n’est inclus dans le jeu de données.
Sources : [PHP — password_hash](https://www.php.net/manual/en/function.password-hash.php), [NIST SP 800-63B](https://pages.nist.gov/800-63-4/sp800-63b.html).

La recommandation NIST pour une authentification par mot de passe seul fixe une longueur minimale de 15 caractères et recommande d’accepter au moins 64 ; E-sakafo utilise donc cette plage pour les nouveaux comptes. Le hachage courant impose aussi une limite de 72 octets pour éviter qu’un suffixe de mot de passe soit ignoré. Les échecs de connexion sont limités par compte : après cinq erreurs, la connexion est temporairement bloquée pendant 15 minutes ; ces deux seuils sont un choix initial à ajuster, et non des valeurs universelles prescrites par OWASP.
Sources : [NIST SP 800-63B — Memorized Secrets](https://pages.nist.gov/800-63-4/sp800-63b.html), [OWASP — Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html).

### Session ou jeton
Une session conserve l’état d’authentification côté serveur et le navigateur transporte son identifiant ; un jeton autonome signé (par exemple JWT) transporte des données vérifiables et a des contraintes différentes de révocation et de durée de vie. Pour les pages HTML rendues par Flight, une session serveur est le choix le plus simple : cookie HTTP-only, SameSite, Secure en production et renouvellement de l’identifiant après connexion. Les actions POST sont également protégées contre les requêtes CSRF.
Sources : [OWASP — Session Management](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html), [OWASP — JWT Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/JSON_Web_Token_for_Java_Cheat_Sheet.html).

### Authentification et autorisation
L’authentification établit l’identité du compte ; l’autorisation décide si cette identité peut effectuer une action donnée. E-sakafo vérifie les rôles côté serveur dans des middlewares attachés aux routes, et ne considère jamais le masquage d’un bouton comme une protection. L’inscription publique donne uniquement le rôle Utilisateur ; seul un administrateur peut gérer les autres rôles depuis l’écran d’administration.
Sources : [OWASP — Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html), [OWASP — CSRF Prevention](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html).

## Navigation et données

### Routes et adresse inexistante
Une route associe une méthode HTTP et un motif d’URL à une action, ce qui donne une adresse stable à chaque écran. Flight accepte des motifs et des paramètres de route ; les identifiants sont contraints numériquement et les fiches absentes renvoient une page 404 plutôt qu’un résultat vide ou une erreur SQL. Une URL partageable permet aussi de rafraîchir l’écran et de revenir à la liste.
Sources : [FlightPHP — Routing](https://docs.flightphp.com/en/v3/learn/routing), [MDN — HTTP 404](https://developer.mozilla.org/en-US/docs/Web/HTTP/Status/404).

### Pagination, tri et filtres
Charger toutes les lignes devient lent et consomme inutilement la mémoire ; il faut donc filtrer, trier et paginer dans la requête SQL avant de rendre la page. E-sakafo affiche 10 clients ou 20 produits/commandes par page, trie uniquement par colonnes autorisées côté serveur, et garde recherche, filtre, tri et sens dans l’adresse. Les paramètres sont validés puis appliqués avant la pagination ; la taille reste à valider avec les utilisateurs.
Sources : [SQLite — SELECT, ORDER BY et LIMIT/OFFSET](https://www.sqlite.org/lang_select.html), [Material UI — Tables et pagination](https://mui.com/material-ui/react-table/).

### Détail et problème N+1
Le problème N+1 apparaît lorsqu’une première requête charge une liste puis qu’une requête supplémentaire est exécutée pour chaque élément lié. La liste de commandes joint les clients et les auteurs, et le détail charge les lignes et produits en une seule requête groupée. Pour une fiche dont l’identifiant n’existe pas, E-sakafo affiche une page 404.
Sources : [Doctrine ORM — Extra Lazy Associations et chargement des relations](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/working-with-associations.html), [FlightPHP — Routing](https://docs.flightphp.com/en/v3/learn/routing).

## Formulaires, suppression et compte

### Validation et double envoi
Le navigateur aide à saisir les bons formats, mais le serveur doit revérifier présence, type, longueur, choix autorisés et cohérence avant toute écriture. Les erreurs sont affichées près du formulaire sans perdre les champs saisis ; après succès, l’application redirige et affiche un message de confirmation. Le bouton est désactivé pendant l’envoi pour éviter les doubles clics ; une opération métier non idempotente exposée à des reprises réseau nécessiterait en plus une clé d’idempotence côté serveur.
Sources : [OWASP — Input Validation](https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html), [W3C WAI — Notifications de formulaire](https://www.w3.org/WAI/tutorials/forms/notifications/).

### Suppression et données liées
Une suppression logique remplit `deleted_at` et masque le client, le produit ou la commande des listes, sans supprimer son historique. Les commandes gardent leur client et leur prix unitaire historique ; la purge définitive d’un client référencé ou d’un produit présent dans une ligne est refusée. La suppression physique d’une commande archivée supprime ses lignes en cascade. L’archivage d’un produit ou d’un client est réservé au Gestionnaire/Administrateur ; la purge à l’Administrateur.
Sources : [SQLite — Foreign Key Constraints](https://www.sqlite.org/foreignkeys.html), [OWASP — Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html).

### Profil et changements sensibles
Le changement de mot de passe demande le mot de passe actuel. Le profil permet de modifier le nom et l’e-mail, avec re-saisie du mot de passe actuel ; le rôle n’est jamais accepté par ce formulaire. La confirmation de la nouvelle adresse par e-mail n’est pas encore intégrée : elle reste une limite avant une mise en production.
Sources : [OWASP — Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html), [OWASP — Forgot Password Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html).

## Tableau de bord et retours

### Indicateurs et graphique
Pour une gargote, les indicateurs sont le nombre de commandes créées aujourd’hui, le montant des commandes livrées/payées aujourd’hui et le nombre de commandes en attente. L’utilisateur choisit une période maximale de 31 jours ; le nombre de commandes inclut les annulées comme la liste sans filtre et le chiffre d’affaires ne compte que les livrées/payées. Une courbe convient à l’évolution quotidienne dans le temps ; un tableau accessible expose aussi les montants exacts.
Sources : [Chart.js — Line Chart](https://www.chartjs.org/docs/latest/charts/line.html), cahier des charges fourni, section 4 « Tableau de bord ».

### États et messages
Chaque écran doit couvrir succès, erreur, chargement et absence de données ; une liste vide doit expliquer quoi faire ensuite. Les messages sont courts, compréhensibles et donnent une action de résolution sans exposer de trace technique. E-sakafo affiche les retours du serveur, un état vide explicite et un libellé de chargement lors des soumissions.
Sources : [W3C WAI — Notifications de formulaire](https://www.w3.org/WAI/tutorials/forms/notifications/), [W3C WAI — WCAG 2.2](https://www.w3.org/TR/WCAG22/).

## Conception visuelle et recherche utilisateur

### Persona et parcours
Un persona résume un groupe d’utilisateurs, ses objectifs et ses contraintes ; il doit être fondé sur la recherche plutôt que sur une supposition présentée comme un fait. Le parcours envisagé est celui d’un employé au comptoir qui se connecte, retrouve ou crée une fiche puis revient à la liste. Le responsable de gargote et l’administrateur ont des besoins supplémentaires qui seront validés en démonstration.
Sources : [GOV.UK Service Manual — User needs](https://www.gov.uk/service-manual/user-research/start-by-learning-user-needs), [Nielsen Norman Group — Personas](https://www.nngroup.com/articles/persona/).

### Organisation du menu et tri par cartes
Le menu doit nommer les tâches principales avec les mots du métier et éviter les destinations redondantes. Le tri par cartes est une méthode de recherche où les participants regroupent des éléments pour révéler leur modèle mental ; ce n’est pas un tri visuel automatique de la liste de données. Le menu donne accès au tableau de bord, aux clients, produits, commandes et profil ; Comptes et Corbeille sont réservés à l’administrateur.
Sources : [Nielsen Norman Group — Card Sorting](https://www.nngroup.com/articles/card-sorting-definition/), [GOV.UK Design System](https://design-system.service.gov.uk/).

### Charte graphique, grille et typographie
Une charte rassemble couleurs, typographies, composants, règles d’usage et exemples pour garder une interface cohérente. E-sakafo utilise une palette vert foncé/crème, des polices système et des espacements constants ; la charte et la maquette de niveau 2 décrivent les composants, le tableau de bord et le parcours de commande. Ces choix restent à tester avec l’équipe avant de les figer.
Sources : [GOV.UK Design System](https://design-system.service.gov.uk/), [GOV.UK Service Manual — Design](https://www.gov.uk/service-manual/design).

### Contraste et zones tactiles
WCAG 2.2 AA exige un contraste d’au moins 4,5:1 pour le texte courant, avec des exceptions précises pour le grand texte. Le critère de taille minimale des cibles est de 24 × 24 pixels CSS sous conditions ; E-sakafo vise 44 pixels de hauteur pour les contrôles importants afin de les rendre plus faciles à toucher. Les couleurs ne sont pas le seul signal : les messages comprennent aussi un libellé et une icône ou un texte.
Sources : [WCAG 2.2 — Contrast Minimum](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html), [WCAG 2.2 — Target Size Minimum](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html), [WCAG 2.2 — Target Size Enhanced](https://www.w3.org/WAI/WCAG22/Understanding/target-size-enhanced.html).

### Design system et états de composant
Un design system réunit des décisions de conception, des composants réutilisables et leurs règles d’usage afin que les écrans restent cohérents. Pour chaque composant, il faut prévoir au minimum l’état normal, le focus clavier, l’erreur, le succès, le chargement et l’état désactivé. E-sakafo partage boutons, formulaires, notices et tableaux dans une feuille CSS locale.
Sources : [GOV.UK Design System](https://design-system.service.gov.uk/), [W3C WAI — Notifications de formulaire](https://www.w3.org/WAI/tutorials/forms/notifications/).

### Maquette et test utilisateur
Une maquette sert à discuter du parcours et de l’organisation avant de finaliser les écrans ; elle ne prouve pas à elle seule que le parcours convient. Le fichier [maquette-esakafo.svg](./maquettes/maquette-esakafo.svg) présente le socle du niveau 1 et [maquette-niveau-2.svg](./maquettes/maquette-niveau-2.svg) le tableau de bord et le parcours de commande. Le test à mener consiste à demander à un employé et à un gestionnaire de créer, valider, retrouver et annuler une commande, puis à noter les hésitations et erreurs ; aucun test extérieur n’est déclaré réalisé.
Sources : [GOV.UK Service Manual — User needs](https://www.gov.uk/service-manual/user-research/start-by-learning-user-needs), [GOV.UK Design System](https://design-system.service.gov.uk/).

## Limites et points ouverts

- L’inscription et le changement d’e-mail ne vérifient pas encore l’adresse ; l’administrateur initial doit être promu depuis la base par une personne de confiance.
- La réinitialisation par e-mail, les tests utilisateurs extérieurs et le chemin MySQL restent à réaliser ou confirmer.
- Les parcours et indicateurs sont des hypothèses tant qu’ils n’ont pas été testés auprès des utilisateurs réels.
