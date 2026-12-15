# Fixture projects

The views of the [Livewire starter kit](https://github.com/laravel/livewire-starter-kit), MIT licensed, copied as they are so `glyph:scan` is tested against the project it will meet most often.

- `starter-kit`: `resources/views` of `main` at `64b7a012eead6794aff91acdb94beeff3b75322e`.
- `starter-kit-teams`: `resources/views` of `teams` at `3eefc455eb107d73cb4d3f6e12631ef083e40788`, which adds `<flux:icon name="…">` and an icon chosen by a ternary.

What `glyph:scan --json` reports for each is kept as a snapshot in `tests/.pest/snapshots/Feature/ScanCommandTest`. When the scanner changes what it reports, run `vendor/bin/pest --update-snapshots` and read the difference by hand before committing it.

`glyph:migrate --to=lucide` migrates a copy of each, and what it changed is kept as a snapshot in `tests/.pest/snapshots/Feature/MigrateCommandTest`: every line it rewrote, and every icon file with what it draws. So is the same kit migrated back to Heroicons.
