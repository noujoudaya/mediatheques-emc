# Journal des décisions et hypothèses

Format : date, décision, justification. Les entrées sont ajoutées au fil du projet, jamais réécrites. Une décision révisée fait l'objet d'une nouvelle entrée qui renvoie à l'ancienne.

---

## 2026-11-30 — Réception de l'énoncé
Énoncé reçu par email le 30/11.

## 2026-12-01 — Choix du sujet 4 (Médiathèques)
J'ai lu les quatre sujets en entier avant de choisir. Le sujet 4 me permet de livrer les 5 niveaux avec soin dans le temps imparti. La difficulté se trouve dans la modélisation (œuvre/édition/exemplaire), la file de réservation et la concurrence entre deux sites, plutôt que dans l'intégration d'une API lourde. Le domaine est aussi proche de celui d'EMC : un catalogue, de la recherche, des comptes et des données enrichies par une source externe.

## 2026-12-01 — Stack et méthode
- Développement « Docker d'abord » : l'application tourne dans Docker dès le premier commit. Le niveau 5 se construit donc en continu et n'est pas reporté à la fin.
- Règles métier dans des services dédiés, testées avec une horloge injectée (`ClockInterface` / `MockClock`) pour tester les retards sans attendre.
- Back-office avec EasyAdmin, pour consacrer le temps aux règles et au produit.

## 2026-12-01 — Implémentation du modèle : trois champs ajoutés
En codant les entités, trois champs absents du diagramme initial se sont révélés nécessaires. Ils sont ajoutés à `docs/MODELE.md` :
- `Reservation.pickupSite` : la réponse à la question 2 suppose que l'adhérent choisit son site de retrait. Il faut donc le stocker.
- `Transfer.fromSite` et `Transfer.toSite` : un transfert de rééquilibrage n'a pas de réservation dont on pourrait déduire la destination. L'origine sert à l'historique.
- `Transfer.status` prend deux valeurs : `IN_TRANSIT` (envoi immédiat) et `RECEIVED`.

`Loan.activeCopyId` est mappé côté Doctrine comme une relation vers `Copy` (et non comme un simple entier). La colonne et l'index unique sont identiques en base. Doctrine renseigne la valeur au moment de l'INSERT, ce qui évite d'avoir à connaître l'identifiant de l'exemplaire à l'avance, et la colonne gagne une clé étrangère.

## 2026-12-01 — Données de démonstration : un catalogue réel
- **61 œuvres choisies à la main** (`tools/catalogue/works.php`) : littérature française, marocaine et maghrébine, arabe et mondiale en traduction, bandes dessinées et DVD. Les titres, auteurs et résumés sont saisis à la main.
- **293 éditions, dont 283 avec un ISBN réel.** Elles proviennent d'Open Library (`tools/catalogue/build.php`, exécuté une fois). Le résultat est versionné dans `src/DataFixtures/data/catalogue.json`, et les fixtures se chargent donc sans réseau. Aucun ISBN n'a été écrit de mémoire, pour éviter les ISBN plausibles mais faux. Le seul ISBN ajouté à la main (édition illustrée de Harry Potter) est vérifié par le script.
- Filtrage du bruit d'Open Library : auto-édition (préfixe 979-8, « Independently Published »), éditeurs inconnus, sommes de contrôle invalides. Les doublons d'œuvres sont fusionnés. La langue est déduite de l'éditeur quand elle manque.
- Traducteurs et illustrateurs : lus dans les données d'Open Library. Trois traductions françaises sont saisies à la main parce qu'elles sont uniques et connues : Ben Jelloun pour *Le Pain nu*, Durand pour *Cent ans de solitude*, Ménard pour *Harry Potter*.
- **Les DVD n'ont pas d'ISBN** (ils utilisent un code EAN) : `isbn = NULL`. Pour un DVD, l'année de l'édition est celle de la sortie du film, et l'éditeur n'est renseigné que s'il est connu avec certitude.
- L'objectif d'environ 300 éditions est presque atteint (293) sans données inventées. Les titres marocains récents ont peu d'éditions référencées sur Open Library.

## 2026-12-01 — Cotisations annuelles et comptes de démonstration
- Cotisations annuelles (hypothèse, non précisée par l'énoncé) : Découverte **50 MAD**, Standard **100 MAD**, Premium **200 MAD**.
- Comptes de démonstration, avec le mot de passe `demo1234` : `admin@demo.ma` (administrateur, qui a aussi le rôle de bibliothécaire), `biblio@demo.ma` (bibliothécaire) et `adherent@demo.ma` (adhérente Salma Benali, formule Standard, site Talborjt).
- Les 149 autres adhérents ont des adresses en `@example.org`, un domaine réservé à la documentation, pour qu'aucun courriel réel ne puisse être visé. Trois noms sur quatre sont marocains. Environ 8 % des abonnements sont expirés et 4 % des comptes suspendus, pour montrer les blocages.
- Numéro de carte : préfixe du site de rattachement suivi d'un numéro séquentiel (`TAL-00001`, `HAM-00001`).

## 2026-12-01 — Exemplaire en transit : site de rattachement
Pendant un transfert, `Copy.site` reste le **site de départ**. Il ne devient le site d'arrivée qu'à la **réception** (`Transfer.status = RECEIVED`). Le site « actuel » est donc toujours celui où l'exemplaire a été vu pour la dernière fois, et la destination se lit dans `Transfer.toSite`.

## 2026-12-01 — Historique de circulation simulé
Les fixtures ne tirent pas les statuts au hasard. Elles construisent pour chaque exemplaire une chronologie (historique, puis présent) qui respecte, à la date de chaque événement, les règles de ce journal : quotas, blocage à partir de 20 MAD d'impayés, abonnement valide, pas de prolongation si une réservation attend, mise de côté de 5 jours, pénalité de retard égale au nombre de jours de retard multiplié par le tarif, et plafonnée. 26 invariants sont vérifiés par `tests/DataFixtures/FixturesConsistencyTest.php`.

## 2026-12-01 — Authentification : formulaire de connexion natif de Symfony
**Choix : `form_login`, l'authentificateur intégré à Symfony, avec session.** Pas d'authentificateur personnalisé ni de jetons JWT.
- L'application est rendue côté serveur (Twig). Une session avec cookie est le mécanisme naturel, et une API sans état (JWT) n'apporterait rien ici.
- `form_login` gère la vérification du mot de passe, le CSRF, la redirection vers la page demandée et le message d'erreur. Écrire un authentificateur à la main ajouterait du code à maintenir sans bénéfice.
- Protections ajoutées : limitation à 5 tentatives par minute (`login_throttling`), mots de passe hachés (`auto`, c'est-à-dire bcrypt ou argon2), CSRF sans état (vérification de l'en-tête `Origin` : configuration par défaut de Symfony 7.4).
- Rôles : `ROLE_ADMIN` hérite de `ROLE_LIBRARIAN`, qui hérite de `ROLE_USER` ; `ROLE_MEMBER` hérite de `ROLE_USER`. `/admin` exige `ROLE_LIBRARIAN`, à deux niveaux : `access_control` et `#[IsGranted]` sur chaque contrôleur. Un test par mutation a montré que l'attribut posé sur le seul tableau de bord ne protège pas les pages CRUD d'EasyAdmin 5.

## 2026-12-01 — Back-office : ce qui se modifie, et où
- **Circulation en consultation seule** (prêts, réservations, transferts, pénalités). Ces données ne changeront qu'au travers des services métier, qui appliquent les règles dans une transaction.
- **Statut et site d'un exemplaire non modifiables à la main.** Ils découlent des prêts, des retours et des transferts. Le site et l'édition sont choisis à la création, puis figés.
- **Pas de suppression physique**, quelle que soit l'entité. Elle casserait l'historique (prêts, statistiques) ou serait refusée par les clés étrangères. Un exemplaire sort de la circulation par son statut (perdu, abîmé).
- **Sites et formules** : consultables par les bibliothécaires, modifiables par l'administrateur seul, car les formules fixent les règles de prêt.
- **Adhérent créé au back-office** : son compte de connexion est créé en même temps, avec un mot de passe aléatoire que personne ne connaît. Il ne peut pas se connecter tant qu'un mot de passe ne lui a pas été attribué. La procédure de première connexion ou de réinitialisation n'est pas prévue dans le périmètre du challenge.

## 2026-12-02 — Niveau 2 : précisions sur les règles implémentées
- **Jour de retard entamé = dû** : un retour 1 heure après l'échéance coûte 1 jour. Pénalité = tarif journalier de la formule × jours, plafonnée au prix de remplacement, calculée au retour.
- **Abonnement valable jusqu'au dernier jour inclus.** La comparaison porte sur des dates calendaires, indépendamment du fuseau horaire.
- **File d'attente** : premier arrivé, premier servi (`createdAt`), parmi les réservations dont le site de retrait est celui où l'exemplaire est rendu. Les transferts vers l'autre site sont hors du périmètre livré : une réservation dont le seul exemplaire disponible est dans l'autre site reste en attente.
- **La prolongation applique aussi les blocages** (compte suspendu, abonnement expiré, impayés), conformément à la règle « Blocage ».
- **Transactions** : un helper `Transaction` remplace `wrapInTransaction()`. Doctrine ferme l'EntityManager sur toute exception, y compris une simple violation de règle. Toutes les vérifications sont faites avant la moindre modification, donc l'annulation (rollback) suffit.
- **Verrous** dans un ordre fixe pour éviter les interblocages : édition (mutex de la file), puis exemplaire, puis adhérent.

---

## 2026-12-02 — Niveau 4 : import Open Library à l'unité

- **API utilisée** : `GET https://openlibrary.org/api/books?bibkeys=ISBN:…&format=json&jscmd=data` (vérifiée le 2 décembre 2026). Une seule requête renvoie titre, auteurs, éditeurs, date et couverture. Un ISBN inconnu renvoie `{}`. Client HTTP dédié : User-Agent descriptif (nom du projet et dépôt, comme le demande Open Library), délai de 5 s. Une panne devient un message français, sans erreur 500.
- **ISBN vérifié localement** (clé ISBN-10 modulo 11, ISBN-13 pondéré 1/3) avant tout appel réseau. Un ISBN-10 est converti en ISBN-13, la forme stockée : `2070360024` et `9782070360024` désignent donc le même livre, ce qui permet de repérer les doublons.
- **Écart avec la question 5** : l'aperçu n'est pas un formulaire prérempli. Le bibliothécaire voit l'aperçu, clique « Créer la fiche », puis arrive sur le formulaire d'édition de la fiche créée pour la compléter. Cela suffit, et c'est plus simple à tester.
- **Doublon** : l'écran montre les écarts (titre, auteurs, éditeur, année) et **ne crée rien**, ne modifie rien. Reprendre une valeur se fait à la main dans le formulaire de l'édition : pas de fusion automatique, le catalogue reste la source de vérité. La contrainte unique sur `isbn` couvre aussi deux imports simultanés.
- **`TO_REVIEW`** dès qu'il manque les auteurs, l'éditeur, l'année ou la couverture. Une notice sans titre est traitée comme introuvable.
- **Œuvre** : une édition dont le titre et le premier auteur correspondent à une œuvre existante s'y rattache (FRBR). Sinon une œuvre est créée, de type « livre » (l'API ne distingue pas roman et BD). Les contributeurs sont réutilisés par nom.
- **Langue** : `jscmd=data` ne la fournit pas, donc elle vaut `fr` par défaut (catalogue majoritairement francophone) et le bibliothécaire la corrige si besoin.
- **Import par lot (Messenger) : à faire**, faute de temps.

## Questions à trancher

### 1. Deux éditions d'un même roman sont-elles la même œuvre ?
**Oui, la même œuvre, mais deux éditions distinctes.** Le modèle sépare `Work` (création intellectuelle), `Edition` (publication, ISBN, éditeur, langue) et `Copy` (exemplaire physique). Une traduction est une édition de la même œuvre, avec un traducteur rattaché à l'édition.
Conséquences :
- la **réservation porte sur l'édition**, car un lecteur qui demande la version française ne veut pas l'original anglais ;
- les **statistiques** (plus empruntés, jamais empruntés) se calculent par œuvre **et** par édition.
*Limite assumée* : pas de réservation « n'importe quelle édition ». Ce serait une évolution possible.

### 2. Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?
**Oui. C'est l'intérêt même d'un réseau.** L'adhérent choisit son site de retrait. Si un exemplaire est disponible à l'autre site, la réservation crée immédiatement un **transfert** (`Transfer`, motif `RESERVATION`), et l'exemplaire passe `IN_TRANSIT`. À sa réception, il passe `ON_HOLD` et la réservation passe `READY`.
Si un exemplaire est déjà disponible au site de retrait choisi, la réservation est refusée avec le message « disponible en rayon » : rien n'est à mettre de côté.

### 3. Combien de temps un document réservé reste-t-il mis de côté une fois revenu ?
**5 jours calendaires**, à compter de son arrivée **au site de retrait** (le temps de transfert n'est pas décompté). La valeur est un paramètre de configuration (`app.hold_days`).
À expiration, la commande `app:reservations:expire` (planifiée chaque nuit) passe la réservation à `EXPIRED`. L'exemplaire est alors attribué au suivant dans la file, ou redevient `AVAILABLE` si personne n'attend.

### 4. Comment représenter les auteurs multiples, les traducteurs, les illustrateurs ?
Une entité **`Contributor`** (personne) et deux tables de liaison porteuses d'attributs :
- `WorkContribution(work, contributor, role ∈ {AUTHOR, DIRECTOR}, position)` ;
- `EditionContribution(edition, contributor, role ∈ {TRANSLATOR, ILLUSTRATOR}, position)`.
L'auteur appartient à l'œuvre, quelle que soit l'édition. Le traducteur et l'illustrateur dépendent de l'édition. `position` conserve l'ordre de citation. Une même personne peut avoir plusieurs rôles (un auteur qui illustre son propre album).

### 5. Que faire quand Open Library renvoie des données incomplètes ou différentes de celles du catalogue ?
- **Le catalogue reste la source de vérité.** Un import ne remplace jamais une donnée existante sans validation.
- **Création à l'unité** : l'ISBN (somme de contrôle vérifiée localement) donne un aperçu de la notice, puis le bibliothécaire valide la création et complète la fiche dans le formulaire d'édition. Les champs absents restent vides et la fiche passe `TO_REVIEW` (voir l'entrée du 2026-12-02, niveau 4).
- **Notice déjà existante** : l'écran montre les écarts champ par champ (catalogue / Open Library) et ne crée rien. Le bibliothécaire reporte à la main ce qu'il veut reprendre.
- **Import par lot** (à faire) : chaque ISBN serait traité de façon asynchrone (Messenger). Le rapport classe les résultats en créé, créé à compléter, déjà présent, introuvable et ISBN invalide.
- La fiche garde l'identifiant Open Library (`olid`) pour la traçabilité.

---

## Règles métier retenues (hypothèses)

| Règle | Valeur |
|---|---|
| Formules | Découverte : 3 prêts, 21 j, 1 prolongation, 2 réservations · Standard : 5 prêts, 21 j, 2 prolongations, 3 réservations · Premium : 10 prêts, 28 j, 3 prolongations, 5 réservations |
| Prolongation | Durée de prêt de la formule, ajoutée à la date d'échéance. Refusée si une réservation `WAITING` existe sur l'édition, si le prêt est déjà en retard ou si le maximum est atteint. |
| Pénalité de retard | Montant journalier de la formule (1 MAD par défaut) × jours de retard, plafonné au prix de remplacement de l'exemplaire. Calculée au retour. |
| Blocage | Plus de prêt, de réservation ni de prolongation si l'abonnement est expiré, le compte suspendu ou les pénalités impayées ≥ 20 MAD. Le **retour** reste toujours possible. |
| Perte | L'exemplaire passe `LOST`, le prêt est clôturé et une pénalité égale au prix de remplacement est créée. |
| Dégradation | Le bibliothécaire saisit un montant (≤ prix de remplacement) et choisit si l'exemplaire reste en circulation (`AVAILABLE`) ou non (`DAMAGED`). |
| Retour dans l'autre site | Accepté. Collection « flottante » : l'exemplaire reste au site de retour, sauf s'il sert une réservation de l'autre site (transfert). |
| Transferts manuels | Le bibliothécaire peut envoyer un exemplaire disponible vers l'autre site (motif `REBALANCE`). |
