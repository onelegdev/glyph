# Release Notes

## [Unreleased](https://github.com/onelegdev/icons/compare/v0.1.0...main)

### Added

- `icons:scan --fail-on-missing` exits with a failure when a used icon has no file and is not drawn by Flux, for CI.

### Changed

- `icons.paths` includes `config` by default, so `icons:scan` and `icons:migrate` find icons named in navigation arrays kept in config files. A published `config/icons.php` keeps its own list.
- `icons:migrate` no longer accepts its plan on its own without a prompt (`-n`, CI): it changes nothing unless `--yes` (`-y`) is given.
- `icons:migrate --force` is now `--allow-dirty`, so it is not mistaken for Laravel's `--force` that skips a confirmation. `--force` is no longer accepted.


## [v0.1.0](https://github.com/onelegdev/icons/releases/tag/v0.1.0) - 2026-12-14

Initial pre-release.

### Added

- `icons:add`: Flux icon components from Heroicons, Lucide, Tabler, Phosphor, Bootstrap Icons, Remix Icon and Material Symbols, each at a pinned release. Every icon answers `outline`, `solid`, `mini` and `micro`, and none throws on `solid`. Run without names to search a set.
- `icons:sets`: the configured sets, the release each is pinned to, and what is cached.
- `icons:scan`: every icon a project names, the set it is drawn from, what draws it, and the icons Flux draws by name and inline. `--json` for CI.
- `icons:migrate`: moves a project's icons to another set, including the ones Flux and Flux Pro draw inside their own components, with a dry run, a git check, and cleanup of the icons it wrote.
- `icons:status`: which generated icons were redrawn, renamed or dropped upstream since they were written, and `--update` to regenerate them.
- A map of every icon Flux, Flux Pro and the Livewire starter kit draw by name, in all seven sets, held to the manifest of each set's pinned release. Applications add or change rows in `icons.map`.
- A lockfile, `resources/views/flux/icon/.icons.lock.json`, recording the set, release and drawings behind each generated icon.
- A Laravel Boost skill.
