# Spec 0005 — Publication

- **Status**: approved
- **Approved by / date**: Rodrigo Borges, 2026-12-17

## Goal

Allow `composer require rodrigoborges/python-parser`, with traceable versions.

## What goes in the repository

- `README.md` in English: installation, short example, supported versions, limits and differences from `ast`.
- `CHANGELOG.md` (Keep a Changelog), `LICENSE` (MIT), `SECURITY.md` and a validated `composer.json`.
- `.gitattributes` with `export-ignore` for tests, specs and CI.

## Steps

| # | Step | Who |
|---|---|---|
| 1 | Create the public repository on GitHub | Rodrigo |
| 2 | Review the whole history for secrets or third-party data, before the first push | The maintainer |
| 3 | First push and protection of `main` (changes only by PR, with a green CI) | Rodrigo |
| 4 | Register the package on Packagist and turn on the automatic update | Rodrigo |
| 5 | Create the `v0.1.0` tag; the CI checks the version in the changelog and creates the release | Authorized by Rodrigo |
| 6 | Install it in an empty project and run the README example | The maintainer |

## Versions

- `0.1.0`: specs 0002 to 0004 implemented.
- `1.0.0`: after spec 0006, with the API confirmed by a real consumer.

A published version is not changed and its tag is not moved. A defect is fixed with a new version.

## Acceptance criteria

- [ ] The package installed in an empty project runs the README example.
- [ ] The downloaded package has no tests, specs or CI files.
- [ ] A tag without a matching section in the changelog makes the CI fail.
- [ ] No name of a company, customer or private system appears in the files or in the history.
