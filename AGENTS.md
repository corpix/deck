<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Agents.md

Keep this file current and concise.

deck is a kanban board Nextcloud app. This repository tracks the `corpix`
branch, based on upstream `nextcloud/deck` `main` (app version 2.0.0-dev,
Nextcloud 36). The backend is PHP (`lib/`, autoloaded as `OCA\Deck`), the
frontend is Vue/TypeScript (`src/`) compiled by webpack into `js/`. The
toolchain is composer (PHP), npm (frontend), and a nix devshell providing
both.

## Architecture

- `appinfo/` holds app metadata (`info.xml`) and bootstrap wiring
  (autoloading, routes).
- `lib/` is the PHP backend: `AppInfo` boots the app and registers
  services; `Controller`, `Service`, `Db` (mappers), `Model`, `Event`,
  `Cron`, `Migration`, and integrations (`Activity`, `DAV`, `Federation`,
  `Notification`, `Reference`, `Search`) live there. Wire concrete
  components at their registration boundary in `AppInfo`; other code
  receives dependencies through constructors.
- `src/` is the frontend source, composed of Vue components and stores.
  Prefer the `@nextcloud/*` libraries over ad-hoc wrappers for platform
  APIs. `js/` is a webpack build artifact: never commit it, never edit it.
- `css/`, `img/`, and `templates/` hold assets and PHP templates.
- `l10n/` holds translations generated from Transifex. Never hand-edit
  `l10n/*.js` or `l10n/*.json`; source strings live in the PHP/Vue code
  and in `l10n/**/`, translation updates come from upstream automation.
- `tests/unit` holds PHPUnit unit tests, `tests/integration` the
  integration/API suite (`run.sh`), `tests/data` test fixtures.
- `cypress/` holds browser e2e tests; they run against a running
  Nextcloud at `http://nextcloud.local` (see `cypress.config.js`).
- `vendor-bin/` isolates PHP tooling (psalm) through the bamarni
  composer-bin plugin. `vendor/` and `node_modules/` are generated:
  never commit them.

## Code

- PHP style is enforced by php-cs-fixer (`composer cs:check`,
  `composer cs:fix`) and psalm (`composer psalm`, baseline in
  `tests/psalm-baseline.xml`). New files carry the SPDX header for
  AGPL-3.0-or-later. Run the `:fix` variants and accept their output
  instead of hand-editing style; tighten the psalm baseline only with a
  reason stated in the change.
- Frontend style is enforced by eslint (`npm run lint`, `npm run
  lint:fix`) and stylelint (`npm run stylelint`, `npm run
  stylelint:fix`).
- Keep behavior and its tests together: a change that alters PHP or
  frontend behavior updates the unit tests covering it in the same
  change.

## Tests

- Rule: unit tests run ONLY on the host, pure, requiring no servers and
  no built artifacts: `composer test:unit` for PHP, `npm run test` for
  frontend (jest). No mixed environments — a test runs in exactly one
  place.
- Integration and API tests (`composer test:integration`,
  `composer test:api`) need a running, installed Nextcloud instance with
  deck enabled; `tests/integration/run.sh` drives it through `occ` and
  the server's behat setup. They do not run on a bare host.
- Cypress e2e tests need the dev instance serving
  `http://nextcloud.local`. Report separately what was implemented and
  what ran.

## Environment

- The nix devshell provides `php`, `composer`, and `node`/`npm`. Run
  them directly, without nesting another `nix develop` command. A
  missing tool is a broken devshell: report it instead of working
  around it.
- `composer.json` pins the platform to PHP 8.3, so dependency resolution
  targets 8.3 regardless of the devshell's PHP version. Do not change
  the platform pin as part of unrelated work.
- `composer.lock` and `package-lock.json` are committed. Regenerate
  `vendor/` and `node_modules/` from them after checkout or lockfile
  changes; update the lockfiles only when the task calls for it.
- Build and serve the frontend with `npm run build`, `npm run watch`, or
  `npm run dev`; appstore packaging goes through `make release`.

## Verification

Focused checks while iterating:

```sh
vendor/bin/phpunit -c tests/phpunit.xml --filter '<pattern>'
npm run test -- '<pattern>'
```

Required gates:

```sh
composer lint          # php -l over lib/
composer cs:check      # php-cs-fixer
composer psalm
npm run lint           # eslint
npm run stylelint
composer test:unit     # PHPUnit unit suite
npm run test           # jest unit suite
```

## Git

- Commit completed work in coherent commits with Conventional Commit
  subjects: `<type>(<scope>): <what changed>`. Common types: `feat`,
  `fix`, `test`, `docs`, `chore`, `refactor`, `perf`, `ci`, `build`;
  the scope matches the touched area (for example `l10n`, `deck`, or a
  subsystem from the architecture section).
- No AI attribution anywhere: no `Co-Authored-By` trailer, no
  `Assisted-by` trailer, no "Generated with" line, in commits, comments,
  files, or reports. Never add `Signed-off-by` either: only the human
  contributor can certify the DCO.
- Stage explicit paths only. Never `git add -A` or `git add .`.
- Do not push or rewrite history without an explicit request.
