# Composer WordPress Manager

This plugin provides package search in separate Packagist, GitHub, and WordPress.org tabs. Package changes run through the bundled `engine/bin/wp-composer` CLI worker, never in an AJAX request.

## Requirements

- WordPress 6.6 or newer
- PHP 8.3 or newer for the plugin and bundled engine
- Composer 2 available to the PHP CLI worker
- A system cron entry that runs the CLI worker once per minute

The plugin admin page displays the command for the current site root. The CLI identity must have permission to change the site's Composer files, `vendor/`, and the selected package destination. AJAX only queues work; it does not start Composer.

## Package operations

- **Composer** searches Packagist packages.
- **GitHub** searches public repositories; the Composer package name from each repository's `composer.json` must be entered before checking dependencies.
- **WordPress** searches WordPress.org plugins/themes and installs through WPackagist using Composer.
- The Composer solver runs before installation. Conflicts fail the task without changing the project's Composer metadata. Installation checks the solver again immediately before writing.
- Direct dependencies returned by a source search can be checked and updated individually; updates also run a solver pass and preserve a rollback snapshot for the selected package and Composer files.
- Existing plugin/theme directories are treated as unowned and block installation. The manager does not inspect or manage git submodules.

## Migration status

The current release exposes a **read-only migration preflight**. It reports whether the site matches a supported legacy layout or already has WordPress core in `wp/`. It does not execute a migration yet. Preflight and migration design intentionally exclude `wp-content/` from path enumeration, snapshots, and file operations.

## Build and verification

From the repository root:

```sh
make composer-manager-test
make composer-manager-env-reset
make composer-manager-env-install
make composer-manager-env-smoke
make composer-manager-env-integration
make composer-manager-build
```

The isolated clean WordPress environment uses its own Docker network, database, and volumes. The build archive is written to `.build/wp-composer-manager-plugin.zip`.
