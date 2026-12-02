# Guide d'installation — Réseau de médiathèques

L'application complète (PHP/Symfony, serveur web nginx, MySQL, worker Messenger) se lance avec **une seule commande**.

## 1. Prérequis

- **Docker** 24 ou plus récent, avec **Docker Compose v2** (`docker compose version`).
- **Git**.
- Ports libres sur la machine : **8080** (application) et **3306** (MySQL). Pour les changer, voir le dépannage.
- Environ 2 Go d'espace disque.

Il n'est **pas** nécessaire d'installer PHP, Composer ou MySQL sur la machine : tout tourne dans les conteneurs.

## 2. Installation

```bash
git clone https://github.com/noujoudaya/mediatheques-emc.git
cd mediatheques-emc
docker compose up -d
```

Le **premier démarrage** prend de 2 à 5 minutes. Le conteneur `php` enchaîne alors, sans intervention :

1. l'installation des dépendances PHP (`composer install`) ;
2. l'attente de MySQL ;
3. l'application des migrations (création des tables) ;
4. le chargement des données de démonstration, **seulement si la base est vide** ;
5. la mise en route : nginx et le worker démarrent une fois les migrations terminées.

Pour suivre la progression :

```bash
docker compose logs -f php      # attendre la ligne « [setup] application prête. »
docker compose ps               # php et database doivent être « healthy »
```

Ouvrir ensuite **<http://localhost:8080>**.

Les démarrages suivants sont rapides, et **les données sont conservées** : elles sont stockées dans le volume Docker `db_data`.

## 3. Comptes de démonstration

Mot de passe commun : **`demo1234`**. Page de connexion : <http://localhost:8080/login>.

| Compte | Rôle | Accès |
|---|---|---|
| `admin@demo.ma` | Administrateur | Back-office complet (<http://localhost:8080/admin>), y compris les sites et les formules |
| `biblio@demo.ma` | Bibliothécaire | Back-office : catalogue, exemplaires, adhérents ; circulation en consultation |
| `adherent@demo.ma` | Adhérente (Salma Benali) | Pas d'accès au back-office (erreur 403) |

## 4. Commandes utiles

Toutes les commandes passent par le conteneur `php` :

```bash
# Lancer les tests automatisés (base de test séparée : mediatheque_test)
docker compose exec php bin/console doctrine:migrations:migrate --env=test --no-interaction
docker compose exec php bin/phpunit

# Réinitialiser les données de démonstration (EFFACE la base de développement)
docker compose exec php composer demo:reload

# Expirer les mises de côté non retirées (à planifier chaque nuit, par exemple avec cron)
docker compose exec php bin/console app:reservations:expire

# Voir les journaux / arrêter / tout supprimer, y compris les données
docker compose logs -f
docker compose down
docker compose down -v
```

## 5. Dépannage

### « port is already allocated » (port déjà utilisé)
Un autre programme utilise le port 8080 ou 3306. Choisissez d'autres ports au lancement :

```bash
HTTP_PORT=8090 MYSQL_HOST_PORT=3307 docker compose up -d
```

L'application est alors disponible sur <http://localhost:8090>.

### La base de données n'est pas prête / la page ne répond pas
Au premier démarrage, MySQL s'initialise puis les migrations s'exécutent, ce qui peut prendre quelques minutes. Pour suivre l'avancement :

```bash
docker compose ps                 # « database » doit être « healthy », puis « php »
docker compose logs database      # initialisation de MySQL
docker compose logs php           # étapes [setup]
```

Si le conteneur `php` affiche « base de données injoignable », relancez-le avec `docker compose restart php`. Si le problème persiste, repartez d'une base neuve : `docker compose down -v` puis `docker compose up -d`. **Attention : cela efface les données.**

### Erreurs de permissions (dossier `var/`, `vendor/`, « Permission denied »)
Le conteneur travaille sous l'UID/GID **1000** pour que les fichiers créés vous appartiennent. Si votre utilisateur a un autre UID (`id -u`), reconstruisez l'image avec le vôtre :

```bash
export UID GID=$(id -g)      # UID est en lecture seule dans bash : on l'exporte tel quel
docker compose up -d --build
```

En dernier recours, rendez le dossier `var/` accessible en écriture : `chmod -R a+rwX var/`.

Sous Linux avec SELinux (Fedora, RHEL), si les fichiers montés sont refusés, vérifiez avec `getenforce` et consultez les journaux du conteneur.

### Repartir de zéro
```bash
docker compose down -v      # supprime les conteneurs ET les données
docker compose up -d        # réinstalle tout, données de démonstration comprises
```
