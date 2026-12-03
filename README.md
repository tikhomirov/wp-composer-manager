<div align="center">

# Composer WordPress Manager

**Manage Composer dependencies for WordPress from a focused admin screen.**

[![CI](https://github.com/tikhomirov/wp-composer-manager/actions/workflows/ci.yml/badge.svg)](https://github.com/tikhomirov/wp-composer-manager/actions/workflows/ci.yml)
![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![WordPress 6.6+](https://img.shields.io/badge/WordPress-6.6%2B-21759B?logo=wordpress&logoColor=white)
![Composer 2](https://img.shields.io/badge/Composer-2-885630?logo=composer&logoColor=white)
![License: Proprietary](https://img.shields.io/badge/license-proprietary-lightgrey)

</div>

---

> **Project status: early development.** Package search, solver-gated install/update, and the CLI queue are implemented. The migration screen is read-only preflight; automatic migration is not available yet.

## What it does

| Source | Search | Install/update path |
| --- | --- | --- |
| Composer | Packagist | Composer CLI |
| GitHub | Public PHP repositories | Composer VCS repository |
| WordPress | WordPress.org plugins and themes | WPackagist through Composer |

Before a change, Composer resolves the dependency graph in an isolated workspace. Conflicts stop the operation. Install and update run as queued CLI jobs, with a second solver check immediately before mutation. The recovery journal is a fallback for failed file operations; it does not reverse database changes or external side effects from package code.

## Safety boundaries

- The web document root does not change.
- Migration preflight does not enumerate, copy, hash, back up, or mutate `wp-content/`.
- Package operations touch only the selected Composer dependency and its configured destination. Existing plugin/theme directories block installation unless Composer Manager owns the operation.
- Git submodules are outside the manager's scope. It does not discover or convert them.
- Composer runs only in the system CLI worker, never in the AJAX request.
- Each catalog has its own search adapter and results. GitHub package names are entered explicitly; the manager does not infer a Composer package name from a repository or WordPress slug.

## Requirements

- WordPress 6.6+
- PHP 8.3+
- Composer 2 available to the PHP CLI user
- A writable Composer project and a system cron entry for the CLI worker
- Outbound HTTPS access to Packagist, GitHub, and WordPress.org as needed

The admin screen prints the exact cron command for the detected site root. The CLI user needs write permission for `composer.json`, `composer.lock`, `vendor/`, and selected package destinations.

## Installation

Download the latest `wp-composer-manager.zip` from the [GitHub Releases](https://github.com/tikhomirov/wp-composer-manager/releases) page, then install it through **Plugins → Add New → Upload Plugin**. Activate **Composer WordPress Manager** and configure the cron command shown on its admin page.

For source development, clone this repository and run:

```bash
make install-dev
make test
make build
```

The installable archive is written to `build/wp-composer-manager.zip`.

## Development

The repository is split into two small packages:

- [`plugin/`](plugin/) — WordPress admin UI, package catalogs, queue, and integration tests.
- [`engine/`](engine/) — dependency-free PHP CLI engine; Composer itself remains the dependency solver.
- [`tests/composer-manager/`](tests/composer-manager/) — disposable Docker environment for clean WordPress integration checks.

Useful commands:

```bash
make test                 # engine and plugin unit tests
make js-check             # admin JavaScript syntax
make build                # installable plugin ZIP
make env-reset            # fresh isolated WordPress + database
make env-install          # install WordPress and activate the plugin
make env-integration      # queue, solver, install/update, uploads sentinel
make env-down             # stop the isolated environment
```

The Docker test environment uses a dedicated network and named volumes; it does not connect to another WordPress project.

## Migration status

The Migration tab currently performs a read-only layout check. It can recognize the target `wp/` layout and a supported root-level WordPress core layout, but it does not move core files or generate Composer metadata. Do not use this release to migrate a live legacy installation.

## Language

English documentation: this file. Русская документация: [`README.ru.md`](README.ru.md).

## License

This project is proprietary. No permission to copy, modify, redistribute, or use it is granted by publication of this repository. See [`LICENSE`](LICENSE).
