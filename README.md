# eBiblioteka — moderni školsko-bibliotečki sistem

> Novi projekat eBiblioteka — rewrite zastarele Symfony 2 aplikacije u modernu,
> odvojenu arhitekturu **Laravel API + React web**, uz zadržavanje postojeće
> poslovne logike i uvođenje novih funkcionalnosti (Razred / Class / Učenik,
> analitika za direktore, skeniranje ISBN/bar-koda, PWA i Capacitor mobilno izdanje).

Detaljna specifikacija projekta (domeni, modeli, relacije, API, migracija podataka,
prihvatni kriterijumi, faze) nalazi se u [PRD_laravel_react_migracija.md](./PRD_laravel_react_migracija.md).
Ovaj README daje sažet pregled projekta i trenutno stanje implementacije.

## Pozadina

- **Legacy projekat**: Symfony 2 + Twig + FOSUserBundle + Doctrine, na putanji
  `/var/www/ebiblioteka`. Koristi se isključivo kao referenca za poslovna pravila,
  audit, migraciju podataka i funkcionalnu verifikaciju — ne kopira se u novi kod.
- **Novi projekat**: `/var/www/ebiblioteka-new` (ovaj repozitorijum).
- Legacy termin `BookCopy`/kopija knjige u novoj aplikaciji i dokumentaciji zamenjen
  je terminom **Fizičke jedinice**.

## Ciljna arhitektura

```text
 React (dashboard + javni katalog)          Laravel API
 +----------------------------------+        +------------------------------------+
 | shadcn/ui + Tailwind CSS         |  JSON  | Controllers (tanki)                |
 | React Hook Form + Zod            | <----> | Services (domenska logika)         |
 | TanStack Query                   |  REST  | Policies/Gate (autorizacija)       |
 | Lucide React + i18n (sr/en)      |        | Form Requests + API Resources      |
 +----------------------------------+        | Eloquent + Query objekti          |
                                             +------------------------------------+
                                                      |
                                              PostgreSQL 16 (greenfield)
```

- Backend: **Laravel** (PHP 8.3) — verzionisani JSON REST API (`/api/v1`).
- Baza: **PostgreSQL 16**, greenfield sema. Legacy baza služi samo za ETL migraciju.
- Autentikacija: **Laravel Sanctum, session-based (cookie)**, HTTP-only kolačići;
  bez JWT. Detalji u §3.6 PRD-a.
- Frontend: **React + Vite + TypeScript** — potpuno odvojen SPA koji komunicira sa
  API-jem isključivo preko JSON REST-a.

## Tehnologije

### Backend
- Laravel + Sanctum, PHP 8.3
- PostgreSQL 16
- Policy autorizacija + Form Request validacija + API Resources
- Service sloj za domensku logiku, Query objekti za kompleksne upite
- Pest (feature/unit testovi)

### Frontend
- React + Vite + TypeScript
- React Router, TanStack Query, React Hook Form, Zod
- shadcn/ui (Radix UI + Tailwind CSS 4) kao jedini UI standard
- Lucide React ikonice, next-themes (light/dark), sonner (toast)
- i18n: sr-Cyrl (podrazumevano), sr-Latn, en

### Infrastruktura
- Docker Compose stack: PHP-FPM, Nginx, PostgreSQL, Vite dev server
- PWA izdanje + Capacitor wrapper (Android/iOS) iz istog React koda
- Cloudflare Tunnel za deljenje javnih adresa (vidi `TUNNEL.md`)

## Role model (bez Spatie)

Jedan korisnik ima tačno jednu rolu (Postgres `user_role` enum):

| Role | Nivo |
|---|---|
| `superadmin` | Globalni admin sistema |
| `library_admin` | Admin biblioteke |
| `librarian` | Bibliotekar |
| `user` | Član (učenik) |

Autorizacija u kodu ide kroz **Policy** klase + `AuthorizationService`, a frontend
dobija globalne/per-resource dozvole kroz `/api/v1/auth/me` (sidebar se gradi po
dozvolama, ne po hardkodovanoj ulozi).

## Domeni i moduli

- Auth & Users (role, članstva u bibliotekama, tagovi)
- Libraries & Settings (region → mesto → biblioteka)
- Catalog (knjige, autori, kategorije, tagovi) — u izradi
- Fizičke jedinice & Inventar — u izradi
- Pozajmice / rezervacije / članarine — u izradi
- Statistika, izveštaji i analitika za direktore — u izradi
- Razred / Class / Učenik + školske godine — u izradi
- CMS (vesti, stranice, baneri) — u izradi
- Import / Export (Excel, PDF 1:1 sa legacy-jem) — u izradi

## Autentikacija (session/cookie)

React i Laravel API su na različitim domenima (npr. `dashboard.ebiblioteka.rs` →
`demo.ebiblioteka.rs`). Session/XSRF kolačići dele se preko zajedničkog
`.ebiblioteka.rs` domena (middleware `SetSessionCookieDomain`, `SESSION_COOKIE_DOMAIN_PUBLIC`).
Na localhost-u ostaju host-only kolačići.

Auth endpointi:

- `GET  /api/v1/auth/me` — trenutni korisnik + dozvole + biblioteke + aktivna biblioteka
- `POST /api/v1/auth/login`, `POST /api/v1/auth/logout`
- `POST /api/v1/auth/password/...` — zaboravljena lozinka / reset
- `PUT  /api/v1/auth/active-library` — kontekst aktivne biblioteke

## Cloudflare Turnstile (javne forme i prijava)

Javna kontakt forma (`POST /kontakt`), registracija škole (`POST /registracija`) i
prijava (`POST /api/v1/auth/login`) zaštićene su **Cloudflare Turnstile** (Managed mode)
pored standardne Laravel validacije i rate limiting-a.

- `TURNSTILE_SITE_KEY` — koristi frontend (Blade forme i React prijava); javna vrednost.
- `TURNSTILE_SECRET` — koristi **isključivo** Laravel backend (`TurnstileService`); nikada se ne izlaže frontend-u niti commit-uje.
- `TURNSTILE_HOSTNAMES` — allowlist frontend hostname-a koji siteverify prihvata. Root domen pokriva i sve svoje poddomene: `ebiblioteka.rs` dozvoljava i `demo.ebiblioteka.rs` i `dashboard.ebiblioteka.rs`. U produkciji nikada ne navoditi `localhost`/`127.0.0.1`.

Vrednosti se podešavaju u Cloudflare dashboardu (Turnstile → Add widget), a zatim u `.env`:
`TURNSTILE_SITE_KEY` i `TURNSTILE_SECRET`. Cloudflare hostname management ne prihvata
`*`, ali dodavanje root domena automatski dozvoljava sve poddomene. Backend uvek
verifikuje token server-side (fail-closed): bez uspešne verifikacije zahtev se ne
prihvata. Siteverify dodatno proverava `action` (`contact`, `library_request`, `login`)
i `hostname` prema `TURNSTILE_HOSTNAMES`.

## Referencijalni integritet (brisanje naloga)

Hard brisanje naloga (`users`) na nivou baze štite FK `ON DELETE RESTRICT` na
svim budućim poslovnim/istorijskim relacijama koje referenciraju nalog
(pozajmice, rezervacije, članarine, istorija izdavanja i sl.): nalog sa
zabeleženim zapisima ne može se obrisati — API vraća 422 `cannot_force_delete`.
Pivot tabele trenutnog stanja (`library_user`, `tag_user`) ostaju `ON DELETE
CASCADE`. Soft brisanje naloga (deaktivacija) relacijama nije blokirano.

Pravilo pri kreiranju migracija budućih modula:

```php
$table->foreignId('user_id')->constrained()->restrictOnDelete();
```

## Status implementacije

> Bez naznake "u izradi" stavke su implementirane i pokrivene testovima.

- [x] Auth: login, logout, /me, forgot/reset lozinke, verifikacija email-a
- [x] Javni portal (ćirilica): početna, o projektu, kontakt, pregled/katalog biblioteka
- [x] Dashboard shell: role i permisije, sidebar po dozvolama, izbor jezika, light/dark tema
- [x] Users: CRUD, soft delete / force delete, promena lozinke, kolonski filteri, kolonska pretraga
- [x] Biblioteke: CRUD, deaktivacija/restore, aktivna biblioteka i preklopnik
- [x] Članstva korisnik ↔ biblioteka (deaktivacija / aktivacija / uklanjanje, soft-delete pivot)
- [x] Regioni / Mesta: CRUD sa zaštitom brisanja
- [x] Tagovi: CRUD + dodela tagova korisnicima (po korisniku i bulk)
- [x] Profil: prikaz/izmena, promena lozinke; podešavanja naloga
- [x] Catalog (knjige, autori, kategorije) — naslovi sa ISBN unosom
- [x] Fizičke jedinice i inventar — inv. brojevi, barkodovi, otpis i arhiva
- [ ] Pozajmice / rezervacije / članarine
- [ ] Razred / Class / Učenik + školske godine
- [ ] Statistika, izveštaji, analitika za direktore
- [ ] Import / Export (Excel, PDF 1:1 sa legacy-jem) — u izradi
- [ ] Revizija inventara i skeniranje ISBN/bar-koda u PWA
- [ ] PWA + Capacitor mobilno izdanje
- [ ] Migracija podataka (ETL iz legacy baze)

## Pokretanje (Docker)

```bash
cp .env.example .env      # podesi DB_* i domene
docker compose up -d --build
```

| Servis | Adresa |
|---|---|
| Laravel sajt / API | http://localhost:81 |
| React (Vite) | http://localhost:3001 |
| Javne adrese | https://demo.ebiblioteka.rs / https://dashboard.ebiblioteka.rs (tunel) |

Rad sa artisanom/composerom/npm unutar kontejnera — vidi `docker-compose.yml`
(kontejneri `ebiblioteka-php`, `ebiblioteka-frontend`, `ebiblioteka-postgres`).

## Testovi i kod

```bash
composer test            # Pest feature/unit testovi (PostgreSQL baza: ebiblioteka_testing)
vendor/bin/pint          # PHP kodni stil (config: pint.json)
cd frontend && npm run build   # TypeScript check + Vite build
```

Testovi koriste PostgreSQL bazu `ebiblioteka_testing` (podešeno u `phpunit.xml`).
Host, korisnik i lozinka se preuzimaju iz `.env`; baza se kreira jednom
(`CREATE DATABASE ebiblioteka_testing OWNER <db_user>`).

## Excel uvoz — faze 1–3

Implementirana je infrastruktura prema [specifikaciji uvoza](./docs/uvoz-knjiga-iz-excela.md):
modeli, migracije, statusi, policy/permisije, OpenSpout i poseban `imports` worker,
upload i asinhrona priprema preview redova, kao i stvarna `isbn_check` obrada
izabranih redova kroz `ProcessBookImportJob`. HTTP pokretanje/ispravke/retry i
`excel_direct` ostaju za fazu 4, a korisnički ekran za fazu 5.

- `POST /api/v1/book-imports` — multipart polje `file`; sinhrona validacija
  zaglavlja i odgovor `201` sa statusom `pending`. Priprema ide kroz
  `PrepareBookImportJob` na `imports` queue-u, do statusa `ready`.
- `GET /api/v1/book-imports` — istorija aktivne biblioteke, paginacija
  `per_page=1..200` (podrazumevano 25), sortiranje preko `sort`/`direction`.
- `GET /api/v1/book-imports/{id}` — metapodaci, napredak i eventualna greška.
  Lista pojedinačnih preview redova i endpointi za pokretanje/ispravke dolaze kasnije.
- Potrebna je aktivna biblioteka i odgovarajuća staff dozvola. Drugi aktivan
  import iste biblioteke vraća `409`; neispravan fajl/zaglavlje vraća `422`.

```bash
docker compose exec php composer install
docker compose exec php php artisan migrate
docker compose up -d --build queue-imports
```

- Privatni fajlovi: disk `imports`, `storage/app/private/book-imports`, bez javne storage rute.
- Log: kanal `imports`, `storage/logs/imports-YYYY-MM-DD.log`.
- `config/book_imports.php`: limiti 20 MB / 20.000 redova, priprema po 500 redova,
  standardni batch 20, Excel-only batch 100, timeout 300s i lease 360s.
- U `.env` postaviti `DB_QUEUE_RETRY_AFTER=900` (podrazumevana vrednost), duže od
  timeout-a svih database workera, uključujući PDF workere sa timeout-om 600s.
  Posle promene konfiguracije ponovo pokrenuti postojeće queue workere.
- DB parcijalni unique indeks dozvoljava samo jedan `pending`/`ready`/`processing`
  import po biblioteci; završeni importi ostaju u istoriji.
- Preview redovi ne rezervišu inventarne brojeve/barkodove i ne pomeraju sekvencu.
- XLSX čita zajednički `ExcelImportReader` preko ugovora `ExcelImportMapper`.
  Knjiška pravila ostaju u `BookImportMapper` i njegovim helperima, dok
  `ExcelCellNormalizer` i `ExcelImportHeaderMapDTO` ne zavise od tipa importa.
  Budući uvoz učenika dodaje svoj mapper i pipeline, bez kopiranja reader-a;
  studentski import nije implementiran.
- Čita se samo prvi list; zaglavlje je u prvih 20 fizičkih redova. Uputstvo,
  prazni redovi i pomoćni listovi se ne uvoze. Excel formule se ne izvršavaju;
  formula u podržanoj koloni označava red kao neispravan.
- DB lease štiti svaki upis chunk-a i završetak pripreme. Istekla priprema može
  bezbedno ponovo da krene od početka, a dupli job ne prepisuje aktivnog vlasnika.
- Provera formata i duplikata čuva vodeće nule u originalnom ulazu, ali brojeve
  poredi normalizovano, uključujući arhivirane kopije. To nije rezervacija broja.
- `BookImportStartService::start($import, $rowIds)` je interni ulaz faze 3 za
  eksplicitan izbor `pending` redova `ready` importa; autorizacija budućeg HTTP
  ulaza ostaje odgovornost kontrolera/policy-ja. Ne čita ponovo XLSX.
- Lokalni aktivni ISBN u istoj biblioteci ponovo koristi postojeći naslov.
  Inače se poziva isključivo COBISS, uz `found` / `not_found` / `failed` ishode,
  keš izolovan po importu i kontrolisane ponovne zahteve za timeout/connection/5xx.
  Prazna ili nevalidna COBISS polja dopunjava Excel; nema automatskog
  Excel-only fallback-a ako lookup nema rezultat ili ne uspe.
- Upis knjige/kopije, broj/barkod, datum dodavanja i uspeh reda su jedna
  transakcija. Sekvenca uzima u obzir arhivu i nikada se ne smanjuje; validni
  ručni brojevi smeju imati praznine i proizvoljan redosled.
- Brojači se ažuriraju po batch-u. Nepočeti redovi ne uvećavaju broj pokušaja;
  ponovljeni prekinuti pokušaji ostaju u `attempts`, a završeni u
  `completed_attempts`. Neizabrani redovi ostaju `pending`, uz povratak na `ready`.
- `book-imports:recover` se izvršava svake minute kroz scheduler i vraća samo
  zaglavljene `pending`/`processing` importe, nikada `ready`. Potreban je aktivan
  Laravel scheduler. Preuzimanje ima novi DB token; stari worker ne može da upiše rezultat.
- `ISBN_HTTP_RETRIES=2` i `ISBN_HTTP_RETRY_DELAY_MS=250` važe za import; ručni
  ISBN lookup ostaje nepromenjen. Batch se završava ranije ako nema vremena
  za još jedan konzervativno procenjen COBISS lookup unutar job timeout-a.

Fokusirani testovi:

```bash
docker compose exec php php artisan test tests/Feature/BookImportPreparationTest.php tests/Feature/BookImportInfrastructureTest.php tests/Feature/BookImportLookupTest.php tests/Feature/BookImportProcessingTest.php
```

## Demo podaci za prebacivanje učenika

Za lokalno testiranje transfera u biblioteci Akademija Filipovic:

```bash
php artisan db:seed --class=ClassTransferDemoSeeder
```

Seeder idempotentno kreira prethodnu školsku godinu, 16 odeljenja i 240
učenika. Učenici koriste email obrazac
`ucenik.<godina>.<razred>-<odeljenje>.<broj>@akademija-filipovic.test` i
lozinku `password`.

## Struktura repozitorijuma

```text
app/                  Laravel backend (Controllers, Services, Policies, Resources, Queries)
database/             migracije i factory
frontend/src/         React aplikacija (pages, components/ui, hooks, i18n, lib)
lang/                 server-side prevodi (sr-Cyrl, sr-Latn, en)
resources/views/      javni portal (Blade) — target: React javni katalog
tests/                Pest testovi
routes/               api.php, auth.php, web.php
PRD_laravel_react_migracija.md   kompletna specifikacija projekta
TUNNEL.md             Cloudflare Tunnel podešavanje
CHANGELOG.md          dnevnik promena
```

## Srodna dokumentacija

- `PRD_laravel_react_migracija.md` — detaljna specifikacija (domeni, baza, API, role, faze, kriterijumi)
- `TUNNEL.md` — Cloudflare Tunnel (javne adrese za kolege)
- `CHANGELOG.md` — istorija promena po danima
