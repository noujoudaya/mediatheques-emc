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

---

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
- **Création à l'unité** : l'ISBN (somme de contrôle vérifiée localement) préremplit le formulaire, puis le bibliothécaire valide. Les champs absents restent vides et la fiche passe `TO_REVIEW`.
- **Notice déjà existante** : l'écran montre les écarts champ par champ (catalogue / Open Library), et le bibliothécaire choisit lesquels reprendre.
- **Import par lot** : chaque ISBN est traité de façon asynchrone (Messenger). Le rapport classe les résultats en créé, créé à compléter, déjà présent, introuvable et ISBN invalide.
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
