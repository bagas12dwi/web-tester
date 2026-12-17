# AGENTS.md

## Project overview

- Laravel 12 web app ("Web Tester") for managing and scheduling Playwright E2E runs against the SeventhSoft ERP `web-new` app.
- UI copy, code comments, test titles, and commit messages are in Indonesian. Match that style.
- Two E2E stacks exist: the current Playwright suite in `tests-e2e/`, and a legacy Laravel Dusk scenario runner in `tests/Browser/` + `phpunit.dusk.xml`. Add new scenario coverage with Playwright.

## Setup

```bash
composer install
npm install
cp .env.example .env && php artisan key:generate
php artisan migrate
cd tests-e2e && npm install && npx playwright install --with-deps chromium
```

- Requires PHP 8.4+, MySQL 5.7+, Node 18+ (README).
- `.env` needs MySQL (`DB_DATABASE=web_tester` per README) and, for notifications, `TELEGRAM_BOT_TOKEN` / `TELEGRAM_CHAT_ID`.

## Commands

- Web app: `php artisan serve`
- Queue for Playwright runs: `php artisan queue:listen --timeout=3000` (needed when `QUEUE_CONNECTION` is database/redis; `.env.example` defaults to `sync`, which executes the job inline)
- Scheduler: run `php artisan schedule:run` every minute. Commands: `test:run-scheduled` (every minute), `tester:cleanup --days=30` (daily).
- PHP tests: `php artisan test`, `php artisan test --testsuite=Unit`, `php artisan test --filter=SpecGeneratorTest`
- Single Playwright spec: `cd tests-e2e && npx playwright test specs/purchase-order.spec.ts`
- From `tests-e2e/`: filter by tag with `npx playwright test --grep @smoke`, list tests with `npx playwright test --list` (Playwright config's `testDir` is `./specs`)
- Dusk: `php artisan dusk` (starts ChromeDriver; `tests/Browser/DynamicTest.php` only runs when `SCENARIO_ID` is set)
- Frontend rebuild: `npm run dev` (Laravel Mix)

## How the pieces connect

- `TestBuilder` (DB) → `SpecGenerator` writes `tests-e2e/specs/builder-<slug>.spec.ts` → `TestCatalogController::performSync()` runs `playwright test --list --reporter=json` and upserts `test_suites` / `test_cases` (rows missing from the listing are deleted).
- Run flow: `RunController` → `RunPlaywrightJob` → `PlaywrightRunner` spawns the local Playwright CLI inside `tests-e2e/` with `BASE_URL` / `TEST_USER` / `TEST_PASS` from the selected `Environment` (password decrypted with `Crypt`) → output in `storage/app/runs/{id}/` (`log.txt`, `results.json`, `report/`, `artifacts/`) → `ResultParser` → `TelegramService`.
- Automation actions are data-driven in `config/builder_action.php`: fields + template per action. `SpecGenerator` only reads fields declared there; add validation in `PreviewTestBuilderRequest` too.
- Generated `builder-*.spec.ts` files say "jangan diedit manual". Edit them through the builder UI/`TestBuilder` model so regeneration does not clobber changes.
- Catalog module assignment is rule-based on path prefix / filename keywords in `performSync()` (e.g. `purchasing/`, `*faktur*`), not a manifest. A new spec file only appears after a sync (save a builder or `POST /tests/sync`).

## Gotchas

- Despite Laravel 12, this uses the old skeleton: HTTP/console kernels are registered in `bootstrap/app.php`, and middleware aliases live in `app/Http/Kernel.php`. Do not add Laravel 11-style `->withMiddleware()` config.
- All app pages (dashboard and below) sit behind `auth` + `is_active`; most also require `role:admin,developer,qa`. `/`, `/login`, and `/register` are public. QA users may only cancel their own runs (`RunController::cancel`).
- PHP tests use the real `.env` database: the sqlite overrides in `phpunit.xml` are commented out. Feature tests use `RefreshDatabase` and will migrate/drop tables in the configured DB; `TelegramServiceTest` uses `DatabaseTransactions`. Point `DB_DATABASE` at a scratch database before running the suite.
- Baseline: `php artisan test --testsuite=Unit` currently has 4 failing `SpecGeneratorTest` cases. They expect the old `fill` action (`label` / `getByLabel`) while `config/builder_action.php` uses `id` / `locator`, and one fixture double-prefixes `@` in tags. Confirm intended behavior before "fixing" code or tests.
- Playwright helper defaults point at production (`https://web-new.seventhsoft.id` plus a default test account) when env vars are missing. Always export `BASE_URL`, `TEST_USER`, `TEST_PASS` when targeting anything else.
- `tests-e2e/playwright.config.ts` uses workers 1, 1 retry, and trace/video/screenshot on. Runs are slow; artifacts and reports are written under `tests-e2e/`.
- Frontend views load committed `public/css/app.css` and `public/js/app.js` via `asset()`; they do not use `mix()` or Vite (`vite.config.js` is unused). Edit `resources/`, rebuild with `npm run dev`, and commit the rebuilt public assets. Drawflow is loaded from a CDN in the builder view.
- Spec conventions: Indonesian titles, trailing tags (`@smoke`, `@purchasing`), reuse `tests-e2e/utils/helpers.ts` (`login`, `waitForLoading`, `fillSelect2`), and add `E2E-{waktu}` style markers to created data. See `README.md` for the full conventions.
