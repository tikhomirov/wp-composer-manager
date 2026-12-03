# Contributing

This repository is proprietary. Contributions require prior written authorization from the copyright holder.

For an authorized change:

1. Keep changes focused and add or update tests first.
2. Run `make test` and `make js-check`.
3. Keep Composer out of web requests. Do not add code that traverses, copies, backs up, or mutates `wp-content/` during migration.
4. Do not add Git submodule discovery or management.

The migration executor is not implemented yet; contributions must not present the current preflight as a migration feature.
