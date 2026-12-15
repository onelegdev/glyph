# Contribution Guide

Thank you for considering contributing to Icons! Please review the following guidelines before submitting a pull request.

For significant changes, please open an issue first so we can discuss the approach.

## Process

1. Fork the project
2. Create a new branch
3. Code, test, commit, and push
4. Open a pull request detailing your changes

## Guidelines

- Ensure the coding style passes by running `composer lint`.
- Send a coherent commit history, making sure each commit in your pull request is meaningful.
- You may need to [rebase](https://git-scm.com/book/en/v2/Git-Branching-Rebasing) to avoid merge conflicts.
- Please remember that we follow [SemVer](http://semver.org/).

## Setup

Clone your fork, then install the dev dependencies:

```bash
composer install
```

## Lint

Lint your code:

```bash
composer lint
```

## Tests

Run all tests:

```bash
composer test
```

## Icon set manifests

`resources/manifests` holds every name the release each set pins draws, and the names those icons used to have. After changing a pin in `config/icons.php`, fetch the new releases and write them again:

```bash
composer manifests
```

Commit what it writes. The mapping tests hold every name in `resources/maps/core.php` to these files, so a name the new release dropped fails there.
