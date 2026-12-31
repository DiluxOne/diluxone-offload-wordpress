# Testing & quality

What every quality gate enforces, why, and how to run each one locally.

## Quality stack at a glance

Every pull request runs two pipelines. The organisation's, `org-pull-request.yml` in [`DiluxOne/.github`](https://github.com/DiluxOne/.github), required by its `main` ruleset: the conventions, the accepted-issue gate, the Claude review and the auto-merge decision. And this repository's own, [`.github/workflows/plugin-checks.yml`](../.github/workflows/plugin-checks.yml), which calls the shared workflows for the **fast** and the **slow** suites and this repository's real-storage suites (`tests-real-azure.yml` and `tests-real-s3.yml`); its "own checks" ruleset requires every one of them. The review runs alongside these suites, not after them; a pull request still merges only once all of them passed. The replies to `@dilux-bot` run from [`.github/workflows/pull-request-comments.yml`](../.github/workflows/pull-request-comments.yml), which calls the shared `review-reply` workflow.

| Layer | Tool | Catches | Suite / workflow | Make target |
| --- | --- | --- | --- | --- |
| Conventions | the organisation's pipeline (`conventions`), lychee | Branch name, PR title and commit headers; the description's What changes and Why, and no "Generated with …" footer; an accepted issue the pull request closes, whose Type fits its type; broken relative doc links; retired product names (`retired-names:` in `.github/review-policy.yml`). | conventions | `make docs-check`, `make review-local` |
| Syntax | `php -l` on PHP 8.3 to 8.5 (the shipped files) | Syntax the minimum PHP can't parse. | fast | (runs on PR) |
| Unit tests | PHPUnit + brain/monkey + mockery, same PHP matrix | Logic regressions in pure-PHP units. | fast | `make test` |
| Coding style | PHP_CodeSniffer + WordPress Coding Standards | Style, naming, escaping, sanitisation, prepared statements, deprecated APIs. | fast | `make lint` |
| Static analysis | PHPStan level 8 + szepeviktor/phpstan-wordpress | Type safety, unreachable code, undefined methods/properties, missing return types. **No baseline.** | fast | `make stan` |
| Security taint analysis | Psalm + humanmade/psalm-plugin-wordpress (taint-only mode) | XSS, SQL injection, command injection, file-system traversal. | fast | `make psalm` |
| i18n | `wp i18n make-pot` on the shipped tree | Missing translator comments, dynamic text domains, concatenated strings. | fast | `make i18n-check` |
| Plugin Check (wp.org) | wordpress/plugin-check on the shipped tree, strict | The checks the wp.org plugin team runs at submission and review; a warning fails, as it does for the reviewer. | fast | `make plugin-check` |
| Review rules | the `wordpress-plugin` kind's rules (`kinds/wordpress-plugin/rules.yml` in `DiluxOne/.github`) | What the wp.org reviewers sent back and the other gates miss: escaping suppressions, menus among WordPress's own, a request read before its nonce or capability check, and every nonce, sanitising, SQL or filesystem suppression not listed with its reason in [`.github/review-suppressions.yml`](../.github/review-suppressions.yml). | fast | `make review-rules` |
| Readme and versions | shell | Required readme headers; `Stable tag`, `Version:` and the version constant in line (a `-dev.N` / `-alpha` / `-beta` / `-rc` suffix is accepted for stamped builds); changelog entry; the three markers name the last release, or the one being released in its release pull request (`release-markers.sh check`, see [`release.md`](release.md#versions)). | fast | `make release` |
| Claude review | the organisation's pipeline (`review`) | Everything in [`architecture.md`](architecture.md) and the WordPress review profile; rates risk and complexity. Whole change first, then only new pushes; light model for low-risk paths. | after the conventions, alongside the suites | `make review-local` |
| Claude replies | shared `review-reply` workflow | Answers a member or collaborator who mentions `@dilux-bot` in a review thread or the conversation, on a pull request from a branch of this repository; resolves its own thread when the problem is fixed or shown not to be one. | on comment | (runs on a mention) |
| Integration tests | PHPUnit + wp-env (multisite network) | Behaviour against a real WordPress runtime + DB. | slow | `make test-integration` |
| End-to-end tests | Playwright + wp-env, no cloud account: a fake S3 server (`tests/E2E/fixtures/fake-s3/`) is copied to the dev site and the plugin's real S3 provider talks to it | Every interactive element of the admin, from an inventory of 120: each screen and tab in every plugin state, every button, field, modal and notice, and the whole lifecycle through the UI (connect, key rotation, first-sync check, cancel and reset, a failing file and retry, offloading, deleting local copies, pause and recovery, disconnect, Complete Sync, Resync All, removing the provider), each step checked on the screen and underneath (state, tracking table, bucket bytes, local files). | slow | `make test-e2e` |
| Real-storage suite (Azure) | Playwright + PHPUnit against a real Azure account | Every screen and transfer, single site and network, verified byte for byte, and every behaviour that depends on the storage itself: renames, the image editor writing to the cloud, deleting an attachment (objects and local copies), excluded folders, resuming an interrupted large upload, pause and recovery when the key fails, Cache-Control and the storage class on every way an object goes up, and uninstall cancelling an unfinished upload (S3). | `tests-real-azure.yml` | `make test-real` |
| Real-storage suite (S3) | The same journeys and PHPUnit against an S3-compatible server (RustFS on wp-env's network, a bucket per journey) | The S3 provider end to end: SigV4 against a real server, multipart, public read through a bucket policy, single site and network, byte for byte. Needs no secret, so it also runs on forks and drafts. | `tests-real-s3.yml` | `make s3-up && make test-real REAL_PROVIDER=s3` |
| Real-storage suite (Cloudflare R2, Backblaze B2, Google Cloud Storage) | The same journeys and PHPUnit against a real R2 bucket (one fixed public bucket, emptied before each journey) | The S3 provider against a real service: R2's `auto` region, path-style addressing, a public URL that is not derived from the endpoint. Backblaze B2 with its own region (`us-east-005`) and a public URL on the bucket's own host. Google (HMAC keys) likewise, with its `auto` region and its need for a stated length on a bodiless PUT; Google serves a public object's GET and HEAD from its built-in cache for as long as its Cache-Control allows, even to the suite's authenticated requests and to the plugin's own reads (a Disconnect included), so every run uploads into a folder of its own below the month's folder (`r` and eight random characters, short so a long file name's URL still fits an attachment's guid; a must-use plugin the global setup writes and the teardown removes) and never writes a key an earlier run filled with other bytes. Should a read still come back stale, on Google a byte check is settled by the MD5 Google computed of what it stores, read from the bucket's listing (the entry's ETag), which Google never caches; a byte check also passes when a second read two seconds later matches, and fails only when neither read nor the listing does, with all three in its message. After a Disconnect, a file that differs from its object also shows the MD5 it had when it was uploaded, which tells a cached read from a Disconnect that brought back another copy. The suite's PHPUnit helpers send a whole file or a part again on a 500 to 504 or a dropped connection, up to three tries, as the plugin's sync does (`tests/Integration/SendsParts.php`), so one transient 5xx from B2 or Google does not fail a test. All three run under the Azure suite's rules (no forks, no Dependabot pull requests, no drafts), one run at a time per bucket. GitHub keeps one waiting run per concurrency group: when a third run arrives, the one waiting is cancelled (the latest code is the one tested), so a cancelled run of these jobs means "superseded", not "failed". | `tests-real-s3.yml` (jobs `real-r2`, `real-b2`, `real-gcs`) | `make test-real REAL_PROVIDER=s3` with `S3_E2E_*` set to the R2, B2 or Google bucket |
| JS supply chain | CodeQL (JS) | Common JS vulnerability patterns. | `codeql.yml` | (runs when JS changes) |

**When a real-storage suite fails on `main`** (after a push, or in the nightly run), its last step, "Open an issue and notify the pull request when main is broken", opens one issue per suite and commit, titled `Real-storage suite (<suite>) failed on main (<sha7>)` with the suite `Azure`, `S3`, `R2`, `B2` or `Google`. Its body links the run and mentions the code owner (the owner of the `*` line of `.github/CODEOWNERS`) and, when another person, the author of the pull request the commit came from; it carries no label and no assignee. When that suite's issue for that commit is already open, the step comments on it instead of opening a second one; another suite failing on the same commit gets an issue of its own. The pull request the commit came from gets a comment with the link to the run, even when the issue could not be opened. When GitHub refuses the issue or a comment, the step still writes the rest, then fails, with an `::error::` annotation naming what was refused and gh's own message above it; it fails the same way when it cannot read which pull request the commit came from. The unit test `tests/Unit/Tooling/RealStorageNotificationTest.php` runs the five steps against a stub `gh` and fails, with the file and the line, when one of them passes `--label` or `--assignee` or shares another suite's title.

`make coverage-e2e` runs the end-to-end suite with Chromium's V8 coverage on (`E2E_COVERAGE=1`) and reports the line and branch coverage of the admin scripts (`assets/js/*.js`) per file: the table in `build/e2e-coverage/summary.md`, the browsable report in `build/e2e-coverage/index.html`, and `lcov.info`.

`make coverage-e2e-php` runs the same suite for the server side: it restarts wp-env with Xdebug in coverage mode, records the line coverage of the plugin's PHP (`includes/`, `templates/`, the main file, `uninstall.php`) on every request the suite makes (pages, admin-ajax, admin-post, the helpers' WP-CLI calls) through a must-use plugin installed only for the run (`tests/E2E/php-coverage/`), merges it into `build/e2e-php-coverage/clover.xml` with the per-file table of `make coverage` in `summary.txt`, and restarts wp-env without Xdebug, also when the suite fails.

A change carries its tests **at every layer it touches**, in the same pull request: a unit test for logic that stands alone, an integration test for behaviour against WordPress and the database, an end-to-end test for what a user sees without a cloud account, a step in the real-storage suite (single site **and** network) for what needs the cloud, and the listing screenshots retaken (`make screenshots`) when a screen changes. A feature that only its integration test has seen is not done.

**Every job above except CodeQL and the Claude replies is a required status check on `main`**, and branch protection applies to administrators too. CodeQL runs only when JavaScript changes (path filter), so it cannot be required; its alerts land in the Security tab. The replies run only when someone mentions the bot, so they are not a check at all.

The Claude review and the Azure real-storage suite need the organisation's keys, so on pull requests from forks they are skipped (a skipped required check counts as passed). The real-storage suites with keys (Azure, R2, B2, Google) are skipped the same way on pull requests Dependabot opens, which GitHub runs with Dependabot's own secrets, and a new package version is outside code too. They then run on `main` after the merge; see `CONTRIBUTING.md`, "What CI runs, and what it cannot run on a fork".

**What runs when.** A pull request that changes no code runs only the fast checks and the review: the integration tests, the end-to-end tests, the real-storage suite and Plugin Check show as skipped, and the ruleset accepts that. "Code" is the `code` list of the organisation's policy (`policy/review-policy.default.yml` in `DiluxOne/.github`: PHP, JS/TS, CSS, `assets/`, `templates/`, `tests/`, the composer and npm manifests, the wp-env and test configs, `Makefile`, `.distignore`, `.github/workflows/`) plus whatever this repository adds under `code:` in `.github/review-policy.yml`; `readme.txt` and hidden files trigger Plugin Check on their own. Docs, translations and the roadmap therefore cost seconds, not the twenty minutes of the full run. A push to `main` always runs everything. The answer comes from `scripts/changes.sh` in the central, run at the front of each workflow against the pull request's merge commit and the policy of the base branch; when it cannot answer, everything runs.

## Tool versions

The tools a check downloads (WP-CLI among them) are pinned once for the whole organisation, in `tools/versions.yml` of [DiluxOne/.github](https://github.com/DiluxOne/.github), with each file's SHA-512; the shared workflows and `make pre-pr` install them from there with its `scripts/tool.sh`, so a check finds the same thing on this machine and in CI. No downloaded tool floats (the Docker images' defaults are another matter, see [`docs/development.md`](development.md)): a new WP-CLI changed what `make-pot` warns about, and with the floating `wordpress:cli` image `make pre-pr` failed on `main` while CI passed (#154). WP-CLI is the one this repository runs itself: `make wp-cli` (run first by `make i18n` and `make i18n-check`) installs the pinned phar into `build/tools/`, which never ships, and runs it in the repository's PHP image, so nothing runs on the host. No WP-CLI version is typed in this repository (`TranslatorsCommentsTest` fails if the Makefile names an image or a version of its own); a new version is a pull request to DiluxOne/.github's `tools/versions.yml`, which runs every check.

## When a check fails on `main`

Every day `plugin-checks.yml` runs everything on `main` whatever changed, against today's WordPress and tools, as *Run workflow* does by hand. A check that starts failing with nothing merged (a new WordPress, a new tool, a service that changed) is found that day, not by the next pull request: the shared `weekly-failure.yml` opens one issue in this repository, Type Bug, with the run linked, and each later failing run is added to that same issue while it is open, so a failure that lasts a week is one issue, not seven. The real-storage suites run in it too, so they use the storage accounts' quota every day.

A pull request does not stop for a failure it did not cause. Before the autopilot stops on a failing check, it runs that check at the head of `main`. When it fails there too, the cause is outside the pull request: the autopilot links the issue of the daily run's failure (opening it if there is none), adds no `needs-human`, waits, and runs the check again on its own when that issue closes. A failure only the branch has is still the pull request's to fix.

## Unit tests

Located in [`tests/Unit/`](../tests/Unit/). They run in pure PHP without WordPress — `brain/monkey` stubs out `__()`, `apply_filters`, etc., so a unit test can exercise a class method without booting WordPress.

```bash
make test           # default target → unit tests only
make test-unit      # explicit
```

`make test-unit` and `make test-unit-min` (the same suite on PHP 8.3) compile the translation catalogues (`languages/*.mo`, git-ignored) first with `make i18n-compile`, as CI does before the tests, so they pass on a fresh clone.

The unit and integration suites run on PHPUnit 11.5, on every PHP: `composer.json` allows `^9.6.38 || ^11.5.50 || ^13.5.6`, and its `config.platform.php` (8.3.16, for the plugin's minimum) resolves the newest of them that runs on PHP 8.3. PHPUnit 13 needs PHP 8.4.1, so it waits for a higher minimum; 9.6 was for PHP 7.4 to 8.1, which the plugin no longer supports. Psalm 7's PHPUnit plugin conflicts with PHPUnit below 11, and `composer.json` requires PHP 8.3, so a job that installs every dev tool sets up PHP 8.3 or later: the real-storage jobs install on PHP 8.3 and run PHPUnit in wp-env's PHP 8.5. A test must work on every PHPUnit `composer.json` allows: every docblock annotation (`@dataProvider`, `@group`, `@preserveGlobalState`, `@runTestsInSeparateProcesses`, `@beforeClass`) keeps its attribute (`#[DataProvider('x')]` and so on, imported from `PHPUnit\Framework\Attributes`) on a line of its own below it, every data provider is `public static` and gives no more arguments than its test takes, and a test that expects a PHP warning checks what the code returns instead of an exception, since PHPUnit 10 and later no longer turn warnings into exceptions. `PhpUnitCompatibilityTest` holds the suites and both `phpunit` configurations to this. PHPUnit 11.5 may warn that the configuration, written for 13, does not pass its schema validation, and runs the same suite.

When you add a new unit test:

- Name it after the class it tests (`CryptoTest.php` for the crypto class) and keep it next to the tests of the same area.
- Set brain/monkey up in `setUp()` and tear it down in `tearDown()`, as the existing tests do.
- Don't touch `$_GET`, `$_POST`, the database, the filesystem, or `define()` plugin constants. Move that to integration tests instead.

## Integration tests

Located in [`tests/Integration/`](../tests/Integration/). They run inside the `wp-env` Docker stack, against a real WordPress + MySQL.

```bash
make env                # boot wp-env first
make test-integration   # run the integration suite
```

Use these for code paths that genuinely depend on WordPress core: hooks, options, transients, custom tables, AJAX handlers, REST routes. Anything that boils down to "I need `wpdb`" or "I need `apply_filters` to actually apply".

The settings have tests for what they do, not only for being saved: `ForwardSyncTest` (a file above Maximum File Size never enters the initial sync), `TimeoutTest` (a live upload and a sync batch give up at the Transfer Timeout, and the health records `timeout`; the unit suite proves that a download never waits less than 300 seconds), `ForceHttpsTest` (the four URL filters, on the host the provider's URL names) and `LoggingTest` (an upload leaves no informational line with the toggle off, one with it on, and never the key).

`TimeoutTest` waits the setting's minimum, 30 seconds, twice, so it is in the `slow` group. CI runs it; locally, `make test-integration PHPUNIT_ARGS="--exclude-group slow"` leaves it out.

CI runs the same suite (the slow suite's **Integration tests (wp-env)** job) so a pure-Docker contributor can develop against the exact same environment.

## PHPCS / WordPress Coding Standards

Configuration: [`phpcs.xml.dist`](../phpcs.xml.dist).

```bash
make lint           # report violations
make lint-fix       # auto-fix what can be auto-fixed (PHPCBF)
```

The ruleset enforces the WordPress Coding Standards plus a small project-specific overlay:

- **DTOs and Enums** (`includes/DTOs/`, `includes/Enums/`) use modern PSR-12 / PascalCase, not WPCS naming. The rules that conflict with that style are excluded for those paths only.
- **Yoda conditions**, **trailing-comma-in-array**, **base64 encoding** (legitimate for crypto), and a few comment-formatting nits are globally relaxed; everything else is on.

When PHPCS reports a violation, the rule code is in the right column. Search for it in the config or in [WPCS docs](https://github.com/WordPress/WordPress-Coding-Standards/wiki) before suppressing — most warnings are real bugs (missing escaping, missing nonce, missing prepare).

## PHPStan

Configuration: [`phpstan.neon`](../phpstan.neon). Bootstrap stubs: [`phpstan-bootstrap.php`](../phpstan-bootstrap.php).

```bash
make stan
```

We run **level 8 (max strictness) with no baseline.** Every type error must be fixed in code, not suppressed. The `szepeviktor/phpstan-wordpress` extension teaches PHPStan about the WordPress API surface so e.g. `wp_remote_get()` returns `array|WP_Error` and `$wpdb->update()` returns `int|false`.

A few constants are declared `dynamicConstantNames` (`DILUXONE_OFFLOAD_DEV_MODE`, `DILUXONE_OFFLOAD_VERBOSE_LOGGING`, `WP_DEBUG`) so PHPStan does not collapse `if ( DILUXONE_OFFLOAD_DEV_MODE )` into "always false" on the bootstrap stub default. Their runtime values are user-controlled (typically from `wp-config.php`).

If you find a real type error PHPStan can't see (e.g. PHP extension stubs are missing in CI), use `// @phpstan-ignore-next-line <identifier>` with a comment explaining why. Don't add to a baseline — the project deliberately doesn't have one.

## Psalm taint analysis

Configuration: [`psalm.xml`](../psalm.xml).

```bash
make psalm
```

Psalm here runs in **taint-analysis mode only**. The `humanmade/psalm-plugin-wordpress` plugin teaches it that `esc_html()`, `esc_attr()`, `esc_url()`, `wpdb->prepare()`, `sanitize_*()` are sanitisation barriers, so user-controlled values from `$_GET` / `$_POST` / `$_REQUEST` / `$_COOKIE` / `$_FILES` / `$_SERVER` only become findings if they reach a dangerous sink (`echo`, `eval`, `exec`, `$wpdb->query()`, `file_put_contents`, `header`, …) without passing through one.

General static type-checking is suppressed in `psalm.xml` — that's PHPStan's job. Running both as type-checkers would just duplicate failures and obscure real taint findings.

If Psalm flags a path you believe is safe, the right fix is almost always to pipe the value through the appropriate WordPress escaper. Suppressing should be a last resort and must be justified inline.

## i18n validation

CI: the fast suite's **i18n** job, on the shipped tree (what `.distignore` leaves).

```bash
make i18n-check
```

`make i18n-check` runs `wp i18n make-pot` into `build/i18n-check.pot` and fails, like the CI job, when any `Warning:` / `Error:` line appears in the output (WP-CLI prints them to stderr but exits 0 even when present, so the output is captured and grepped). `make pre-pr` runs it right after the translations' form check (`make i18n-form`). `make i18n` regenerates `languages/diluxone-offload.pot`, the template the translations are merged from.

The workflow catches three real classes of bug:

- **Missing translator comments** on `sprintf()` placeholders. WordPress requires a `/* translators: %s: ... */` comment **on the line immediately preceding** the translation function call — separating it with a blank line silently makes it invisible to gettext.
- **Conflicting translator comments** on the same msgid. If `Paused (%s)` appears in three places, all three must agree on what the placeholder means; gettext merges identical msgids.
- **Concat of translatable strings** like `__('Hello ') . __(' world')`, **dynamic text domains** like `__($string, $variable)`, and other hard-to-translate patterns.

Plugin Check (the wp.org-side validator) catches a partly overlapping but distinct subset, so both run on every PR.

## Plugin Check

CI: the fast suite's **WordPress Plugin Check** job, on the shipped tree; `make plugin-check` locally on the built dist. Runs the [official WordPress Plugin Check](https://github.com/WordPress/plugin-check-action) action with all categories enabled (`plugin_repo`, `security`, `performance`, `accessibility`, `general`) plus experimental checks, in strict mode: a warning fails, as it does for the reviewer. The settings are the `wordpress-plugin` kind's, and `make plugin-check` uses the same ones. Because it checks the shipped tree, repository files (tests, docs, `.github/`) never reach it. Only `stable_tag_mismatch` is ignored, a leftover from when `main` carried a `-dev` version: Plugin Check runs on the unstamped tree (`STAMP=0`), where the three markers agree, so it never fires; the readme job holds the markers to the released version and the release workflow checks them again before SVN.

If you ever submit a new version of the plugin to wp.org, the same checks run there. CI catches them earlier so a wp.org reviewer never has to.

**A new WordPress.** When a WordPress release ships, strict Plugin Check fails every branch on the old `Tested up to:` of `readme.txt`. The bot opens the issue to raise it in this repository (and in every other WordPress plugin of the organisation) the day the release ships, so it is work on its own issue, not a surprise in each open pull request. `Tested up to` is raised only after the suites ran against the new WordPress; Plugin Check stays strict.

## Running everything at once

```bash
make check     # the fast gates: lint + stan + psalm + unit tests
make release   # make check + version-alignment dry-run
```

`make pre-pr` is the one check before a pull request, the same command for a person, an agent and the autopilot (DiluxOne/.github#479). It needs nothing started before it: on a fresh clone it installs composer's and npm's packages and Chromium and clones [DiluxOne/.github](https://github.com/DiluxOne/.github) into `build/.dx-central` at the ref this repository's workflows call. Then, one after the other and stopping at the first failure, it runs what the pull request and the merge queue run: PHPCS, PHPStan and Psalm; the design system's stylelint on the CSS the branch changes; the translations in the form that merges (`plugin-i18n.sh check`), the string extraction (`make i18n-check`) and the `.mo` compiled for the suites, with gettext in a small Docker image; the unit tests on the tools' PHP and on PHP 8.3; `php -l` on every shipped file on every PHP from 8.3 to 8.5; `readme.txt` and the versions (its headers, the changelog fragments and no hand edit of its changelog, the version markers against what was released, which needs `gh` signed in); the docs check; Plugin Check (strict); the kind's review rules; the integration suite on a single site and on a network, in a wp-env of its own (`build/pre-pr`); and the end-to-end suite with CI's retries, in another (`build/pre-pr-e2e`, ports 8892/8893, apart from `make env`'s 8888/8889 and Plugin Check's 8896/8897). It runs in two parts: this Makefile's own steps (`make pre-pr-own`: setup, design system, unit tests on the minimum, syntax, `readme.txt`, docs, Plugin Check and the end-to-end suite, whose specs call wp-env from the checkout), then the organisation's (`dx.mk`, kept in step by DiluxOne/.github and never edited here: the security gate, PHPCS, PHPStan, Psalm, the unit suite, the translations, the integration suite, the review rules and the string extraction, every PHP step in a PHP image, never on the host). `pre-pr-own:` in `.github/review-policy.yml` names the steps of the organisation's part that the first part runs instead. Whether a step passes or fails, it destroys those environments and stops Plugin Check's at the end, so a second run starts from the same state; `make env`'s site is never touched. A full run takes about half an hour. `make test-pre-pr` tests the target itself. The local review is not part of it: `dx check` runs `make pre-pr` and then the review (`make review-local`: the conventions, the accepted-issue gate, the risk floor and the Claude review CI will run, on the same brief, from DiluxOne/.github's `scripts/local-review.sh`). It does not replace CI: CodeQL, the unit tests on PHP 8.4 and the real-storage suites (which need credentials) run only there. `make release` is what the maintainer runs on `main` before approving a release (see [`release.md`](release.md)).
