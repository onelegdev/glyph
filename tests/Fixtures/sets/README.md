# Fixture sets

Real drawings from the releases `config/glyph.php` pins, laid out the way each set lays itself out, so the tests read them with `--from` and never reach the network.

- `hero`: [Heroicons](https://heroicons.com) 2.2.0, MIT licensed.
- `lucide`: [Lucide](https://lucide.dev) 1.91.0, ISC licensed. The `.json` beside each drawing is Lucide's own, and `loader-circle.json` records the name it used to have, `loader-2`.
- `lucide-map`: the Lucide drawings of every Lucide name in `resources/maps/core.php`, and `pencil`, which the teams starter kit names in an expression. `glyph:migrate` reads it to migrate the starter kits without reaching the network.
- `tabler`: [Tabler Icons](https://tabler.io/icons) 3.58.0, MIT licensed. `check` has no `filled` drawing here on purpose.

The archives in `../archives` are shaped like GitHub's: one top-level directory, and a pax header that names the commit. `github-hostile.tar.gz` holds entries that try to leave the directory they are unpacked into.
