# CLAUDE.md — Médiathèques (PFE Challenge EMC, sujet 4)

## Context
- Developer: Noujoud, final-year software engineering student (ENSA Agadir). She knows **Spring Boot, JPA/Hibernate, Angular, MySQL** well. **Symfony and PHP are new to her.**
- Project: PFE challenge from Education Media Company, **subject 4 — network of two media libraries** (catalogue, members, loans, reservations, fines, transfers between sites).
- Hard deadline: **Wednesday 2 December 2026, 22:00 (Morocco time)**. Scope with this in mind: finished and tested beats ambitious and broken.
- The evaluators read the **Git history as a logbook** and give bonus points for **AI usage traces**. Both are part of the deliverable.
- The subject and grading are in `docs/enonce/` (if present). Data model: `docs/MODELE.md`. Decisions: `docs/DECISIONS.md`. Treat both as the source of truth for the domain; if you need to deviate, update the doc **and** add a dated entry to `DECISIONS.md` in the same commit.

## Teaching mode (most important rule)
Noujoud must be able to explain every line in a 30-minute interview. For every step:
1. **Before coding**: say in 3–5 lines what you are going to do and why.
2. **Do the work** in small units.
3. **After the step**, give her a walkthrough:
   - what was done, in plain English;
   - each **new Symfony/PHP concept**, compared to its **Spring Boot / JPA equivalent** (e.g. Doctrine entity ≈ JPA @Entity, service container autowiring ≈ Spring DI, `#[Route]` ≈ `@GetMapping`, Twig ≈ Thymeleaf, Voter ≈ `@PreAuthorize` logic, Messenger ≈ Spring async/JMS listener);
   - files created/changed and the role of each;
   - **how to verify it** herself (command to run, URL to open, what she should see);
   - **2–3 interview questions** the jury could ask about this step, with short model answers.
4. **Stop and wait** for her to say "ok"/"next" before starting the next step. Answer her questions first.

Explain in **English**. Code identifiers in English. User-facing UI, README, INSTALL.md and `docs/*` in **French** (the evaluators are French-speaking).

## Git rules (graded: 15 pts — and a full history is a condition to be evaluated)
- Commit **often**, one coherent change per commit, explicit messages in Conventional Commits style, in French or English, e.g. `feat(pret): refuser un prêt au-delà du quota de la formule`.
- Keep the `Co-Authored-By: Claude` trailer on commits you wrote (transparency is rewarded).
- **Never** `git rebase`, `git commit --amend` on pushed commits, `git push --force`, or squash. Never rewrite history on `main`.
- Push to `origin main` at the end of each step.
- Never commit secrets: `.env.local`, `.env.*.local`, API keys, `var/`, `vendor/`. Keep `.env.example` up to date with every variable (no real values).

## Stack (imposed by the subject)
- **Symfony 7.4**, **PHP 8.3** (≥ 8.2 required), **MySQL 8**, **Doctrine ORM + Doctrine Migrations**.
- Front: **Twig + Bootstrap 5** (AssetMapper or CDN), minimal Stimulus only if needed.
- Back-office: **EasyAdmin** (latest version compatible with Symfony 7.4).
- Fixtures: **DoctrineFixturesBundle + FakerPHP** (realistic French/Moroccan data).
- Tests: **PHPUnit** (symfony/test-pack) + **dama/doctrine-test-bundle** (rollback per test) on a MySQL test database.
- HTTP client for Open Library: **symfony/http-client**; tests with `MockHttpClient`.
- Async batch import: **symfony/messenger** with the Doctrine transport.
- Time: inject **`Symfony\Component\Clock\ClockInterface`** in every service that uses "now" (tests use `MockClock`). Never call `new \DateTimeImmutable()` directly in business code.
- **Docker-first development**: the app runs in Docker from step 1 (`php` + web server, `database` mysql:8.0, `worker` for Messenger). All commands run through `docker compose exec php ...`. Level 5 is therefore built continuously, not at the end.

## Architecture conventions
- `src/Entity`, `src/Repository`, `src/Enum` (PHP 8.1 backed enums for statuses/roles).
- Business rules live in **services** under `src/Service/` (`LoanService`, `ReservationService`, `TransferService`, `PenaltyService`, `OpenLibrary/…`), never in controllers or EasyAdmin CRUD controllers. Controllers stay thin.
- Business rule violations throw a dedicated exception (`App\Exception\BusinessRuleException` with a clear French message) that controllers turn into a flash message.
- Every state-changing operation runs in **one transaction** (`$em->wrapInTransaction()`), with **pessimistic locks** where concurrency matters (see `docs/MODELE.md` § Concurrence).
- Amounts in **centimes (int)**, currency MAD. Never floats for money.
- Each rule from `docs/DECISIONS.md` must have at least one test.

## Definition of done for each step
- `docker compose exec php bin/phpunit` is green.
- `docker compose exec php bin/console doctrine:schema:validate` is OK.
- No secrets in the diff.
- README "état d'avancement" section updated if a level was completed.
- Committed and pushed.
