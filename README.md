# Réseau de médiathèques — PFE Challenge EMC

Application web de gestion d'un réseau de **deux médiathèques de quartier** : catalogue (œuvres, éditions, exemplaires), adhérents et formules d'abonnement, prêts, retours, prolongations, réservations avec file d'attente, pénalités de retard et transferts d'exemplaires entre sites.

**Sujet choisi : sujet 4 — Gestion d'un réseau de médiathèques** (PFE Challenge Education Media Company).

> 🚧 **Projet en cours de réalisation** — échéance : mercredi 2 décembre 2026, 22h00 (heure du Maroc).

## Stack

Symfony 7.4 · PHP 8.3 · MySQL 8.0 · Doctrine ORM + Migrations · Twig + Bootstrap 5 · Docker (PHP-FPM, nginx, MySQL, worker Messenger).

## Lancer le projet

Prérequis : Docker et Docker Compose.

```bash
docker compose up -d --build
docker compose exec php composer demo:reload   # migrations + données de démonstration
```

L'application est disponible sur <http://localhost:8080>.

`composer demo:reload` peut être relancé à tout moment : il **efface** la base de développement et recharge les mêmes données. Les données sont générées avec une graine fixe, et leurs dates sont calculées à partir du jour du chargement.

### Comptes de démonstration

Mot de passe commun : **`demo1234`**. Les comptes existent déjà en base ; la page de connexion arrive avec le niveau 3.

| Compte | Rôle | Ce qu'il permet de voir |
|---|---|---|
| `admin@demo.ma` | Administrateur | Tout le back-office |
| `biblio@demo.ma` | Bibliothécaire | Prêts, retours, réservations, transferts |
| `adherent@demo.ma` | Adhérente (Salma Benali, formule Standard, Talborjt) | 2 prêts en cours, dont 1 en retard ; 2e dans la file d'attente de *Harry Potter* ; *La Peste* à retirer ; historique et pénalités |

### Données de démonstration

- 2 sites : Médiathèque Talborjt et Médiathèque Hay Mohammadi (Agadir) ; 3 formules (Découverte, Standard, Premium).
- **61 œuvres réelles, 293 éditions (283 ISBN réels issus d'Open Library), 692 exemplaires** : littérature française, marocaine, arabe et mondiale en traduction, BD, DVD.
- 150 adhérents, environ 2 600 prêts sur 18 mois (dont des prêts en cours, en retard et prolongés), files d'attente, mises de côté, transferts, pertes, dégradations et pénalités. Toutes ces données sont cohérentes avec le statut des exemplaires (26 invariants testés).
- Provenance et choix : voir `docs/DECISIONS.md`.

### Tests


```bash
docker compose exec php bin/console doctrine:migrations:migrate --env=test --no-interaction
docker compose exec php bin/phpunit
```

Un guide d'installation complet (`INSTALL.md`) sera fourni au niveau 5.

## État d'avancement

| Niveau | Thème | État |
|---|---|---|
| 1 | Modéliser | 🟡 En cours : entités, contraintes, migrations et données de démonstration faites ; back-office à venir |
| 2 | Faire respecter les règles | ⚪ À faire |
| 3 | En faire un produit | ⚪ À faire |
| 4 | S'ouvrir au monde (Open Library) | ⚪ À faire |
| 5 | Livrer (Docker + INSTALL.md) | 🟡 Environnement Docker en place depuis le premier jour ; INSTALL.md à venir |

## Documentation

- [`docs/MODELE.md`](docs/MODELE.md) : modèle de données (diagramme Mermaid) et choix de conception.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) : journal daté des décisions et réponses aux « Questions à trancher ».
- [`docs/enonce/`](docs/enonce/) : énoncé du challenge.
