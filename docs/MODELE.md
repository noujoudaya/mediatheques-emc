# Modèle de données

## Vue d'ensemble

Le catalogue suit une hiérarchie à trois niveaux, inspirée du modèle FRBR utilisé en bibliothéconomie :

- **Œuvre** (`Work`) : la création intellectuelle (« L'Étranger » de Camus).
- **Édition** (`Edition`) : une publication précise de cette œuvre, identifiée par un ISBN (Folio 1972, traduction arabe…). C'est la **notice** que l'adhérent consulte et réserve.
- **Exemplaire** (`Copy`) : l'objet physique, avec un code-barres, rattaché à un site.

```mermaid
erDiagram
    SITE ||--o{ COPY : "héberge (site actuel)"
    SITE ||--o{ MEMBER : "site de rattachement"
    WORK ||--|{ EDITION : "est publiée en"
    WORK ||--o{ WORK_CONTRIBUTION : ""
    EDITION ||--o{ EDITION_CONTRIBUTION : ""
    CONTRIBUTOR ||--o{ WORK_CONTRIBUTION : "auteur, réalisateur"
    CONTRIBUTOR ||--o{ EDITION_CONTRIBUTION : "traducteur, illustrateur"
    EDITION ||--|{ COPY : "existe en"
    MEMBERSHIP_PLAN ||--o{ MEMBER : "formule"
    USER ||--o| MEMBER : "compte"
    MEMBER ||--o{ LOAN : ""
    COPY ||--o{ LOAN : ""
    MEMBER ||--o{ RESERVATION : ""
    EDITION ||--o{ RESERVATION : "file d'attente"
    COPY |o--o{ RESERVATION : "exemplaire attribué"
    SITE ||--o{ RESERVATION : "site de retrait"
    COPY ||--o{ TRANSFER : ""
    RESERVATION |o--o{ TRANSFER : "motive"
    SITE ||--o{ TRANSFER : "site de départ / d'arrivée"
    MEMBER ||--o{ PENALTY : ""
    LOAN |o--o{ PENALTY : "origine"

    SITE { int id string name string address }
    WORK { int id string title string type "BOOK COMIC DVD" text summary }
    CONTRIBUTOR { int id string fullName }
    WORK_CONTRIBUTION { int id string role "AUTHOR DIRECTOR" int position }
    EDITION_CONTRIBUTION { int id string role "TRANSLATOR ILLUSTRATOR" int position }
    EDITION { int id string isbn "unique, nullable" string publisher int year string language string coverUrl string olid string dataStatus "COMPLETE TO_REVIEW" }
    COPY { int id string barcode "unique" string status int replacementPriceCents date acquiredAt }
    MEMBERSHIP_PLAN { int id string name int maxLoans int loanDays int maxRenewals int maxReservations int dailyFineCents int annualFeeCents }
    USER { int id string email "unique" json roles string password }
    MEMBER { int id string cardNumber "unique" string firstName string lastName date membershipEndsAt string status }
    LOAN { int id datetime loanedAt datetime dueAt datetime returnedAt int renewalCount int activeCopyId "unique, NULL si rendu" }
    RESERVATION { int id string status datetime createdAt datetime readyAt datetime holdUntil string activeKey "unique, NULL si clôturée" }
    TRANSFER { int id string reason "RESERVATION REBALANCE" string status "IN_TRANSIT RECEIVED" datetime sentAt datetime receivedAt }
    PENALTY { int id string type "LATE LOST DAMAGED" int amountCents datetime createdAt datetime paidAt }
```

## Cycles de vie

**Exemplaire** (`CopyStatus`) :

```mermaid
stateDiagram-v2
    [*] --> AVAILABLE
    AVAILABLE --> ON_LOAN : prêt
    ON_LOAN --> AVAILABLE : retour, personne n'attend
    ON_LOAN --> ON_HOLD : retour, réservation au même site
    ON_LOAN --> IN_TRANSIT : retour, réservation à l'autre site
    AVAILABLE --> IN_TRANSIT : réservation depuis l'autre site / rééquilibrage
    IN_TRANSIT --> ON_HOLD : réception, réservation en attente
    IN_TRANSIT --> AVAILABLE : réception, sans réservation
    ON_HOLD --> ON_LOAN : retrait par le réservant
    ON_HOLD --> AVAILABLE : délai expiré, file vide
    ON_LOAN --> LOST : déclaré perdu
    ON_LOAN --> DAMAGED : rendu abîmé (hors circulation)
    DAMAGED --> AVAILABLE : réparé
    LOST --> [*]
```

**Réservation** (`ReservationStatus`) : `WAITING` (dans la file) → `READY` (exemplaire mis de côté au site de retrait, délai en cours) → `FULFILLED` (prêt effectué). Sorties possibles : `CANCELLED` (par l'adhérent) et `EXPIRED` (délai de retrait dépassé).

## Choix de conception

| Choix | Pourquoi |
|---|---|
| Œuvre / Édition / Exemplaire séparés | Deux éditions d'un même roman sont la même œuvre, mais pas le même objet. Cette séparation permet les statistiques par œuvre et la réservation par édition (voir DECISIONS). |
| Contributeurs dans deux tables de liaison avec un `role` et une `position` | L'auteur appartient à l'œuvre. Le traducteur et l'illustrateur appartiennent à l'édition. `position` garde l'ordre d'affichage des auteurs multiples. |
| La réservation porte sur l'**Édition** | Un adhérent qui veut la traduction française ne veut pas recevoir l'original anglais. |
| `Loan.activeCopyId` UNIQUE, NULL une fois rendu | MySQL n'a pas d'index unique partiel. Cette colonne garantit **au niveau de la base** qu'un exemplaire n'a qu'un seul prêt ouvert. Côté Doctrine, elle est mappée comme une relation `activeCopy` vers `Copy` (colonne `active_copy_id`), synchronisée par `setCopy()` et `setReturnedAt()`. |
| `Reservation.activeKey` UNIQUE (`memberId-editionId`), NULL une fois clôturée | Même technique : un adhérent ne peut pas réserver deux fois la même notice. |
| Statuts en enums PHP « backed » | Les valeurs restent lisibles en base et sûres côté code. |
| Montants en centimes (entier) | Pas d'erreur d'arrondi due aux flottants. |
| `Edition.dataStatus` + `olid` | Traçabilité des imports Open Library. Une fiche incomplète reste marquée « à vérifier ». |
| `Reservation.pickupSite`, `Transfer.fromSite` / `toSite` | Le site de retrait est choisi par l'adhérent (DECISIONS, question 2). Un transfert a besoin d'une origine et d'une destination, en particulier pour un rééquilibrage qui ne dépend d'aucune réservation. |
| `User` séparé de `Member` | Les bibliothécaires et les administrateurs ont un compte sans être adhérents. |

## Concurrence

| Opération | Protection |
|---|---|
| Prêt d'un exemplaire | Transaction + `PESSIMISTIC_WRITE` sur la ligne `copy`, avec re-vérification du statut. L'index unique `loan.active_copy_id` sert de filet de sécurité. |
| Quota de prêts ou de réservations | Verrou `PESSIMISTIC_WRITE` sur la ligne `member` avant de compter. |
| File de réservation (retour, expiration, création) | Verrou `PESSIMISTIC_WRITE` sur la ligne `edition`, qui sert de mutex de la file. Deux retours simultanés ne peuvent donc pas servir le même réservant. |
| Double réservation | Index unique `reservation.active_key`. |
