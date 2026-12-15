# Fixture sets

Real drawings from the releases `config/icons.php` pins, laid out the way each set lays itself out, so the tests read them with `--from` and never reach the network.

- `hero`: [Heroicons](https://heroicons.com) 2.2.0, MIT licensed.
- `lucide`: [Lucide](https://lucide.dev) 1.91.0, ISC licensed.
- `tabler`: [Tabler Icons](https://tabler.io/icons) 3.58.0, MIT licensed. `check` has no `filled` drawing here on purpose.

The archives in `../archives` are shaped like GitHub's: one top-level directory, and a pax header that names the commit. `github-hostile.tar.gz` holds entries that try to leave the directory they are unpacked into.
