# Build And Distribution

## Local development

1. Install dependencies:

```bash
composer install
```

2. Run checks:

```bash
composer test
composer lint
composer stan
```

## Build a distributable plugin zip

Run:

```bash
bash scripts/build-release.sh
```

This script will:

1. Read plugin version from `tinker-payments-wordpress.php`.
2. Stage a clean copy excluding dev-only files (`tests`, `.github`, tooling configs).
3. Run `composer install --no-dev` in the staged copy.
4. Produce `build/tinker-payments-wordpress-<version>.zip`.

## Install zip on WordPress

1. Go to `Plugins -> Add New -> Upload Plugin`.
2. Upload `build/tinker-payments-wordpress-<version>.zip`.
3. Activate plugin.

## WordPress.org release flow

1. Commit code in Git.
2. Build and test release zip using `scripts/build-release.sh`.
3. Push release files to WordPress.org SVN:
   - `trunk/` for current development version.
   - `tags/<version>/` for the exact release.
4. Keep versions synchronized:
   - Plugin header `Version`
   - `readme.txt` `Stable tag`
   - SVN tag name
