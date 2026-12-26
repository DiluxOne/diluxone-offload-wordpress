# Development

How to run the plugin from source, what tools you need, and the day-to-day commands you'll use.

For contribution rules (issues, branch naming, commit conventions, PR workflow), see the organisation's [contributing guide](https://github.com/DiluxOne/.github/blob/main/CONTRIBUTING.md) and [`CONTRIBUTING.md`](../CONTRIBUTING.md). For the test-and-quality stack, see [`testing-and-quality.md`](testing-and-quality.md). For how a change becomes a version, development builds and the release, see [`release.md`](release.md).

## What you need

| Tool | Why |
| --- | --- |
| **Docker** (Docker Desktop on macOS/Windows or Docker Engine on Linux) | Runs `wp-env` (the local WordPress stack) and the PHP toolchain (PHPCS, PHPStan, Psalm, PHPUnit, WP-CLI) without forcing you to install matching PHP extensions on the host. |
| **Node.js 22.13+** and **npm** | Boots `wp-env` (`npm run env:start` / `make env`). |
| **`make`** | Optional but recommended — wraps every common task behind a short target. See `make help`. |
| **`gh`** (GitHub CLI) | Optional — convenient for working with issues, PRs, and CI logs. |

You do **not** need PHP installed on the host. Every PHP-based command in this repo (PHPCS, PHPStan, Psalm, PHPUnit, WP-CLI) runs inside an official Docker image, mounted as your host UID so the `vendor/` directory doesn't end up root-owned.

If you do have a full PHP CLI locally (with `dom`, `mbstring`, `xml`, `xmlwriter`, `libxml`, `openssl`, `json`, `fileinfo`, `tokenizer` extensions), you can opt out of Docker via `make DOCKER=0 ...` to skip the image overhead.

## First run

```bash
git clone https://github.com/DiluxOne/diluxone-offload-wordpress.git
cd diluxone-offload-wordpress
make install     # composer install — pulls dev tooling into vendor/
make env         # boots wp-env at http://localhost:8888
```

When `make env` finishes, open <http://localhost:8888>. Log in with `admin` / `password`. The repository is mounted as `wp-content/plugins/diluxone-offload-wordpress/` — activate it from the **Plugins** screen. (`make dist` builds the folder wordpress.org receives, named after the slug.)

## Day-to-day commands

| Command | What it does |
| --- | --- |
| `make help` | List every available target with a one-line description (this is the default — `make` with no argument). |
| `make install` | `composer install` — populate `vendor/`. |
| `make env` / `make env-up` | Start `wp-env`. |
| `make env-down` | Stop `wp-env` (preserves the database). |
| `make env-clean` | Destroy `wp-env` and its volumes — use this if your dev install gets into a bad state. |
| `make lint` | PHPCS with WordPress Coding Standards. |
| `make lint-fix` | PHPCBF — auto-fix the violations PHPCS can repair. |
| `make stan` | PHPStan level 8 (no baseline). |
| `make psalm` | Psalm taint analysis (XSS / SQLi / RCE). |
| `make i18n` | `wp i18n make-pot`: regenerate `languages/diluxone-offload.pot` from the translatable strings. |
| `make i18n-check` | The same extraction into `build/`; any make-pot warning fails, as in CI. |
| `make test` | Run the unit-test suite (the default test target — fast, no WordPress runtime needed). |
| `make test-integration` | Run the integration-test suite against `wp-env` (must be `make env` first). |
| `make check` | The fast gates: lint + stan + psalm + unit tests. CI also runs integration, E2E, i18n, Plugin Check and the real-storage suite, once per change: a pull request runs them when it changes code, the push to `main` skips them when its tree is the one the pull request tested, and a daily run (or *Run workflow*) runs everything. |
| `make test-e2e` | Playwright end-to-end suite against `wp-env` (fake cloud client). |
| `make test-real` | The real-storage suite against a real Azure account (see `CONTRIBUTING.md`); `REAL_PROVIDER=s3` runs it against S3-compatible storage instead. |
| `make s3-up` / `make s3-down` | Start or remove the local S3-compatible server the S3 suite runs against: RustFS (MinIO no longer publishes images) on wp-env's network, reachable as `http://s3local:9000` from WordPress and from this machine. The first run adds `127.0.0.1 s3local` to `/etc/hosts` (with `sudo`). The `S3_E2E_*` variables point the suite at another service (`S3_E2E_PRESET`, `S3_E2E_ENDPOINT`, `S3_E2E_REGION`, `S3_E2E_ACCESS_KEY_ID`, `S3_E2E_SECRET_ACCESS_KEY`, `S3_E2E_PUBLIC_URL`, and `S3_E2E_BUCKET` for a fixed, already public bucket the suite empties before each journey instead of creating its own). |
| `make dist` | Build `build/diluxone-offload/`, what wordpress.org receives, stamped with the development version (`<next>-dev.<N>`, see [`release.md`](release.md#development-builds)) and the commit it was built from; the same build every push to `main` publishes as the **Development build** pre-release. `STAMP=0` leaves the tree's own version. |
| `make plugin-check` | wordpress.org's Plugin Check on the built dist, strict as CI: a warning fails. |
| `make review-rules` | The `wordpress-plugin` kind's review rules on the built dist, as CI's "Review rules" check: every suppression listed with its reason in `.github/review-suppressions.yml`. |
| `make review-local` | The pull request's conventions, accepted-issue gate, risk floor and Claude review, before the pull request exists (`REVIEW_ARGS="--body-file pr.md"`, `--title`, `--no-claude`). Clones [DiluxOne/.github](https://github.com/DiluxOne/.github) into `build/.dx-central` at the moving tag this repository's workflows call (`@v7` in `.github/workflows/plugin-checks.yml`, read from there) and says which commit that is, since moving the tag changes what runs; `REVIEW_CENTRAL=<path>` uses your own checkout. |
| `make docs-check` | What CI's docs job checks: relative links in every Markdown file resolve (lychee, the version CI runs) and no retired product name is back. |
| `make pre-pr` | The one check before a pull request: every check its pull request and merge queue run, one after the other, stopping at the first failure (the list is in [`testing-and-quality.md`](testing-and-quality.md#running-everything-at-once)). Needs nothing started before it: it installs what it uses and runs the slow suites in wp-envs of its own (`build/pre-pr-e2e` on ports 8892/8893 for the end-to-end suite, `build/pre-pr` for the integration suite), destroyed at the end whether a step passed or failed. Its first part is this Makefile's (`make pre-pr-own`), its second the organisation's `dx.mk`, which is kept in step by DiluxOne/.github and never edited here. The local review is not in it: `dx check` runs it after, or `make review-local`. |
| `make test-pre-pr` | The test of `make pre-pr` itself (`tests/bin/pre-pr-test.sh`): what it runs, its ports, that a failing step stops it and that its environment is always removed. Starts no container. |
| `make deploy-test` | Copy the working tree (minus `.distignore`) into a real site's `wp-content/plugins/diluxone-offload/` for a manual smoke test, stamped like `make dist`, plus the `.mo` files into `wp-content/languages/plugins/`. The site defaults to `~/repos/cst-website`; override with `SITE=/path/to/wordpress`. |
| `make release` | `make check` plus a version-alignment dry-run; fails if the PHP `Version:` header and the `readme.txt` `Stable tag:` would not match at tag time. |
| `make clean` | Wipe caches and build artefacts. |

## Configuration

The default `wp-env` setup is in [`.wp-env.json`](../.wp-env.json):

- **WordPress core**: latest stable.
- **PHP version**: 8.5, the latest release.
- **Plugin**: this repository, mounted as `diluxone-offload-wordpress`.
- **Debug mode**: `WP_DEBUG`, `WP_DEBUG_LOG`, and `SCRIPT_DEBUG` enabled. `WP_DEBUG_DISPLAY` is off so errors don't render in pages — they go to `wp-content/debug.log` instead.

To override any of these on your local machine without committing the changes, create a `.wp-env.override.json` file (it's already in `.gitignore`). See the [`@wordpress/env` docs](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/) for the full schema.

## The repository name is not the plugin slug

The repository is **`diluxone-offload-wordpress`**. The plugin slug and text
domain are **`diluxone-offload`**. Several tools guess one from the other, and
they guess differently, so every place that needs to know is told explicitly.
Before changing any of these, check which of the two names the tool actually
wants — that single question explains all five.

Where the **slug** has to be stated, because the tool would otherwise derive it
from the repository name:

| Where | What |
|---|---|
| `.github/workflows/plugin-checks.yml` | `slug: diluxone-offload` for the shared plugin checks, which build the shipped tree under that name before Plugin Check and i18n read it. |
| `.github/workflows/release.yml` | `slug: diluxone-offload` for the shared release workflow, or it targets a non-existent SVN path. |
| `Makefile` (`deploy-test`) | Copies into `wp-content/plugins/diluxone-offload/`, and the `.mo` files into `wp-content/languages/plugins/`. |

Where the **repository name** is correct and must be left alone, because
`wp-env` mounts the plugin under the checkout's directory name:

| Where | What |
|---|---|
| The shared `plugin-tests-wp` workflow | `wp plugin activate` with the repository name. |
| `.github/workflows/tests-real-azure.yml`, `tests-real-s3.yml` | The same: they activate the plugin in wp-env under the repository name. |
| `Makefile` (`test-integration`, coverage) | The same name in the activate and in the phpunit paths. |

### Why the bundled `.mo` files need copying

The plugin does not call `load_plugin_textdomain()` — Plugin Check has
discouraged it since WordPress 4.6 — and without that call WordPress reads
plugin translations only from `wp-content/languages/plugins/`. See
`get_paths_for_domain()` in `wp-includes/class-wp-textdomain-registry.php`.
So `languages/*.mo` sitting inside the plugin folder is inert: the site renders
in English with eight complete locales on disk. `make deploy-test` puts them
where wordpress.org will install the language packs once the plugin is
published.

## Manual install (alternative)

If you'd rather use your own WordPress setup instead of `wp-env`, clone this repo directly into `wp-content/plugins/diluxone-offload/` of your existing WordPress install. The plugin has no build step — it runs straight from source.

You'll lose the convenience of `make env*`, but `make lint` / `make stan` / `make test` / etc. all work exactly the same, because they don't depend on a running WordPress.

## Docker image overrides

The Makefile uses these images by default:

| Variable | Default | Where it's used |
| --- | --- | --- |
| `COMPOSER_IMAGE` | `composer:2` | `make install`, `make lint`, `make stan`, `make test*` |
| `PHP_IMAGE` | `php:8.5-cli` | `make psalm`, `make review-rules`, and WP-CLI for `make i18n` and `make i18n-check`, on the PHP the tools run on |
| `WP_CLI_PHAR` | `build/tools/wp-cli.phar` | Where `make wp-cli` installs WP-CLI for `make i18n` and `make i18n-check` |
| `DOCKER_NET` | `--network host` | `make test-integration` |

WP-CLI is not an image of this repository: its version is pinned once for the organisation, in `tools/versions.yml` of [DiluxOne/.github](https://github.com/DiluxOne/.github), which CI reads too, so `make i18n-check` runs the WP-CLI CI runs (a new WP-CLI can change what `make-pot` extracts and warns about: 3.x no longer finds a translators comment written before a ternary's `?` or `:`). `make wp-cli`, which `make i18n` and `make i18n-check` run first, installs that version's phar with DiluxOne/.github's `scripts/tool.sh`, which checks its SHA-512, into `build/tools/`, which never ships, and the phar runs in `PHP_IMAGE` (with `DOCKER=0`, on the host's `php`). A new WP-CLI is a pull request to DiluxOne/.github's `tools/versions.yml`; no WP-CLI version is typed here. The other defaults stay floating because pinning to a digest in-repo would force a Makefile change every time the upstream image moves. Override any of them for byte-for-byte reproducibility, e.g. `make stan COMPOSER_IMAGE=composer:2.7.7`.

`--network host` is **not** supported on Docker Desktop for macOS or Windows. If you're on those platforms, set `DOCKER_NET=` (empty) and arrange the integration tests' connectivity another way (e.g. by running them inside the `wp-env` container).
