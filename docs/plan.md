# Plan: onelegdev/icons

Två delar:

1. **`icons:add`**: ladda ner ikoner från valfritt bibliotek (Heroicons, Lucide, Tabler, Phosphor, Bootstrap, Remix, Material) som Blade-komponenter som Flux kan använda. Det är `flux:icon` fast för alla set, med låst version.
2. **`icons:scan` och `icons:migrate`**: hitta varje ikon i ett projekt och byt till det bibliotek man vill använda. Det gäller också ikonerna som Flux och Flux Pro ritar inuti sina egna komponenter.

---

## 1. Underlag

### Hur `flux:icon` fungerar (livewire/flux, `src/Console/IconCommand.php`)

- Kommandot hämtar en SVG i taget från `raw.githubusercontent.com/lucide-icons/lucide/main/icons/{namn}.svg` och skriver den till `resources/views/flux/icon/{namn}.blade.php`.
- Det finns bara en källa (Lucide `main`). Versionen låses inte, inga alias läses och ingen lockfil skrivs.
- Varianterna `outline`, `mini` och `micro` blir `size-6`, `size-5` och `size-4` med stroke 2, 2.25 och 2.5. **`solid` kastar ett exception.**

### Fakta om Flux som planen bygger på

- `FluxServiceProvider` (rad 41–46 i v2.22) registrerar appens `resources/views/flux` **före** paketets egna stubs. En fil i appens `resources/views/flux/icon/x-mark.blade.php` ersätter därför Flux `x-mark` överallt, även inuti Flux egna komponenter. Del 2 bygger på det.
- Flux free levererar alla 316 Heroicons och en egen `loading`-spinner.
- Flux och Flux Pro anropar sina ikoner internt med `micro` (64 ställen), `mini` (38), `outline` och på några ställen `solid` (via `iconVariant`). **En genererad ikon får aldrig kasta på `solid`.** Flux egen Lucide-stub gör det, så en app som kör `flux:icon` och skuggar en intern ikon kan krascha.
- En del Flux-ikoner är inline-SVG och kan inte bytas via ikonfiler: statusikonerna i toast, sidebar collapse, verktygsfältet i editorn (Pro) och pilarna i calendar och date-picker (Pro). De går bara att rapportera.

### Shape har redan motorn (onelegdev/shape)

| Del | Vad den gör |
| --- | --- |
| `IconSet` | ett set i config, med en mönstermatris stil × storlek (`24/solid/{name}.svg` osv.), sparse fallback och `flatten` |
| `Icons/IconSource` + `DirectorySource`, `GitHubSource`, `NpmSource` (`ArchiveSource`) | hämtar, cachar, kontrollerar integritet och storleksgräns, packar upp via `PharData` |
| `Icons/Component` | renderar en Blade-komponent från ett antal ritningar, med licensheader och revision |
| `ResolvesIconSets`, `GeneratesIcons` | lockfil, digest, destination, `--from`, `--ref`, `--offline`, `--force` |
| `shape:icon`, `:all`, `:replace`, `:status` | samma flöde som vi vill ha |
| `config/shape.php` → `icon_sets` | 7 set konfigurerade, med slot-mappning för 14 roller |

### Starter kits (laravel/livewire-starter-kit, grenarna main, teams, workos och workos-teams)

- Kittet använder omkring 30 Heroicons via `<flux:icon.x>`, `<flux:icon name="x">`, `icon="x"` och `icon:trailing="x"`.
- Kittet levererar själv fyra **Lucide**-ikoner i `resources/views/flux/icon/`: `book-open-text`, `chevrons-up-down`, `folder-git-2` och `layout-grid`. Ett nytt projekt blandar alltså redan två set.
- React- och Svelte-kitten är samma app ritad i Lucide (`LoaderCircle`, `EyeOff`, `KeyRound`, `LogOut` …). De fungerar som Laravels egen facit för hur kittets Heroicons motsvaras i Lucide.

### Lucide byter namn

Exempel på `main` i dag (senaste release är 1.91.0, 2026-12-12):

- `triangle-alert` är nu `triangle-exclamation-point`.
- `trash-2` är ett utfasat alias för `trash`.
- `fingerprint` finns inte längre som fil.

De gamla namnen ligger kvar som `aliases` i `icons/{namn}.json`. Därför måste vi **låsa version och läsa alias**. Annars slutar en mappning att fungera tyst.

---

## 2. Arkitektur

```
src/
  IconsServiceProvider.php
  Icons.php                      Facade-rot: map(), resolve(), sets()
  Sets/
    IconSet.php                  portad från Shape
    SetRepository.php            läser config('icons.sets')
    Manifest.php                 namn + alias per set och version
  Sources/
    IconSource.php               portade från Shape
    DirectorySource.php
    ArchiveSource.php
    GitHubSource.php
    NpmSource.php
  Targets/
    Target.php                   interface: directory(), path(), lockPath(), cells(), render()
    FluxTarget.php               resources/views/flux/icon, Flux-kontraktet
    Drawing.php                  en käll-SVG: rotattribut + innehåll, vägrar PHP/Blade/script
  Lockfile.php                   .icons.lock.json: namn → set, version, digest
  Mapping/
    IconMap.php                  koncept ↔ namn per set, omvänt index, overrides
  Scanning/
    Scanner.php                  hittar referenser i Blade och PHP
    Reference.php                fil, offset, rad, mönster, namn, set, dynamisk?
    Classifier.php               vilket set ett namn kommer ifrån
  Migration/
    MigrationPlan.php            referens → målnamn, gissningar, omappade
    Rewriter.php                 offset-baserade ändringar per fil
  Console/Commands/
    AddCommand.php               icons:add
    SetsCommand.php              icons:sets
    ScanCommand.php              icons:scan
    MigrateCommand.php           icons:migrate
    StatusCommand.php            icons:status (fas 5)
config/icons.php                 set, target, sökvägar, cache, map-overrides
resources/maps/core.php          mappningen (se avsnitt 3)
resources/manifests/{set}.json   alla namn + alias för låst version (genereras)
```

Skelettets placeholders tas bort: migreringen, routes, placeholder-vyn, lang, public och `icons:placeholder`. Paketet har ingen databas och inga routes.

### Genererad komponent (Flux-kontraktet)

```blade
@blaze(fold: true)

{{-- Lucide (https://lucide.dev), ISC. lucide-static@1.91.0. Generated by onelegdev/icons; don't hand-edit. --}}

@props(['variant' => 'outline'])

@php
$classes = Flux::classes('shrink-0')->add(match ($variant) {
    'outline', 'solid' => '[:where(&)]:size-6',
    'mini' => '[:where(&)]:size-5',
    'micro' => '[:where(&)]:size-4',
});
$strokeWidth = match ($variant) { 'mini' => 2.25, 'micro' => 2.5, default => 2 };
@endphp

<svg {{ $attributes->class($classes) }} data-flux-icon data-slot="icon" aria-hidden="true" … >…</svg>
```

- **Set med flera storlekar** (Heroicons) får en egen ritning per variant: `outline` → 24/outline, `solid` → 24/solid, `mini` → 20/solid, `micro` → 16/solid. Shapes matris löser det redan.
- **Set med en stil** (Lucide) styrs av stroke-bredden. `solid` faller tillbaka på setets fyllda stil om den finns (Tabler `filled`, Phosphor `fill` …) och annars på outline. Den kastar aldrig.
- **Per-koncept-klass** från mappningen, till exempel `animate-spin` på `loading`.
- **Lockfil** `resources/views/flux/icon/.icons.lock.json`: namn → set, version och digest. Den gör det möjligt för scanner och `icons:status` att veta vad vi själva har skrivit. En ikon som skrivs under ett annat namn än setets (Lucides `x` som `x-mark`) får också setets eget namn (`name`). En lockfil utan poster tas bort.

---

## 3. Mappningsfilen

### Format

Tabellen är nycklad på **koncept**, inte på Heroicons-namn. Starter kittet använder Lucide-namn (`chevrons-up-down`, `layout-grid`) som också måste kunna slås upp.

```php
// resources/maps/core.php
return [
    'close' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'hero' => 'x-mark',
        'lucide' => 'x',
        'tabler' => 'x',
        'phosphor' => 'x',
        'bootstrap' => 'x-lg',
        'remix' => 'close',
        'material' => 'close',
    ],
    'loading' => [
        'used_by' => ['flux', 'flux-pro', 'starter-kit'],
        'class' => 'animate-spin',
        'hero' => 'loading',          // Flux egen spinner, ingen Heroicon
        'lucide' => 'loader-circle',
        // …
    ],
];
```

- **Uppslag:** (från-set, namn) normaliseras via manifestets alias, sedan koncept och sedan (till-set, namn). Ett omvänt index byggs en gång.
- **Overrides:** appen kan lägga till eller ändra rader i `config('icons.map')`.
- **`null`** betyder "setet har inget". Raden rapporteras då som en lucka i stället för att gissas.
- **Lista** (`'lucide' => ['folder', 'folder-git-2']`): det första namnet ritas vid migrering *till* setet, och alla namnen läses tillbaka till konceptet. Det täcker kittets Lucide-ikoner utan att en vanlig `folder` blir `folder-git-2`.
- **Omappade namn:** om samma namn finns i målsetet blir det en *gissning*. Gissningar visas separat och kräver `--accept-guesses`.
- **Flux Pro:** filen innehåller bara ikon*namn* (fakta om vilka namn Flux Pro anropar), ingen kod från Pro.

### Innehåll i v0.1: 46 koncept

F = används internt i Flux, P = internt i Flux Pro, K = starter kittet.

| Heroicons | Lucide | | Heroicons | Lucide | |
| --- | --- | --- | --- | --- | --- |
| check | check | F P K | arrow-path | refresh-cw | K |
| chevron-down | chevron-down | F P K | arrow-right-start-on-rectangle | log-out | K |
| chevron-left | chevron-left | F P | bars-2 | menu | K |
| chevron-right | chevron-right | F P K | cog | settings | K |
| chevron-up | chevron-up | F | computer-desktop | monitor | K |
| chevron-up-down | chevrons-up-down | P K | document-duplicate | copy | K |
| clipboard-document | clipboard | F P | envelope | mail | K |
| clipboard-document-check | clipboard-check | F P | finger-print | fingerprint-pattern¹ | K |
| exclamation-triangle | triangle-exclamation-point¹ | F | home | house | K |
| eye | eye | F K | information-circle | info | K |
| eye-slash | eye-off | F K | key | key-round | K |
| globe-alt | globe | F P | lock-closed | lock-keyhole | K |
| loading | loader-circle | F P K | moon | moon | K |
| magnifying-glass | search | F P K | qr-code | qr-code² | K |
| minus | minus | F P | sun | sun | K |
| slash | slash | F | trash | trash¹ | K |
| user | user | F | user-plus | user-plus | K |
| x-mark | x | F P K | users | users | K |
| calendar | calendar | P | x-circle | circle-x | K |
| clock | clock | P | book-open | book-open, book-open-text | K (Lucide i kittet) |
| cloud-arrow-up | cloud-upload | P | folder | folder, folder-git-2 | K (Lucide i kittet) |
| document | file | P | squares-2x2 | layout-grid | K (Lucide i kittet) |
| eye-dropper | pipette | P | | | |
| plus | plus | P K | | | |

¹ Har bytt namn i Lucide 1.x (`triangle-alert`, `fingerprint`, och `trash-2` som nu är `trash`). Raden skrivs med namnet i den låsta versionen, och gamla namn löses via alias.
² Avstämt mot React- och Svelte-kitten fil för fil (fas 2). Där de valt en annan ikon behålls den direkta motsvarigheten, och raden har en kommentar: 2FA-vyn ritar `scan-line` där Livewire-kittet har `qr-code`, och passkey-prompten ritar `key-round` där Livewire-kittet har `finger-print`.

`loading` finns inte i Heroicons utan är Flux egen spinner. Valideringen godtar därför Flux egna stubs i hero-kolumnen.

Kolumnerna för Tabler, Phosphor, Bootstrap, Remix och Material fylldes i fas 5 och har granskats på ett kontaktark mot Heroicons och Lucide. Shapes val (`icon_sets.*.slots`) återanvänds för de glyfer som finns i båda, utom Phosphors spinner: `circle-notch` (en båge) i stället för `spinner-gap` (ekrar), av samma skäl som Shape självt valde båge för Tabler och Remix. Fyra set saknar något, och där ritar Flux sin egen Heroicon: Phosphor och Remix saknar `clipboard-check` och `slash`, Material `slash` och Bootstrap `loading`.

### Validering

- `resources/manifests/{set}.json` genereras av ett composer-script (`composer manifests`, ett workbench-kommando) för den låsta versionen av varje set: alla namn plus alias. Var ett set sparar sina alias anges med `aliases` i set-configen (`{name}.json` för Lucide).
- Ett test kontrollerar att varje cell i mappningen finns i sitt sets manifest. Ett namnbyte uppströms blir då ett rött test i stället för en tyst lucka.

---

## 4. Kommandon

| Kommando | Vad det gör |
| --- | --- |
| `icons:add {icons*} --set= --from= --ref= --offline --force` | Som `flux:icon`, för alla set. Utan argument öppnas en interaktiv sökning med Laravel Prompts `search()` mot manifestet. `lucide.bell` anger setet på namnet. |
| `icons:sets` | Listar konfigurerade set, låst version och om de finns i cachen. |
| `icons:scan {--path=*} {--json}` | Rapporterar varje ikon: namn, set, antal, filer, om mappning finns och om filen finns. `--json` är tänkt för CI. |
| `icons:migrate --to= {--from=} {--dry-run} {--shadow-only} {--accept-guesses} {--path=*} {--source=} {--ref=} {--offline} {--allow-dirty} {--y|yes}` | Byter set i projektet (avsnitt 5). `--from` anger setet att flytta *från*, så katalogen med SVG:er heter `--source` här (`--from` i `icons:add`). |
| `icons:status {--set=} {--from=} {--ref=} {--offline} {--update}` | Visar ikoner vars ritning har ändrats, bytt namn eller försvunnit uppströms (port av `shape:icon:status`, fas 5). `--update` genererar om dem under samma filnamn. Det behövs för skuggade ikoner, som `icons:add` inte kan skriva. |

### Vad scannern hittar

Scannern läser källfilen, inte kompilerad Blade. Varje träff sparas med offset, så att omskrivningen kan göras exakt och baklänges per fil.

| Mönster | Exempel | Åtgärd |
| --- | --- | --- |
| `<flux:icon.NAMN` | `<flux:icon.x-mark />` | skrivs om |
| `<flux:icon name="NAMN"` / `icon="NAMN"` | `<flux:icon name="users" />` | skrivs om |
| `icon`, `icon:trailing`, `icon:leading`, `icon-trailing` på `<flux:*>` | `<flux:button icon="plus">` | skrivs om |
| `:icon="'NAMN'"` (strängliteral) | | skrivs om |
| `</flux:icon.NAMN>` | stängande tagg | skrivs om tillsammans med den öppnande, räknas inte som användning |
| `:icon="$x"`, `:$icon`, `icon="{{ $x }}"`, `'icon' => 'home'` i PHP | navigationsarrayer, ternärer | rapporteras som heuristik, skrivs inte om. Strängar i uttrycket som läses som ikonnamn och inte jämförs, konkateneras eller används som nyckel blir kandidater (`$role === 'member' ? 'eye' : 'pencil'` ger `eye` och `pencil`) |
| Flux interna anrop | `x-mark` i modal, `chevron-down` i select | skuggas (avsnitt 5) |
| Inline-SVG i Flux | toast, editor | rapporteras som "går inte att byta" |
| Filer i `resources/views/flux/icon/` | kittets 4 Lucide-ikoner | klassas via lockfil, `Credit: Lucide`-header eller manifest |

Scannern läser alla `.php`-filer under sökvägarna (även klasser som renderar Blade från en sträng) och hoppar över Blade-kommentarer, men behåller deras rader så att offset och radnummer stämmer. `vendor`, `node_modules`, `storage` och `bootstrap/cache` hoppas över bara överst i en skannad katalog, eftersom `resources/views/vendor` är publicerade vyer som appen äger.

Så avgör `Classifier` vilket set ett namn tillhör:

1. Lockfilen.
2. Headern i en befintlig ikonfil. Krediten känns igen på värdnamnet i setets `notice` (`lucide.dev`, `heroicons.com` …).
3. Flux egen Heroicons-lista.
4. Manifesten, med appens eget set (`icons.set`) först.
5. Om inget av det ger svar räknas ikonen som `custom` och lämnas orörd.

Steg 1 och 2 gäller bara när ikonfilen finns. En post i lockfilen utan fil är inaktuell.

Rapporten anger också vad som ritar varje namn: `app` (en ikonfil i `icons.path`), `flux` (Flux egen stub) eller `missing`. En ikon som används men saknas ritar ingenting, och kommandot varnar för den. Vilka Flux-paket appen har (`livewire/flux`, `livewire/flux-pro`) läses från Composer, och bara deras interna anrop och inline-SVG:er tas med.

---

## 5. Migreringsflödet (`icons:migrate --to=lucide`)

1. **Scanna** och klassa varje referens.
2. **Mappa** varje namn till målsetet. Resultatet delas upp i *mappade*, *gissningar* och *saknas*. Saknar målsetet ikonen men Flux ritar samma sak som Heroicon, skrivs namnet om till Heroicon-namnet och en fil från ett annat set som står i vägen tas bort (Lucides `loader-circle` blir `loading` vid flytt till Bootstrap). Med `--shadow-only` gäller det bara där namnen är samma. Namn som redan ritas av målsetet, `custom`-namn och namn från ett annat set än `--from` lämnas orörda. Detsamma gäller ett namn som ritas av en egen fil i ikonkatalogen utan kredit: det är någons egen ritning.
3. **Visa planen:** tabeller med gammalt namn, nytt namn och antal ställen, gissningar, luckor, dynamiska referenser med förslag, Flux interna namn, ikonfiler (skriv, ersätt, behåll, ta bort) och ändringar per fil. `--dry-run` slutar här.
4. **Kontrollera git** innan frågan ställs, så att ingen svarar ja och sedan nekas: filerna som ändras (vyerna, ikonkatalogen och en publicerad `config/icons.php`) ska vara incheckade, så att `git diff` och `git checkout` fungerar som ångra. `--force` hoppar över kontrollen. Sedan ställs en fråga med `confirm()`.
5. **Generera** målikonerna med samma motor som `icons:add`, i minnet. Saknar setet en ritning, eller har en fil ändrats sedan scanningen, avbryts allt innan något skrivs.
6. **Skugga Flux interna namn:** för varje F- och P-koncept skrivs målritningen under *Heroicons-namnet* (`x-mark.blade.php` innehåller då Lucides `x`). Det är det enda sättet att nå ikonerna inuti Flux-komponenterna utan att publicera dem. En fil som `flux:icon` har skrivit ersätts, eftersom den kastar på `solid`. Vid migrering till Heroicons ritar Flux själv, och filer från andra set som står i vägen tas bort.
7. **Skriv om** appens egna anrop till målnamnen (`<flux:icon.x-mark>` blir `<flux:icon.x>`). Dynamiska referenser skrivs inte om, men målikonen genereras så att det räcker att byta namnet för hand. `--shadow-only` hoppar över det här steget och skuggar i stället allt. Då ändras inga mallar, men namnen i koden stämmer inte längre med vad som ritas. En senare migrering utan `--shadow-only` skriver om namnen (lockfilens `name` säger vad varje fil ritar).
8. **Städa:** ta bort ikonfiler som vi själva har genererat (enligt lockfilen) för namn som migreringen skrev bort. Bara dem: en fil som inget verkade använda före migreringen lämnas, eftersom scannern inte ser varje väg ett namn tar till Flux (till exempel en egen komponent som skickar vidare sin `icon`). Filer vi inte har skrivit rapporteras men behålls. Kör `view:clear` och sätt `icons.set` i en publicerad config, annars visas hur.

Koncept-klassen (`animate-spin` på `loading`) läggs på av både `icons:migrate` och `icons:add`, så att en genererad `loader-circle` snurrar oavsett vilket kommando som skrev den.

---

## 6. Testning

- **Inget nätverk i testerna.**
  - Små fixture-set i `tests/Fixtures/sets/{hero,lucide,tabler}` används via `--from`.
  - `Http::fake()` används för GitHub- och npm-källorna (tarball, integritet, fel).
- **Golden-tester:** fixture-projekt med vyer kopierade från livewire-starter-kit (MIT), `main` och `teams` (`tests/Fixtures/projects`).
  - `icons:scan` ska ge en förväntad rapport. Rapporterna sparas som Pest-snapshots och uppdateras med `--update-snapshots`.
  - `icons:migrate --to=lucide` ska ge en förväntad diff och förväntade ikonfiler, också som snapshots. Lucide-ritningarna läses från `tests/Fixtures/sets/lucide-map` (varje Lucide-namn i mappningen plus `pencil`). Samma kit migrerat tillbaka till Heroicons har en egen snapshot.
- **Render-tester:** `livewire/flux` som require-dev. Testerna kontrollerar att en skuggad `x-mark` faktiskt ritas inuti `<flux:modal>`, och att `variant="solid"` inte kastar.
- **Mappningstester:** varje cell finns i manifestet, inga dubbletter per set, och varje F/P/K-namn täcks.
- **Övrigt:** arch-tester och 100 % type coverage enligt skelettets regler.

## 7. Beroenden

- **require:** `illuminate/console`, `illuminate/filesystem`, `illuminate/http`, `illuminate/support`, `laravel/prompts`, `ext-zlib`.
  - `PharData` används för tar.gz, precis som i Shape.
- **suggest:** `livewire/flux`.
- **require-dev:** `livewire/flux`, för render-testerna.

---

## 8. Faser

| Fas | Innehåll | Klar när |
| --- | --- | --- |
| **0. Städa skelettet** | Ta bort placeholders, sätt config-strukturen, lägg till beroenden, skriv composer-beskrivningen | `composer test` är grönt utan placeholders |
| **1. Motor + `icons:add`** | Porta `IconSet`, sources, cache, lock och `Component` från Shape. Bygg `FluxTarget`, `icons:add`, `icons:sets` och sökning med Prompts. Heroicons och Lucide först, sedan de fem andra seten via config | `icons:add lucide.bell` ger en Flux-ikon med låst version som klarar alla fyra varianterna |
| **2. Manifest + mappning v0.1** | `composer manifests`, alias-normalisering och `resources/maps/core.php` med 46 koncept (hero ↔ lucide), avstämda mot React- och Svelte-kitten | Valideringstestet är grönt |
| **3. `icons:scan`** | `Scanner`, `Classifier`, tabell- och JSON-rapport | Golden-testet mot starter kittet går igenom |
| **4. `icons:migrate`** | `MigrationPlan`, skuggning, `Rewriter`, dry-run, git-kontroll, städning | Starter kittet migrerat till Lucide renderar utan Heroicons kvar, utom inline-SVG:erna |
| **5. Bredd + release** | Mappningskolumner för de fem andra seten, `icons:status`, README, Boost-skill (`package-generate-skill`), release (`package-release`) | v0.1.0 |

**Utanför v0.1:**

- Blade Icons-syntax (`<x-heroicon-o-*>`, `@svg(...)`).
- React-, Vue- och Svelte-projekt (`lucide-react` …).
- Full Heroicons → Lucide-mappning för alla 316.
- Att Shape börjar bero på `onelegdev/icons` i stället för sin egen kopia av motorn.

---

## 9. Beslut som behöver tas (med min rekommendation)

1. **Porta Shapes motor hit, och låt Shape bero på det här paketet senare?** Ja. Annars finns två kopior av samma källkod, cache och lockfil som glider isär.
2. **Skriva om anrop, eller bara skugga?** Båda: skriv om appens egna anrop och skugga Flux interna. `--shadow-only` finns för den som inte vill röra mallarna.
3. **Bara Flux som target i v0.1?** Ja. Med `Target`-interfacet kan `blade` (`<x-icon.bell>`) och `shape` läggas till utan att motorn behöver ändras.
4. **Mappningens kolumner i v0.1:** hero och lucide. Övriga set i fas 5.
5. **Plats för den här planen:** `docs/` exporteras i dag med paketet. Lägg till `/docs export-ignore` eller flytta filen när planen är genomförd.
