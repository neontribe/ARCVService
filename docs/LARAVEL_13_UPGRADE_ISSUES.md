# Laravel 13 upgrade: issues register

Problems, risks, ops tasks and deferred work that are caused by, or belong to, the Laravel 12 → 13 /
PHP 8.2 → 8.3 upgrade. Each entry can be assessed and resolved on its own.

Bugs found during the upgrade that also exist on Laravel 12 are **not** recorded here; they go in
[`KNOWN_ISSUES.md`](../KNOWN_ISSUES.md).

## Summary

| ID | Type | Severity | Status |
|---|---|---|---|
| L13-001 | deploy task | high | open |
| L13-002 | deploy task | high | open |
| L13-003 | risk | low | resolved |
| L13-004 | note | medium | open |
| L13-005 | note | medium | open |
| L13-006 | deferred | low | open |
| L13-007 | deferred | low | open |
| L13-008 | deferred | low | open |
| L13-009 | deferred | low | open |
| L13-010 | risk | low | resolved |
| L13-011 | risk | low | accepted |

Server PHP installation and the staging deployment and smoke tests could not be verified locally.
Deploy tasks and deferred entries remain open until performed or separately resolved. Notes remain
open as guidance for future work; accepted risks need no further action unless revisited.

Entry format:

```markdown
### L13-001: <title>
- **Type**: bug | risk | deferred | deploy task | note
- **Severity**: high | medium | low
- **Status**: open | resolved | accepted | won't fix
- **Found in**: `path/to/file.php:123`
- **Detail**: what was observed, with evidence
- **Impact**: what breaks, and for whom
- **Suggested resolution**: ...
```

## Baseline

Full suite run in the Docker `app` container before any upgrade change (`php artisan test`):

| Stage | PHP | Laravel | Passed | Failed | Skipped | Assertions |
|---|---|---|---|---|---|---|
| Baseline | 8.2.36 | 12.71.0 | 1185 | 0 | 2 | 4618 |
| PHP 8.3 tooling | 8.3.37 | 12.71.0 | 1185 | 0 | 2 | 4618 |
| Laravel 13 + Passport 13 code changes | 8.3.37 | 13.45.0 | 1186 | 0 | 2 | 4551 |
| Passport auth-flow tests added | 8.3.37 | 13.45.0 | 1200 | 0 | 2 | 4642 |
| `laravel/helpers` retired (L13-003) | 8.3.37 | 13.45.0 | 1202 | 0 | 2 | 4645 |

Moving to PHP 8.3 (`local/Dockerfile`, `composer.json` platform) changed no test results and no
installed package versions; `composer update --lock` only updated lock metadata.

The two skipped tests are intentional and pre-date the upgrade:
`Tests\Feature\Store\SearchPageTest::testItShowsLeftFamilyRegistrationsAsDistinct` and
`::testItPreventsAccessToLeftFamilyRegistrations` (`markTestSkipped('Waiting for Dusk')`).
The assertion count varies by one between runs (4617 / 4618) with no change in results.

On Laravel 13 the extra passing test is the new
`Tests\Unit\Passport\RoutesTest::testGetAccessTokenWhenUserIdMatchesClientId`. The assertion count
fell by 67 with no test removed or skipped; the cause was not investigated (see L13-011).

`vendor/bin/phpstan analyse` reports the same 98 errors on Laravel 12 and Laravel 13 (compared by
file and message). Laravel 13 also warns that five `ignoreErrors` patterns in `phpstan.neon` no
longer match anything.

The Passport client upgrade tests passed (4 tests, 25 assertions), including hashing a plaintext
secret and logging in with the unchanged configured plaintext secret. A fresh migration and seed,
followed by rollback and reapplication of the Passport client migration, succeeded on an isolated
Docker MariaDB database. The initial test command returned exit code 1 with no coverage driver;
the same tests passed with exit code 0 when rerun with `--no-coverage`.

## Entries

### L13-001: Servers run PHP 8.2; PHP 8.3 must be installed before deploy
- **Type**: deploy task
- **Severity**: high
- **Status**: open
- **Found in**: `docs/DEPLOYMENT.md:64-76`
- **Detail**: The Rocky 9 staging server reports `PHP 8.2.27`. Laravel 13 requires `php ^8.3`.
- **Impact**: The upgraded tarball will not run (Composer platform check fails) on staging or live
  until PHP 8.3 is installed.
- **Suggested resolution**: Install PHP 8.3 with the same module list on staging and live before
  the first Laravel 13 deploy; confirm with `php -v` and `php -m`.

### L13-002: `passport:hash` is one-way; back up `oauth_clients` first
- **Type**: deploy task
- **Severity**: high
- **Status**: open
- **Found in**: `composer.json:29` (`laravel/passport` 12 → 13)
- **Detail**: Passport 13 always hashes client secrets. Secrets are stored in plain text today
  (`Passport::hashClientSecrets()` is not called), so each environment needs a one-off
  `php artisan passport:hash --force` after deploy.
- **Impact**: After hashing, the plain secrets cannot be recovered from the database. Rolling back
  to Passport 12 needs the pre-hash `oauth_clients` data, or API logins fail.
- **Suggested resolution**: Dump `oauth_clients` before running `passport:hash`, keep the dump with
  the release, and document the restore in the rollback steps.

### L13-003: `array_first` / `array_last` defined by two packages on PHP 8.3
- **Type**: risk
- **Severity**: low
- **Status**: resolved
- **Found in**: `vendor/laravel/helpers/src/helpers.php:87,180`
- **Detail**: Laravel 13 pulls in `symfony/polyfill-php85`, which defines the native PHP 8.5
  `array_first()` / `array_last()` on PHP 8.3. `laravel/helpers` defines global functions with the
  same names but different semantics (callback and default arguments). Whichever loads first wins.
- **Impact**: None today: no app, test or view code calls either function. Future code using them
  may get unexpected behaviour.
- **Suggested resolution**: Do not use the global `array_first` / `array_last`; use `Arr::first()` /
  `Arr::last()`. Resolved fully by retiring `laravel/helpers` (L13-008).
- **Resolution**: `laravel/helpers` was removed from `composer.json` and `composer.lock`. Its
  remaining calls (`array_get`, `array_sort`, `array_random`, `str_random`, `str_plural`) now call
  the `Arr` / `Str` methods the helpers wrapped. The package's `specification` view called
  `camel_case`, so it is overridden by `resources/views/vendor/specification/specification.blade.php`
  using `Str::camel`. `tests/Unit/LegacyHelpersTest.php` fails if a package-only helper or a bare
  global `array_first` / `array_last` is used again.

### L13-004: Host PHP differs from container and server PHP
- **Type**: note
- **Severity**: medium
- **Status**: open
- **Found in**: `local/Dockerfile:1`, `composer.json` (`config.platform.php`)
- **Detail**: The developer host runs PHP 8.5.8, while Docker and the servers target 8.3.
- **Impact**: Running Composer on the host can resolve a different lock file, or packages that do
  not install on 8.3.
- **Suggested resolution**: Run Composer inside the `app` container. Keep `config.platform.php`
  pinned to the server PHP version.

### L13-005: Transitive major-version bumps
- **Type**: note
- **Severity**: medium
- **Status**: open
- **Found in**: `composer.lock`
- **Detail**: `composer update -W` for the four direct packages installed these transitive
  major-version bumps:

  | Package | Before | After |
  |---|---|---|
  | `guzzlehttp/guzzle` | 7.15.5 | 8.6.4 |
  | `guzzlehttp/psr7` | 2.13.1 | 3.6.1 |
  | `guzzlehttp/promises` | 2.5.3 | 3.2.0 |
  | `guzzlehttp/uri-template` | v1.0.11 | v2.0.1 |
  | `league/oauth2-server` | 8.5.5 | 9.5.0 |
  | `league/event` | 2.3.0 | 3.0.3 |
  | `phpseclib/phpseclib` | 3.0.59 | 4.0.4 |
  | `brick/math` | 0.14.8 | 1.0.0 |

  Added: `php-http/discovery`, `psr/http-server-handler`, `psr/http-server-middleware`,
  `symfony/polyfill-php82`, `symfony/polyfill-php86`, `symfony/polyfill-time`. Removed:
  `lcobucci/clock`, `nyholm/psr7`, `ralouphie/getallheaders`. All other changes were minor or
  patch updates (mostly `symfony/*` 7.4.x and contracts 3.8). The app references
  `League\OAuth2\Server\Exception\OAuthServerException` in `app/Exceptions/Handler.php` and
  `tests/Unit/Exceptions/ExceptionHandlerTest.php`; it has no direct Guzzle or phpseclib use.
- **Impact**: Behaviour changes in these libraries may surface in OAuth error handling or HTTP
  client use by other packages.
- **Suggested resolution**: Record the versions actually installed after the Composer upgrade, and
  rely on the test suite plus a staging check of login, refresh and logout.

### L13-006: PHPUnit 12 deferred
- **Type**: deferred
- **Severity**: low
- **Status**: open
- **Found in**: `composer.json:52`
- **Detail**: The upgrade guide lists PHPUnit 12, but Laravel 13 still accepts `^11.5.50`, and
  `11.5.57` is installed. Staying on 11.5 keeps the upgrade minimal.
- **Impact**: None now. PHPUnit 11 will eventually stop receiving support.
- **Suggested resolution**: Upgrade to PHPUnit 12 as separate work; check `laravel/browser-kit-testing`
  compatibility and replace any doc-comment annotations with attributes.

### L13-007: Cache `serializable_classes` and session JSON serialization deferred
- **Type**: deferred
- **Severity**: low
- **Status**: open
- **Found in**: `config/cache.php`, `config/session.php`
- **Detail**: The Laravel 13 skeleton adds `cache.serializable_classes` and a session `serialization`
  option. Config files are not synced, so the old behaviour is kept. The only cache use stores
  arrays (`ProcessTransitionJob` / `TransitionController`).
- **Impact**: None now. Switching sessions to `json` would log every user out on deploy.
- **Suggested resolution**: Adopt both as separate hardening work, scheduled with a planned logout.

### L13-008: Legacy skeleton and compatibility packages deferred
- **Type**: deferred
- **Severity**: low
- **Status**: open
- **Found in**: `bootstrap/app.php:29-32`, `composer.json:27,30`
- **Detail**: The app keeps `App\Http\Kernel`, `App\Console\Kernel` and `App\Exceptions\Handler`
  instead of the Laravel 11+ `bootstrap/app.php` builder, and depends on
  `laravel/legacy-factories` and `laravel/ui`. Laravel 13 still supports all of these.
  (`laravel/helpers` was retired under L13-003.)
- **Impact**: None now; adds upgrade cost later.
- **Suggested resolution**: Migrate to the new skeleton and remove the two packages as separate work.

### L13-009: `oauth_personal_access_clients` table unused under Passport 13
- **Type**: deferred
- **Severity**: low
- **Status**: open
- **Found in**: `database/migrations/2016_06_01_000005_create_oauth_personal_access_clients_table.php:13`
- **Detail**: Passport 13 no longer uses this table. It is left in place to keep the upgrade minimal.
- **Impact**: None; an empty or stale table remains.
- **Suggested resolution**: Drop it in a later migration once Passport 13 is settled in production.

### L13-010: OAuth error responses no longer include `message`
- **Type**: risk
- **Severity**: low
- **Status**: resolved
- **Found in**: `vendor/league/oauth2-server/src/Exception/OAuthServerException.php:39-42`
- **Detail**: `league/oauth2-server` 9 (pulled in by Passport 13) removed the `message` key from OAuth
  error payloads, keeping only `error` and `error_description` as the OAuth 2 spec defines
  ([PR #1375](https://github.com/thephpleague/oauth2-server/pull/1375)). Failed `oauth/token` and
  `api/login` password grants (bad client, secret, username or password) changed from
  `{error, error_description, message}` to `{error, error_description}`. Five assertions in
  `tests/Unit/Passport/RoutesTest.php` and `tests/Unit/Routes/ApiRoutesTest.php` expected `message`.
  `LoginProxy`'s own `invalid_credentials` response still includes `message`.
- **Impact**: None expected. The market app reads the HTTP status code and shows its own text.
- **Suggested resolution**: Accepted. The five test expectations were updated to the new payload.

### L13-011: Test assertion count fell by 67 on Laravel 13
- **Type**: risk
- **Severity**: low
- **Status**: accepted
- **Found in**: full suite (`php artisan test`)
- **Detail**: 4618 assertions on Laravel 12, 4551 on Laravel 13. The number of tests went up by one
  (the new test), and none were removed or skipped.
- **Impact**: Probably none. It may come from framework assertion helpers (for example
  `assertJson*`) counting differently, but this was not confirmed.
- **Resolution**: Accepted without further investigation. The reason for the lower assertion count
  remains unconfirmed.
