# Réseau de médiathèques — PFE Challenge EMC

Application web de gestion d'un réseau de **deux médiathèques de quartier** : catalogue (œuvres, éditions, exemplaires), adhérents et formules d'abonnement, prêts, retours, prolongations, réservations avec file d'attente, pénalités de retard et transferts d'exemplaires entre sites.

**Sujet choisi : sujet 4 — Gestion d'un réseau de médiathèques** (PFE Challenge Education Media Company).

> 🚧 **Projet en cours de réalisation** — échéance : mercredi 2 décembre 2026, 22h00 (heure du Maroc).

## Stack

Symfony 7.4 · PHP 8.3 · MySQL 8.0 · Doctrine ORM + Migrations · Twig + Bootstrap 5 · Docker (PHP-FPM, nginx, MySQL, worker Messenger).

## Lancer le projet

Prérequis : Docker et Docker Compose.

```bash
docker compose up -d
```

Cette seule commande installe les dépendances, applique les migrations et charge les données de démonstration si la base est vide. Le premier démarrage prend de 2 à 5 minutes. Voir [`INSTALL.md`](INSTALL.md) pour le guide complet et le dépannage.

L'application est disponible sur <http://localhost:8080>.

`docker compose exec php composer demo:reload` peut être relancé à tout moment : il **efface** la base de développement et recharge les mêmes données. Les données sont générées avec une graine fixe, et leurs dates sont calculées à partir du jour du chargement.

### Comptes de démonstration

Mot de passe commun : **`demo1234`**. Connexion : <http://localhost:8080/login>. Back-office : <http://localhost:8080/admin> (bibliothécaire ou administrateur).

| Compte | Rôle | Ce qu'il permet de voir |
|---|---|---|
| `admin@demo.ma` | Administrateur | Tout le back-office, y compris les sites et les formules |
| `biblio@demo.ma` | Bibliothécaire | Back-office : catalogue, exemplaires, adhérents ; circulation en consultation |
| `adherent@demo.ma` | Adhérente (Salma Benali, formule Standard, Talborjt) | Pas d'accès au back-office (403). Ses données : 2 prêts en cours, dont 1 en retard ; 2e dans la file d'attente de *Harry Potter* ; *La Peste* à retirer (espace adhérent au niveau 3) |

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


## État d'avancement

| Niveau | Thème | État |
|---|---|---|
| 1 | Modéliser | ✅ Fait : 17 entités, contraintes en base, migrations, données de démonstration réelles et cohérentes, back-office EasyAdmin (connexion, rôles) |
| 2 | Faire respecter les règles | ✅ Fait (hors transferts, pertes et dégradations) : prêt, retour, prolongation, réservation, annulation, expiration (`app:reservations:expire`) ; transactions et verrous ; 31 tests de règles |
| 3 | En faire un produit | ✅ Fait (statistiques de rotation hors périmètre) : comptes et rôles, catalogue public avec recherche et filtres, fiche et réservation, espace adhérent (prolonger, annuler, historique, pénalités), tableau de bord du back-office, page 403 |
| 4 | S'ouvrir au monde (Open Library) | 🟡 Partiel : import à l'unité par ISBN dans le back-office (aperçu, doublons, fiche « à vérifier »), tests avec `MockHttpClient`. **Import par lot (Messenger) : à faire** |
| 5 | Livrer (Docker + INSTALL.md) | ✅ Fait : `docker compose up -d` installe tout (dépendances, migrations, données de démo si la base est vide) ; [`INSTALL.md`](INSTALL.md) ; testé sur un clone neuf |

## Côté adhérent (niveau 3)

- **Accueil** : bandeau photo pleine largeur avec la citation de Descartes, section « À propos » avec trois chiffres tirés de la base, nouveautés, documents par catégorie (Livres, BD, DVD), pied de page avec les deux sites.
- **Catalogue** (`/catalogue`) : recherche par titre, auteur ou ISBN, filtres par type et par site, couvertures Open Library, disponibilité par site, pagination.
- **Fiche** (`/catalogue/{id}`) : détails, exemplaires par site, bouton « Réserver » avec choix du site de retrait.
- **Mon compte** (`/mon-compte`) : prêts (retard, prolongation), réservations (position dans la file, annulation), historique, pénalités impayées.
- Les refus des règles métier s'affichent en messages français.

## Import Open Library (niveau 4)

Back-office → **Importer par ISBN** (`/admin/import-isbn`) : saisie d'un ISBN-10 ou ISBN-13, clé de contrôle vérifiée sans appel réseau, puis aperçu de la notice Open Library (titre, auteurs, éditeur, année, couverture). Le bibliothécaire clique « Créer la fiche ».
- ISBN déjà au catalogue : les écarts catalogue / Open Library sont affichés et rien n'est créé.
- Champs absents : la fiche est créée avec le statut « à vérifier » (`TO_REVIEW`).
- À faire : l'import par lot asynchrone (Messenger).

## Règles métier (niveau 2)

Services `LoanService` et `ReservationService` (`src/Service/`) : quotas de la formule, blocages (abonnement expiré, compte suspendu, impayés ≥ 20 MAD), pénalité de retard plafonnée, file d'attente avec mise de côté de 5 jours, prolongation refusée si quelqu'un attend. Chaque opération s'exécute dans une transaction avec verrous `PESSIMISTIC_WRITE`.

À planifier chaque nuit : `docker compose exec php bin/console app:reservations:expire`.

## Back-office

EasyAdmin, sur `/admin`, réservé aux bibliothécaires et aux administrateurs :
- **catalogue** : œuvres, éditions (couverture, qualité de notice), exemplaires, contributeurs, avec recherche et filtres (statut, site, langue, type) ;
- **adhérents et formules** : la création d'un adhérent crée aussi son compte de connexion ;
- **circulation en consultation seule** (prêts avec l'état « en retard de N jours », réservations, transferts, pénalités). Elle ne se modifie qu'au travers des règles métier (niveau 2) ;
- le statut d'un exemplaire n'est jamais saisi à la main, et rien n'est supprimé physiquement (voir `docs/DECISIONS.md`).

## Crédits photos

Photos de l'accueil sous [licence Unsplash](https://unsplash.com/license) (usage libre, sans attribution obligatoire) :
- bandeau : rayonnages de livres, <https://images.unsplash.com/photo-1507842217343-583bb7270b66> (`assets/images/hero-bibliotheque.jpg`) ;
- « À propos » : allée de bibliothèque éclairée par des ampoules, <https://images.unsplash.com/photo-1481627834876-b7833e8f5570> (`assets/images/a-propos.jpg`).

## Documentation

- [`docs/MODELE.md`](docs/MODELE.md) : modèle de données (diagramme Mermaid) et choix de conception.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) : journal daté des décisions et réponses aux « Questions à trancher ».
- [`docs/enonce/`](docs/enonce/) : énoncé du challenge.
