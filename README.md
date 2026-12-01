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
docker compose exec php bin/console doctrine:migrations:migrate --no-interaction
```

L'application est disponible sur <http://localhost:8080>.

Lancer les tests :

```bash
docker compose exec php bin/console doctrine:migrations:migrate --env=test --no-interaction
docker compose exec php bin/phpunit
```

Un guide d'installation complet (`INSTALL.md`) sera fourni au niveau 5.

## État d'avancement

| Niveau | Thème | État |
|---|---|---|
| 1 | Modéliser | 🟡 En cours : entités, contraintes et migrations faites ; données de démonstration et back-office à venir |
| 2 | Faire respecter les règles | ⚪ À faire |
| 3 | En faire un produit | ⚪ À faire |
| 4 | S'ouvrir au monde (Open Library) | ⚪ À faire |
| 5 | Livrer (Docker + INSTALL.md) | 🟡 Environnement Docker en place depuis le premier jour ; INSTALL.md à venir |

## Documentation

- [`docs/MODELE.md`](docs/MODELE.md) : modèle de données (diagramme Mermaid) et choix de conception.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) : journal daté des décisions et réponses aux « Questions à trancher ».
- [`docs/enonce/`](docs/enonce/) : énoncé du challenge.
