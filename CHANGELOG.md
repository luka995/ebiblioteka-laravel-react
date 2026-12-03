# Changelog

## [03.12.2026] Kopije: potvrda ispravnosti i istorija

### Added

- Stranica detalja fizičke jedinice dobija dugme „Potvrdi ispravnost“ sa izborom datuma potvrde; akcija koristi postojeći endpoint za potvrde i osvežava istoriju kopije.
- Modal za potvrdu prikazuje listu prethodnih potvrda sa datumom i osobom koja ih je unela.
- Administrator biblioteke i superadmin mogu da uklone prethodnu potvrdu iz modala, uz potvrdu akcije; brisanje se beleži u istoriji kopije.
- Kartica stanja prikazuje poslednju potvrdu ispravnosti i osobu koja ju je unela.

### Fixed

- Istorija aktivnosti više ne prikazuje sirove ključeve akcija (`copy_confirmed`, `write_off_created` i sl.), već prevedene nazive.

### Tests

- `BookCopyConfirmationApiTest` proverava da detalj kopije vraća poslednju potvrdu i dozvolu za potvrđivanje, da istorija potvrda vraća samo aktivne potvrde, najnovije prve, kao i da potvrdu mogu da uklone samo administrator biblioteke i superadmin.
- Frontend build prolazi.

## [03.12.2026] Pozajmice: pretraga po odeljenjima i tagovima

### Added

- `GET /api/v1/borrows/filter-options` vraća aktivna odeljenja aktivne školske godine i tagove aktivne biblioteke za filtere na stranici pozajmica.
- Lista pozajmica prima `class_id` i `tag_ids[]`; pozajmice se filtriraju po trenutnom odeljenju korisnika i njegovim tagovima unutar aktivne biblioteke.
- Stranica pozajmica dobija izbor odeljenja i više tagova u istoj traci sa pretragom, datumima i statusom; filteri se primenjuju odmah, a tagovi imaju brojač i opciju čišćenja.
- Namenski `IndexBorrowRequest` sa validacijom statusa, datuma, odeljenja i tagova; `BorrowListQueryDTO` proširen tipiziranim filterima.

### Fixed

- Pretraga pozajmica po korisniku, knjizi i bar-kodu više ne pada sa `Undefined variable $barcode`; bar-kod se sada pravilno prosleđuje u pretragu korisnika.
- Ispravljeno je OR grupisanje unutar `whereHas` uslova: pretraga za „Marko“ više ne vraća pozajmice Luke i drugih korisnika jer se uslov korisnika/knjige sada vezuje za konkretnu pozajmicu umesto da propusti sve zapise ako bilo koji korisnik ili knjiga odgovara pojmu.

### Tests

- `BorrowApiTest` pokriva filter po odeljenju, filter po jednom i više tagova, izolaciju tagova druge biblioteke, nevalidne filtere, opseg opcija filtera po aktivnoj biblioteci, školskoj godini i osoblju, kao i pretragu po korisniku i knjizi u latinici i ćirilici sa proverom da se ne vraćaju nepovezani zapisi.
- Puna PHP suite: 768 testova / 3298 assertiona; frontend build prolazi.

## [03.12.2026] Odeljenja: ikona kartice u dark temi

### Fixed

- `GraduationCap` ikona na karticama odeljenja više nije na plavoj podlozi u dark temi; podloga je neutralna (`brand/10`), a ikona svetla. Light tema zadržava plavu podlogu.

## [02.12.2026] Turnstile: root domen pokriva poddomene

### Changed

- `TurnstileService` hostname provera prihvata tačan domen i sve njegove poddomene, usklađeno sa Cloudflare hostname management-om; `ebiblioteka.rs` pokriva `demo.ebiblioteka.rs` i `dashboard.ebiblioteka.rs`.
- `.env` i dokumentacija: `TURNSTILE_HOSTNAMES=ebiblioteka.rs,localhost`; Cloudflare widget ne prihvata `*`, već root domen automatski dozvoljava poddomene.
- Neuspešna hostname provera se loguje sa stvarnim i dozvoljenim hostname-ovima.

### Tests

- `TurnstileServiceTest` pokriva root domen, poddomen, lookalike domen i domen koji sadrži root.

## [02.12.2026] Revizija i pozajmice: skeniranje barkoda kamerom

### Added

- Reusable `BarcodeScannerDialog` baziran na `@zxing/browser` za EAN-13 i UPC-A barkodove, sa zadnjom kamerom, vibracijom pri prepoznavanju i lokalizovanim greškama; koristi se u reviziji i u izdavanju pozajmice.
- Kamera se prikazuje samo na mobilnim uređajima (`max-width: 767px`); desktop zadržava hardverski čitač i ručni unos.
- Revizija: dugme „Skeniraj kamerom“ popunjava barkod i pokreće postojeći lookup kopije, bez automatske potvrde.
- Izdavanje pozajmice: kamera postoji uz polje korisnika i uz polje kopije; skeniranje popunjava polje i pokreće postojeći lookup, bez automatskog izdavanja.
- ZXing se učitava dinamički tek pri otvaranju skenera, a kamera se gasi na prepoznati barkod, zatvaranje dijaloga ili grešku.
- Skeniranje se zaustavlja na prvi prepoznati barkod i prikazuje poruke za odbijenu dozvolu, nedostupnu ili zauzetu kameru, nebezbedan HTTP kontekst i isteklo pokretanje.

### Fixed

- Skener sada čeka da `<video>` element bude montiran pre pokretanja; ranije je `videoRef` bio `null`, pa se `getUserMedia` nije ni pozivao i prikazivala se generička greška.
- Sopstveni `getUserMedia` + `canplay` + `play()` sa timeoutom zamenjuje ZXing `decodeFromConstraints`, koji je u Chrome-u mogao zauvek da visi na `play()`.
- Uklonjen privremeni dev debug panel; greške se i dalje loguju kroz `console.warn('[barcode-scanner] camera start failed', cause)`.

## [02.12.2026] Revizija: revizijski izveštaj u PDF-u

### Added

- `RevisionReportQueryService` i `RevisionReportDTO` sa portom legacy `BookCopyRepository` pravila za sve agregate i liste.
- „Nije nađena“ jedinica se izvodi iz odsustva potvrde u periodu, uz isključivanje pozajmljenih, otpisanih i `rec_error` jedinica.
- `RevisionReportPdfService` generiše „Zapisnik o reviziji bibliotečke građe“ direktno u PDF, sa istim sekcijama i kolonama kao legacy izveštaj; nema HTML izveštaja.
- `revision_reports` tabela, `RevisionReport` model i `RevisionReportStatus` za čuvanje zahteva i statusa generisanja.
- `GenerateRevisionReportPdf` queue posao generiše PDF na privatni `inventory` disk, po uzoru na inventarnu knjigu.
- API `GET/POST /api/v1/revision-reports`, `GET /api/v1/revision-reports/{id}/download`, `DELETE /api/v1/revision-reports/{id}`, policy i `revision_reports` permisije. PDF se uvek generiše kroz queue i čuva; nema sinhronog HTTP PDF endpointa niti endpointa za pojedinačni zahtev.
- Frontend dijalog na `/revision` pokreće generisanje u pozadini, a kartica „Prethodni revizijski izveštaji“ prikazuje status, period i preuzimanje PDF-a.
- Superadmin i bibliotečki admin mogu da obrišu prethodni izveštaj; brisanje uklanja i zapis i PDF fajl sa privatnog diska.
- PDF ima link `ebiblioteka.rs` u headeru i footeru svake strane.
- PDF tabele se sada crtaju direktno red-po-red; zaglavlje tabele se ponavlja samo kada stvarno pređe na novu stranu, ne na svakih 100 redova.
- Svaka kategorija ima naslov iznad svoje tabele; veliki fond ostaje u granicama memorije, a `queue-inventory` worker ima `memory_limit=512M`.
- Prva strana izveštaja je redizajnirana: naslov, biblioteka, period, datum generisanja i pregled osnovnih brojeva u karticama.
- Opisi tipova tabela na prvoj strani su krupniji (10.5pt) i klikabilni; vode direktno na odgovarajuću tabelu u PDF-u.
- Tabele su krupnije (10pt), sa fiksnim širinama kolona, svetloplavim zaglavljem i naizmeničnim redovima.
- `GenerateRevisionReportPdf::failed()` označava zahtev kao failed i kada worker bude prekinut pre završetka.
- Prevodi izveštaja na engleski, srpski latinični i srpski ćirilični jezik.

### Tests

- `RevisionReportApiTest` pokriva potvrde, „nije nađeno“, pozajmljene, otpisane sa oba razloga, `rec_error`, otpise pre perioda i potvrde van perioda.
- `RevisionReportManagementApiTest` pokriva čuvanje zahteva, queue generisanje, status, privatni fajl, listu po biblioteci, download, brisanje zapisa i fajla i greške.
- Puna PHP suite: 758 testa / 3242 assertion; frontend build prolazi.

## [02.12.2026] Revizija: frontend workspace i klasičan otpis

### Added

- Stranica `/revision` i stavka „Revizija“ u navigaciji za osoblje; unos barkoda/inventarnog broja radi sa hardverskim čitačem i ručnim unosom.
- Revizijska kartica kopije sa statusom, poslednjom potvrdom i aktivnim otpisom; potvrda ispravnosti sa datumom, otpis kroz modal i rešavanje `rec_error` greške.
- Lista poslednjih skeniranja sa undo akcijom za potvrde i novokreirane otpise.
- `BookCopyWriteOffDialog` sada radi u dva režima: kreiranje otpisa i izmena postojećeg otpisa preko `PATCH` endpointa; poništaj otpisa je u istom modalu uz potvrdu.
- Akcija otpisa je dostupna i u globalnoj listi kopija, detalju knjige i detalju kopije.
- `occurred_at_iso` u `BookCopyWriteOffResource` za ispravan prikaz datuma u `DateInput` kontroli.
- `BookHistoryActionEnum` sa `EnumToArray` i prevodima za sve audit akcije; `BookHistoryResource` vraća i `action_label`, dok nepoznate legacy akcije ostaju čitljive kao sirovi string.

### Changed

- Za otpisanu kopiju dugme „Poništi otpis“ zamenjeno je akcijom „Promeni otpis“ koja otvara isti modal; nema više direktnog poništaja sa prikaza kopije.
- Otpis je onemogućen za pozajmljene i rezervisane kopije; dugme ostaje vidljivo ali disabled, sa objašnjenjem na hover.
- Kartica „Revizija“ na `/books` pozicionirana je odmah nakon kartice „PDF knjiga inventara“.
- Srpski (latinični i ćirilični) i engleski prevodi prošireni su za revizijski ekran, izmenu otpisa i potvrdu poništaja.

### Notes

- Kamera nije deo F3. U F6 je predviđena samo za telefone i tablete, sa lazy učitavanjem i fallback-om na polje za barkod; na desktop/laptopu se ne prikazuje.

### Tests

- `npm run build` (tsc + vite) prolazi.
- PHP suite: 744 testa / 3175 assertion; dodata je provera `occurred_at_iso`, enum labela i blokade otpisa pozajmljene kopije.

## [02.12.2026] Revizija: API potvrda, lookup i izmena otpisa

### Added

- `BookCopyConfirmationService` za potvrdu ispravnosti, soft brisanje potvrde i listu potvrda po kopiji, uz zabranu potvrde otpisane i `rec_error` kopije.
- `BookCopyLookupService` i `GET /api/v1/book-copies/lookup?barcode=...` za pronalaženje kopije u aktivnoj biblioteci, sa normalizacijom EAN-13 i fallback-om na inventarni broj.
- API rute `POST/GET/DELETE /api/v1/book-copies/{id}/confirmations`, `BookCopyConfirmationResource` i `BookCopyPolicy::confirm`.
- `PATCH /api/v1/book-copies/{id}/write-off` za izmenu `out_of_date` i `unusable` flagova na aktivnom otpisu.
- History akcije `write_off_created`, `write_off_cancelled`, `copy_confirmed` i `copy_confirmation_deleted`; svaka revizijska akcija beleži aktora i meta podatke.

### Changed

- `BookCopyResource` vraća `last_confirmation` kada je relacija učitana i `can.confirm` u mapi dozvola.
- Lookup odgovor vraća `confirmed_today`, `can_confirm`, `can_write_off` i `can_update_write_off` za potrebe revizijskog ekrana.
- Klasičan otpis na detalju kopije i detalju knjige ostaje dostupan i koristi isti modal sa dva razloga, datumom i napomenom.

### Tests

- `BookCopyConfirmationApiTest` pokriva potvrde, soft delete, lookup, normalizaciju barkoda, scope biblioteke, permisije i `PATCH` otpisa.
- Puna PHP suite: 742 testa / 3173 assertion; frontend build prolazi.

## [02.12.2026] Revizija: potvrde ispravnosti i otpis sa dva razloga

### Added

- Tabela `book_copy_confirmations` (`library_id`, `book_copy_id`, `confirmed_on`, `created_by_id`, soft delete i `deleted_by_id`) za više potvrda ispravnosti po fizičkoj jedinici, po uzoru na legacy `book_copies_confirmed`.
- Model `BookCopyConfirmation` sa relacijama na biblioteku, kopiju i korisnike, uz `BookCopyConfirmationFactory`.
- Relacije `BookCopy::confirmations()` i `BookCopy::lastConfirmation()`; poslednja potvrda se računa po datumu i isključuje soft-obrisane zapise.
- Legacy flagovi `out_of_date` i `unusable` na `book_copy_write_offs`, sa backfill-om iz `reason` i mogućnošću da oba budu aktivna istovremeno.
- History akcije `copy_confirmed`, `copy_confirmation_deleted` i `write_off_reasons_changed`.
- Migracije `2026_12_02_000001_create_book_copy_confirmations_table`, `2026_12_02_000002_add_reason_flags_to_book_copy_write_offs_table` i `2026_12_02_000003_drop_reason_from_book_copy_write_offs_table`.

### Changed

- `BookCopyWriteOffService::writeOff()` prima `out_of_date` i `unusable` boolean-e i odbija otpis kada nijedan razlog nije izabran.
- `WriteOffBookCopyRequest` validira dva flag-a; `BookCopyWriteOffResource` vraća `out_of_date` i `unusable` umesto `reason`/`reason_label`.
- Frontend modal za otpis koristi dva čekboka („Neaktuelna“ i „Dotrajala/neupotrebljiva“) uz datum i napomenu; potvrda je onemogućena bez izabranog razloga.
- Detalj fizičke jedinice prikazuje oba aktivna razloga bez inline polja za izmenu; sve buduće izmene otpisa idu kroz isti modal.
- `InventoryBookPdfService` isključuje kopije arhiviranih naslova, kao legacy inventarna knjiga.

### Removed

- `BookCopyWriteOffReason` enum, `book_copy_write_offs.reason` kolona i `reason`/`reasons` accessori; dva boolean flag-a su jedini izvor istine.

### Tests

- `BookCopyConfirmationTest` pokriva više potvrda, soft delete, poslednju aktivnu potvrdu, oba razloga otpisa i history akcije.
- `BookCopyApiTest` pokriva otpis sa flagovima i validaciju „bar jedan razlog“.
- `InventoryBookApiTest` pokriva izuzimanje arhiviranih naslova iz inventarne knjige.
- Puna PHP suite: 731 test / 3137 assertiona; `npm run build` prolazi.

## [01.12.2026] Tema: validacija import lista i refaktorisanje API-ja i obrade

### Changed

- Dodat je zajednički `IndexRequest` za validaciju sortiranja i paginacije (`sort`, `direction`, `per_page`, `page`), uz specifične index request-e za uvoz knjiga i korisnika.
- Dodati su request-i za redove oba importa; filteri se validiraju pre formiranja query DTO-a, a enum konverzije su izmeštene iz kontrolera. Arhitektura je dokumentovana u `AGENTS.md`.
- `routes/api.php` je organizovan po controller/prefix grupama; standardne CRUD rute koriste eksplicitne `apiResource()->only()` akcije, dok su posebne rute definisane zasebno. Srpski komentari su prevedeni na engleski.
- Refaktorisanje ruta je provereno poređenjem pre i posle: svih 161 API ruta zadržalo je iste metode, URI-jeve, imena, akcije i middleware.
- `InteractsWithImportPreparation` sada koristi `HasImportPreparationFields` ugovor; metoda prima `ImportRecord` i korisnika umesto `Request`-a i ne pristupa `$this->resource`.
- Dodat je `ProcessImportJob` za zajedničke `failed()` i `markFailed()` postupke; specifična obrada knjiga i korisnika ostala je u konkretnim job klasama. Dodat je test failure callback-a za uvoz korisnika.
- Uklonjen je nekorišćeni `UserImport` parametar iz `UserImportUserResolver::resolve()` i eager-load upit koji je služio samo da prosledi taj parametar.
- Dodata je ruta `POST /api/v1/book-imports/{id}/retry-preparation` i `BookImportPolicy::retryPreparation` za ponovno pokretanje pripreme uvoza knjiga.
- `ImportLeaseService` koristi bezbedan default za `imports.lease_seconds` (minimum 1s), pa dugotrajni queue worker-i sa zastarelom konfiguracijom ne gube lease odmah.

### Tests

- PHP lint, Pint i `git diff --check` prolaze za refaktorisane fajlove; provera ruta potvrđuje očuvano ponašanje.
- Feature testovi nisu stigli do asercija jer test okruženje ne može da razreši PostgreSQL host `ebiblioteka-postgres`.

## [01.12.2026] Tema: ikonice i brand tekst u dark režimu

### Changed

- `frontend/src/index.css` — razdvojeni `--brand` (ink: ikonice i tekst) i `--brand-solid` (pune brand površine). U dark temi `--brand` prati `--foreground`, pa sve ikonice i `text-brand` tekstovi postaju beli umesto plavi; light tema ostaje vizuelno ista.
- Dodati tokeni `--brand-solid`, `--brand-solid-foreground` i `--brand-accent-foreground`.
- `button` brand varijanta, panel na login stranici i okvir ikonice u kartici odeljenja koriste `bg-brand-solid`; avatar na žutoj podlozi koristi tamni `text-brand-accent-foreground`.
- Okviri `bg-brand-accent/25` i `bg-brand-soft` ostaju tamno-braon/olive, a ikonice u njima su bele.
- `AppShell` dobija `ThemeToggle` u zaglavlju (sunce/mesec) koji menja `next-themes` temu; dodat je prevod `settings.theme.toggle` u sva tri jezika.

### Tests

- `npm run build` (tsc + vite) prolazi.

## [30.11.2026] Uvoz korisnika: obrada, API i frontend

### Added

- `UserImportUserResolver` za prepoznavanje postojećih naloga po username-u, email-u i JMBG-u, povezivanje sa aktivnom bibliotekom i kreiranje novih korisnika sa nasumičnom lozinkom.
- `UserImportClassResolver` i `UserImportTagResolver` za kreiranje/pronalaženje odeljenja i tagova, uz upis kroz enrollment/history logiku i obaveznog aktora importa.
- `UserImportRowProcessor` i `ProcessUserImportJob` za obradu redova u transakciji, batch obradu, lease, retry i recovery.
- `UserImportStartService`, `UserImportRetryService` i `UserImportRowEditService` sa selekcijom pojedinačnih ili svih odgovarajućih redova.
- HTTP API `/api/v1/user-imports` za upload, listu, detalj, redove, start, retry, retry-preparation, izmene, cancel i delete.
- `UserImportPolicy`, query servisi, resursi, request validacija i `user_imports` permisije.
- Frontend stranice `/users/imports` i `/users/imports/:id`, upload dijalog, pregled, selekcija, modal izmene reda i praćenje obrade.
- Kolone `Tagovi` i `Odeljenje` u listi korisnika, vezane za aktivnu biblioteku i aktivnu školsku godinu.
- Zajednički `ImportPreparationStateService`, `ImportPreparationRetryService` i frontend `ImportPreparationOverlay` za knjige i korisnike; `preparation_state` zaustavlja večni spinner i nudi retry/cancel.
- Migracije `2026_11_30_000001_add_field_sources_to_user_import_rows` i `2026_11_30_000002_require_user_import_actor`.
- `PrepareUserImportJob` prepoznaje duplikate username-a, email-a i JMBG-a unutar istog fajla i označava ih kao failed redove pre obrade.
- `UserImportRowPayloadMapper::map()` prima `requireIdentity` flag, a `field_sources` čuva poreklo svakog polja (Excel, izmena u pregledu ili postojeći korisnik).
- `SchoolClassService::assignStudents()` dobija opcioni `requireStudentRole` flag za upis korisnika koji još nisu dobili ulogu studenta.
- `UserImport::user()` uključuje soft-obrisane aktore (`withTrashed`), uz nove failure kodove `missing_school_year` i `missing_actor`.
- `config/imports.php` dodaje pragove `preparation.queued_stall_seconds` i `preparation.running_stall_seconds`; `docs/primer-uvoza-korisnika-50.xlsx` je primer fajla za ručno testiranje uvoza.

### Tests

- `UserImport` testovi: 55 prolazi / 297 assertiona.
- Dodati su `UserImportApiTest`, `UserImportProcessingTest`, `UserImportUserListTest` i `ImportPreparationStateTest` za API, obradu, listu korisnika i zajedničko stanje pripreme.
- Zajednički testovi pripreme za knjige i korisnike: 88 prolazi / 532 assertiona.
- Frontend build prolazi.

## [29.11.2026] Uvoz korisnika: školska godina i odeljenje u importu

### Added

- `user_imports.school_year_id` — snapshot aktivne školske godine u trenutku upload-a, da odeljenja ne završe u pogrešnoj godini ako se aktivna godina promeni tokom čekanja.
- `user_import_rows.class_id` — odeljenje u koje je korisnik upisan nakon uspešne obrade reda.
- `user_import_rows.bar_code` — barkod dodeljen novom korisniku ili preuzet od postojećeg naloga, za prikaz i audit.
- Relacije `UserImport::schoolYear()` i `UserImportRow::schoolClass()`, uz odgovarajuće `fillable` i cast vrednosti.

### Tests

- `UserImportModelTest` proverava snapshot školske godine, vezu reda sa odeljenjem i čuvanje barkoda: 1 test / 3 assertiona.
- Zajedno sa testovima pripreme i lifecycle-a: 9 testova / 42 assertiona.
- Migracija `2026_11_29_000004_add_school_year_and_class_to_user_imports` je primenjena.

## [29.11.2026] Uvoz korisnika: faza 2 — modeli, priprema i zajednički import servisi

### Added

- `user_imports` i `user_import_rows` tabele i modeli `UserImport` i `UserImportRow`, sa statusima, brojačima, lease tokenom i vezama na biblioteku, korisnika i redove.
- `PrepareUserImportJob` za streaming pripremu XLSX-a, čuvanje sirovih redova, validaciju i prelazak u status `ready`.
- `user-imports:recover` komanda i scheduler za nastavak prekinute pripreme.
- Zajednički `ImportRecord`, `ImportLifecycleConfigDTO`, `ImportLeaseService`, `ImportCounterService` i `ImportLifecycleService`.
- Uvoz knjiga prebačen na zajedničke lease, counter i lifecycle servise.
- `user-imports` disk i zajednički `imports` config za lease i recovery.

### Tests

- `UserImportPreparationTest` i `UserImportLifecycleTest` za pripremu, lease i lifecycle uvoza korisnika.
- Ažurirani testovi uvoza knjiga nakon izdvajanja zajedničkih servisa.
- Fokusirani import testovi: 67 prolazi / 474 assertiona.

## [29.11.2026] Uvoz korisnika: faza 1 — šablon i mapper

### Added

- Prazan šablon `docs/sablon-uvoza-korisnika.xlsx` sa zaglavljem u redu 14, 10 kolona, komentarima na naslovima kolona i pomoćnim listom „Primeri“.
- `Ime`, `Prezime` i `Korisničko ime` su obavezni; šablon objašnjava da se nalog iz druge biblioteke povezuje sa aktivnom bibliotekom preko membership-a, bez prepisivanja njegovih podataka, uz primenu odeljenja i tagova; deaktivirano članstvo se obnavlja.
- `UserImportHeaderMapper`, `UserImportRowPayloadMapper` i `UserImportMapper` za mapiranje imena, identiteta, odeljenja i tagova.
- `UserImportCredentialsService` generiše nasumičnu lozinku; email se ne generiše. Ako email nije unet, nalog se kreira bez njega, a administrator ga može dopuniti kasnije.
- `users.email` je nullable, a izmena korisnika dozvoljava da email ostane prazan dok ga administrator ne unese.
- Prijava je omogućena email-om ili korisničkim imenom, pa se korisnici bez email-a mogu prijaviti svojim username-om.
- `ImportStatusEnum`, `ImportRowStatusEnum`, `ImportFailureStageEnum`, `UserImportFailureEnum`, `UserImportRowDataDTO` i prateće exception klase.
- Prevodi `user_imports` na srpskom latinici, srpskoj ćirilici i engleskom.

### Tests

- Unit testovi za alias-e zaglavlja, normalizaciju podataka, validaciju identiteta, tagove, generisanje pristupnih podataka i čitanje šablona: 25 testova / 99 assertiona.
- Ukupan unit suite: 66 testova / 189 assertiona.

## [27.11.2026] Excel uvoz: praćenje pripreme, lifecycle i inline izmene

### Added

- Razdvojeni brojači uvoza: `pending_rows`, `processing_rows`, `preparation_failed_rows` i `import_failed_rows`; `processed_rows` sada predstavlja stvarno obrađene redove (`imported + import_failed`), dok `failed_rows` ostaje ukupan zbir grešaka pripreme i uvoza.
- `failure_stage` na `book_import_rows` (`preparation` / `processing`) sa backfill migracijom za postojeće redove i preračunatim brojačima postojećih importa.
- Live praćenje obrade: brojači se ažuriraju po započetom, uspešnom i neuspešnom redu, a detalj importa ih preračunava pri svakom poll-u.
- Otkazivanje i brisanje uvoza bez uvezenih redova (`POST /book-imports/{id}/cancel`, `DELETE /book-imports/{id}`), uz zaštitu uvezenih redova i čišćenje privatnog fajla.
- Inline izmene redova u tabeli umesto modala, sticky header tabele, uža prva kolona i help tekstovi kolona kroz tooltip.
- Test fajlovi u `docs/test-uvoz/`: po 5.000 redova sa ISBN-om, samo Excel podacima i inventarnim brojevima, uz izvorne COBISS podatke.

### Tests

- Fokusirani import testovi: 66 prolazi / 472 assertiona.
- Frontend build i Pint prolaze.
- Migracija `2026_11_27_000001_add_import_counter_breakdown` je primenjena.

## [26.11.2026] Excel uvoz: faza 5 — frontend

### Added

- React stranice `/books/imports` i `/books/imports/:id` sa upload dijalogom, listom importa, preview tabelom, selekcijom redova, ispravkama i retry akcijama.
- Polling statusa importa, navigacija, API klijent sa `uploadFile`, TypeScript tipovi, prevodi na tri jezika i kartica uvoza na books landing stranici.
- `BookImportPolicy` sveden na administratora biblioteke i superadmina; prateći policy testovi.

### Tests

- Fokusirani testovi: 59 prolazi / 348 assertiona; frontend build prolazi.

## [26.11.2026] Excel uvoz: faza 4 — HTTP start, retry i ispravke

### Added

- `GET /book-imports/{id}/rows` sa filterima, pretragom, sortiranjem i paginacijom, uz pun filtered count za selekciju kroz sve stranice.
- `POST /book-imports/{id}/start`, `POST /book-imports/{id}/retry` i `PATCH /book-imports/{id}/rows/{row}` sa verzionisanim ispravkama i zaštitom od stale izmena.
- `all_matching` selekcija, `excel_direct` režim pri prvom pokretanju i retry-ju, `BookImportRowQueryService`, `BookImportRowListQueryDTO` i `BookImportRowResource`.

### Tests

- Fokusirani testovi: 103 prolazi / 621 assertiona; Pint prolazi.

## [26.11.2026] Excel uvoz: refaktor resolvera za postojeće naslove

### Changed

- `BookImportBookResolver::persist()` razdvojen na pronalazak, dopunu postojećeg naslova i kreiranje novog naslova.
- Prazna bibliografska polja postojećeg naslova dopunjavaju se validnim COBISS/Excel vrednostima; `field_sources` beleži zadržane i dopunjene vrednosti.

### Tests

- Fokusirani testovi: 44 prolazi / 278 assertiona; Pint prolazi.

## [26.11.2026] Excel uvoz: faza 3 — ISBN obrada i recovery

### Added

- `ProcessBookImportJob` i interni `BookImportStartService`: trajan izbor preview redova, batch obrada, DB lease sa tokenom, self-dispatch i oporavak kroz zakazanu `book-imports:recover` komandu.
- COBISS-only import lookup sa odvojenim `found` / `not_found` / `failed` ishodima, bez Google Books/OpenLibrary ili njihovog keša; kontrolisan HTTP retry i bez menjanja ručnog ISBN lookup-a.
- Transakcioni upis knjige/kopije i konačnog snimka sa izvorima po poljima; lokalni ISBN ponovo koristi naslov bez prepisivanja, a validna COBISS polja imaju prednost nad Excel vrednostima.
- Monotona inventarna sekvenca uključuje arhivu, dopušta istorijske praznine i vraća se zajedno sa svim upisima neuspešnog reda. Barkod i datum nastaju tek pri uspešnom upisu.
- Odvojeni trenutni brojači ishoda i kumulativni završeni pokušaji; rollback-safe keš autora/kategorija, zaštita od duplog upisa i stale worker-a.

### Scope

- HTTP start/retry/ispravke/selekcija/filteri i `excel_direct` nisu deo ove faze; frontend takođe nije implementiran.

### Tests

- 186 fokusiranih i susednih regresionih testova / 900 assertiona prolazi; Pint prolazi za 31 PHP fajl.
- 10.000 redova sa potvrđenim COBISS `not_found` ishodom obrađuje se kroz tačno 500 batch-eva, uz jedan HTTP zahtev i rast vršne memorije ispod 64 MiB. Test koristi zasebne commit granice kao pravi queue worker.
- Pokriveni su inventarna arhiva i praznine, rollback broja/knjige/autora/kategorija, stvarni SQL unique konflikt, idempotentnost, stale worker, recovery, trajna selekcija i brojači pokušaja.

## [26.11.2026] Excel uvoz: generički reader i mapper ugovor

### Changed

- Zamenjen knjiški file reader generičkim `ExcelImportReader` i tipizovanim ugovorom `ExcelImportMapper<TRow>`, bez zavisnosti od knjiških modela, grešaka ili konfiguracije.
- Dodat `BookImportMapper` kao adapter postojećih knjiških header/payload mappera; upload i `PrepareBookImportJob` koriste zajednički reader.
- Zajednički header DTO je `ExcelImportHeaderMapDTO`, a normalizacija ćelija izdvojena je u `ExcelCellNormalizer`. API odgovori, kodovi grešaka, preview podaci, queue i DB lease ponašanje ostaju nepromenjeni.
- Faza 3 nastavlja na ovoj osnovi u narednom koraku. Budući uvoz učenika dodaje `StudentImportMapper` i svoj pipeline; studentski import nije implementiran.

### Tests

- 52 book import testa / 303 assertiona prolaze, uključujući 10.000 redova, originalni šablon, lease/retry i postojeće API greške.
- Dodat test nepovezanog mappera sa sopstvenim kolonama i tipom reda, kao i propagacije generičkih file/mapper grešaka; Pint prolazi.

## [26.11.2026] Excel uvoz: faza 2 — upload i priprema preview-a

### Added

- `POST /api/v1/book-imports`, istorija i detalj importa, sa aktivnom bibliotekom, policy autorizacijom i tipizovanim query DTO/servisom.
- OpenSpout streaming reader, alias mapiranje svih 23 kolone i čuvanje fizičkog broja Excel reda; podržani su originalni šablon i varijanta bez inventarne kolone.
- `PrepareBookImportJob`: upis po 500 redova, DB lease sa proverom tokena, bezbedno ponavljanje prekinute pripreme i završetak na `ready`.
- Ulazna validacija, normalizovano prepoznavanje duplih inventarnih brojeva u fajlu i aktivnom/arhiviranom fondu, lokalizovane greške i privatno čuvanje fajla.

### Behavior

- Upload sinhrono proverava samo zaglavlje; neispravni fajlovi vraćaju `422`, a DB konflikt aktivnog importa `409` uz uklanjanje odbačenog fajla.
- Priprema ne poziva COBISS, ne kreira knjige/kopije, ne generiše barkodove i ne pomera inventarnu sekvencu. ISBN se još ne proverava po kontrolnoj cifri.
- Formule se ne izvršavaju; neispravni redovi ostaju u preview stanju sa greškom. Pokušaji stvarne obrade ostaju nula.
- Stvarni uvoz, recovery komanda, lista/ispravke/izbor redova i UI ostaju za naredne faze.

### Tests

- `BookImportPreparationTest` pokriva stvarne XLSX fajlove, upload/izolaciju biblioteka, ograničenja, normalizaciju, lease/retry i 10.000 redova u tačno 20 insert chunk-ova sa rastom vršne memorije ispod 64 MiB.
- Fokusirani i susedni regresioni testovi: 85 prolazi / 377 assertiona; uključene su inventarne knjige, štampa barkodova i aktivna biblioteka.

## [26.11.2026] Excel uvoz: faza 1 — infrastruktura i model

### Added

- OpenSpout `^4.33`, privatni disk i log kanal `imports`, konfiguracija limita/batch-eva i poseban `queue-imports` worker.
- Modeli `BookImport` i `BookImportRow`, tipizovane enumeracije i migracije sa originalnim/ispravljenim/konačnim podacima, brojačima pokušaja, selekcijom redova i DB lease poljima.
- Parcijalni unique indeks za jedan aktivan import po biblioteci, uključujući `ready` preview, i jedinstven broj Excel reda unutar importa.
- `BookImportPolicy` i globalne `book_imports` permisije; upload, procesori i UI ostaju za naredne faze.

### Changed

- Podrazumevani `DB_QUEUE_RETRY_AFTER` je 900s, duže od timeout-a database workera.
- Uvoz nema preview rezervacije inventarnih brojeva ili barkodova; postojeća dodela kopija nije menjana.
- Import ima samo dva režima: `isbn_check` i `excel_direct`. Ponovni pokušaj bez ISBN provere koristi `excel_direct`, bez zasebnog fallback režima.

### Tests

- `tests/Feature/BookImportInfrastructureTest.php` — DB jedinstvenost aktivnog importa i redova, istorijski podaci/FK ponašanje, policy scope i `/me` permisije.
- Fokusirana provera: 55 testova / 173 assertiona, uz postojeće testove inventarnih knjiga, štampe barkodova i aktivne biblioteke; Pint prolazi.

## [23.11.2026] Prebacivanje učenika: izbor odeljenja i obračun dostupnih učenika

### Added

- **Izbor odeljenja** (`frontend/src/pages/classes/class-transfer-page.tsx`, i18n) — checkbox po redu tabele i „izaberi sve“ u zaglavlju; sva prenosiva odeljenja su podrazumevano čekirana, a neizabrana se preskaču bez validacije ciljnog odeljenja
- **Potvrda i poruke** — potvrda prikazuje broj izabranih odeljenja i učenika; ako nijedno odeljenje nije izabrano, prikazuje se upozorenje i dugme je onemogućeno
- **Dokumentacija** (`README.md`) — uputstvo za pokretanje `ClassTransferDemoSeeder`-a i podaci za prijavu demo učenika

### Fixed

- **Preview obračun** (`app/Services/ClassTransferService.php`) — „Dostupni za prebacivanje“ više ne uključuje osmi razred; osmaoci se broje samo u „Završavaju školovanje“

### Changed

- **Query service refaktor** (`app/Services/Queries/*QueryService.php`, `app/DTOs/Queries/*ListQueryDTO.php`, `app/DTOs/Queries/SortingDTO.php`) — list endpointi sada koriste DTO i query servise; filtriranje, pretraga, relacije i sortiranje su izdvojeni iz kontrolera. Refaktorovani su `AuthorsController`, `BarcodePrintJobsController`, `BookCopiesController`, `BooksController`, `BorrowsController`, `CategoriesController`, `InventoryBooksController`, `LibrariesController`, `LibraryRequestsController`, `NewsController`, `PlacesController`, `RegionsController`, `ReservationsController`, `SchoolClassesController`, `SchoolYearsController`, `SettingsController`, `TagsController` i `UsersController`
- **Sort parser i builder** (`app/Services/Sorting/SortParser.php`, `app/Services/Sorting/SortRule.php`, `app/Services/Sorting/QuerySortBuilder.php`) — centralizovano parsiranje `sort`/`direction` parametara, whitelist kolona, fallback na podrazumevani sort i stabilan tie-breaker; uklonjeni su stari `LibraryFilters` i `TagFilters`, a `BorrowFilters` i `Text` su prilagođeni zajedničkoj pretrazi
- **Frontend sortiranje** (`frontend/src/components/ui/sortable-table-head.tsx`, `frontend/src/hooks/useTableSort.ts`, list stranice) — sortiranje kroz URL parametre, `aria-sort` i reset paginacije, primenjeno na glavne tabele
- **Keševi aktivne biblioteke** (`frontend/src/hooks/useAuth.tsx`) — promena aktivne biblioteke invalidira dashboard statistiku, opcije odeljenja, listu odeljenja i preview prebacivanja učenika
- **Konvencije** (`AGENTS.md`) — dokumentovana pravila za DTO/query servise, sort parser/builder i transliterovanu pretragu
- **Test infrastruktura** (`phpunit.xml`) — podignut `memory_limit` na 512M zbog rasta test suite

### Tests

- `tests/Feature/Auth/ClassTransferApiTest.php` — izbor podskupa odeljenja, preskakanje neizabranih odeljenja i obračun dostupnih učenika
- Cela suite na PostgreSQL-u prolazi; `npm run build` prolazi

## [22.11.2026] Sortiranje tabela na frontendu i backendu

Sve glavne tabele u dashboardu sada podržavaju sortiranje klikom na naziv kolone, sa `ASC`/`DESC` smerom i podrškom na API nivou.

### Added

- **Sorting sloj** (`app/Services/Sorting/SortParser.php`, `SortRule.php`, `QuerySortBuilder.php`) — zajednički `?sort=<kolona>&direction=asc|desc`, whitelist kolona, fallback na podrazumevani sort i stabilan tie-breaker
- **DTO sloj** (`app/DTOs/Queries/*ListQueryDTO.php`, `SortingDTO`) — kontroleri prevode request u tipizovane DTO objekte; query servisi više ne zavise od `Illuminate\Http\Request`
- **Domenski query servisi** (`app/Services/Queries/*QueryService.php`) — filteri, pretraga, relacije i sort mape izdvojeni iz kontrolera; kontroleri sada samo kreiraju DTO, pozivaju servis, paginiraju i vraćaju resource
- **Sortiranje endpointa** — autori, kategorije, tagovi, regije, mesta, biblioteke, novosti, korisnici, knjige, fizičke jedinice i arhiva, pozajmice, rezervacije, zahtevi za biblioteke, inventarne knjige, štampa barkodova, školske godine i učenici odeljenja
- **Frontend komponente** (`frontend/src/components/ui/sortable-table-head.tsx`, `frontend/src/hooks/useTableSort.ts`) — klikabilno zaglavlje sa strelicama, `aria-sort`, čuvanje `sort`/`direction` u URL-u i reset paginacije
- **Primena na tabele** — sve glavne list tabele, detalj knjige, arhiva, izdavanje, pozajmice, rezervacije, korisnici, školske godine, inventar, štampa barkodova i pregled prebacivanja učenika; tabele bez server paginacije sortiraju se lokalno

### Browser test

- Provereni su autori, kategorije, tagovi, regije, mesta, biblioteke, novosti, korisnici, knjige, fizičke jedinice, izdavanje, moje pozajmice, rezervacije, zahtevi, školske godine, inventar, štampa barkodova, detalj knjige, učenici odeljenja i prebacivanje učenika
- Za svaku sortabilnu kolonu provereni su `asc`, `desc`, URL parametri i vidljiv redosled

### Tests

- `tests/Feature/QueryServiceDtoTest.php` — direktno korišćenje query servisa sa ručno kreiranim DTO-om, bez HTTP sloja
- `tests/Unit/SortParserTest.php` — parsiranje dozvoljenih, praznih i nevažećih sort vrednosti i pravila za podrazumevani sort
- Cela suite na PostgreSQL-u: 541 test, 2052 assertiona
- React i javni Blade asseti build prolaze

## [22.11.2026] Zaštita brisanja autora i kategorija

Brisanje autora ili kategorije koji su povezani sa knjigama više nije dozvoljeno, na nivou baze i uz jasnu poruku korisniku.

### Changed

- **Migracija** (`database/migrations/2026_11_22_000001_add_restrict_constraints_to_book_authors_and_categories.php`) — `book_authors.author_id`, `books.category_primary_id` i `books.category_secondary_id` prelaze na `ON DELETE RESTRICT`; brisanje knjige i dalje cascade-uje veze u `book_authors`
- **Autori** (`app/Http/Controllers/AuthorsController.php`, lang) — brisanje autora sa povezanom knjigom vraća `422` i poruku `author_has_books`
- **Kategorije** (`app/Http/Controllers/CategoriesController.php`, lang) — brisanje kategorije koja je primarna ili sekundarna na knjizi vraća `422` i poruku `category_has_books`; provera uključuje i soft-obrisane knjige
- **Frontend** — bez izmena; postojeći toast prikazuje poruku greške

### Tests

- `tests/Feature/Auth/AuthorCrudApiTest.php` — autor sa knjigom se ne može obrisati
- `tests/Feature/Auth/CategoryCrudApiTest.php` — kategorija u primarnoj, sekundarnoj i soft-obrisanoj knjizi se ne može obrisati
- `tests/Feature/CatalogForeignKeyConstraintTest.php` — direktna DB provera `RESTRICT` i cascade ponašanja
- Cela suite na PostgreSQL-u: 540 testa, 2050 assertiona
- React i javni Blade asseti build prolaze

## [22.11.2026] Kanonizacija autora i kategorija

Dodata je zaštita od dupliranja autora i kategorija pri ručnom unosu i uvozu knjiga preko ISBN-a.

### Added

- **Autor servis** (`app/Services/AuthorResolverService.php`, `app/Support/Text.php`) — kanonski ključ autora neosetljiv na pismo, dijakritike, interpunkciju i redosled imena/prezimena; pronalaženje i reuse postojećeg autora u istoj biblioteci
- **Kategorija servis** (`app/Services/CategoryResolverService.php`) — kanonski ključ naziva bez promene redosleda reči; pronalaženje i reuse kategorije u istoj biblioteci i pod istim roditeljem
- **Primena** (`app/Services/BookService.php`, `app/Http/Controllers/CategoriesController.php`, `app/Http/Requests/StoreAuthorRequest.php`, `app/Http/Requests/UpdateAuthorRequest.php`) — ISBN i ručni unos knjiga reuse-uju postojeće autore, kreiranje kategorije vraća postojeći zapis, a ručno kreiranje/izmena autora odbija kanonski duplikat

### Pravila

- autori se porede samo unutar iste biblioteci
- kategorije se porede unutar iste biblioteke i istog roditelja
- ne postoji automatski merge postojećih duplikata

### Tests

- `tests/Unit/TextTest.php` — kanonski ključevi autora i naziva
- `tests/Feature/Auth/BookCrudApiTest.php` — reuse autora pri kreiranju knjige
- `tests/Feature/Auth/AuthorCrudApiTest.php` — zabrana kanonskog duplikata pri kreiranju i izmeni
- `tests/Feature/Auth/LibraryAdminCategoryAuthorTest.php` — reuse kategorije i razdvajanje po roditelju
- Cela suite na PostgreSQL-u: 534 testa, 2033 assertiona
- React i javni Blade asseti build prolaze

## [22.11.2026] Prikaz dugih naziva i opisa knjiga

Dugi opisi knjiga na javnom katalogu i dugi nazivi u izdavanju i pozajmicama više ne razvlače layout.

### Changed

- **Blade katalog** (`resources/css/app.css`) — opis knjige na stranici detalja ograničen je na 6 redova na desktopu i 5 redova na mobilnom, a naziv na koricama na 3 reda; svi prelasci preko limita dobijaju automatski `...` preko line-clamp-a
- **React** (`frontend/src/lib/text.ts`, strane izdavanja i pozajmica, modal za izdavanje i dijalog za vraćanje) — naziv knjige se skraćuje na 80 karaktera uz `...`, a pun naziv ostaje dostupan kroz hover (`title`); modal za izdavanje više ne razvlači dijalog zbog dugog naziva i status kopije ostaje vidljiv

### Tests

- `npm run build` za React i javne Blade assete prolazi

## [22.11.2026] ISBN pretraga: NBS izvor bez oznake u prikazu

Rezultat pronađen preko NBS/COBISS kataloga se korisnicima prikazuje kao rezultat iz baze, bez ikakve NBS oznake ili ikone.

### Changed

- **API** (`app/Http/Controllers/BooksController.php`) — `source` i `metadata.source` se za NBS rezultat mapiraju na `database`; interni naziv provajdera ostaje `nbs` samo za logove i dijagnostiku
- **Frontend** (`frontend/src/lib/isbn.ts`, `book-form-modal.tsx`, `book-copy-add-modal.tsx`, `book-copy-quick-add-modal.tsx`) — zajednička normalizacija izvora; NBS se u sva tri ISBN modala prikazuje kao „Interna baza“, a prevodi sa NBS oznakom su uklonjeni
- **Redosled pretrage** — nepromenjen: prvo interna baza, pa eksterni provajderi

### Tests

- `tests/Feature/Auth/IsbnLookupTest.php` — NBS rezultat se kroz API prikazuje kao `database`, a odgovor ne sadrži `nbs`
- Cela suite na PostgreSQL-u: 527 testa, 2005 assertiona
- `npm run build` prolazi

## [22.11.2026] Navigacija: podkategorija Administracija

Korisnici, odeljenja, tagovi, kategorije i autori su grupisani u novu sklopivu podkategoriju **Administracija** u glavnoj navigaciji, po istom obrascu kao šifarnici.

### Changed

- **Sidebar** (`frontend/src/components/layout/app-shell.tsx`, i18n) — izdvojena reusable `NavGroup` komponenta za sklopive grupe; `Administracija` se automatski otvara kada je aktivna neka od njenih stranica, a grupa se prikazuje samo ako korisnik ima dozvolu za bar jednu stavku
- **Navigacija** — top-level ostaju Početna, Biblioteke, Knjige i Izdavanje; u Administraciji su Korisnici, Odeljenja, Tagovi, Kategorije i Autori

### Tests

- `npm run build` prolazi

## [20.11.2026] Dashboard: pregled aktivne biblioteke

Dodat je red sažetih widgeta na dashboard za osoblje aktivne biblioteke: broj korisnika, ukupan fond knjiga, aktivne i prekoračene pozajmice.

### Added

- **API** (`app/Http/Controllers/DashboardController.php`, `app/Services/DashboardStatsService.php`, `routes/api.php`) — `GET /api/v1/dashboard/stats` vraća agregate za aktivnu biblioteku
- **Frontend** (`frontend/src/pages/dashboard-page.tsx`, `frontend/src/pages/borrows/library-borrows-page.tsx`, `frontend/src/types.ts`, `frontend/src/lib/api.ts`, i18n) — red widgeta sa ikonama i linkovima ka korisnicima, fondu i pozajmicama; widget prekoračenih pozajmica vodi na `/borrows/library?status=overdue`, a stranica pozajmica čita filter statusa iz URL-a; prikaz samo za administratora biblioteke, bibliotekara i superadmina kada je izabrana aktivna biblioteka

### Pravila

- widgeti se prikazuju samo za uloge `library_admin` i `librarian` u aktivnoj biblioteci, kao i za superadmina nad izabranom aktivnom bibliotekom
- bez aktivne biblioteke nema prikaza ni API poziva (superadmin mora izabrati biblioteku)
- korisnici se broje iz aktivnih članstava, knjige iz aktivnih fizičkih jedinica bez otpisa, a prekoračene pozajmice su aktivne pozajmice kojima je prošao rok vraćanja

### Tests

- `tests/Feature/Auth/DashboardStatsApiTest.php` — scope aktivne biblioteke, obavezna aktivna biblioteka, superadmin pristup i zabrana za članove i osoblje van svoje biblioteke
- Cela suite na PostgreSQL-u: 527 testa, 1998 assertiona
- `npm run build` prolazi

## [20.11.2026] Odeljenja: automatsko prebacivanje učenika u narednu školsku godinu

Dodato je prebacivanje učenika iz izabrane školske godine u neposredno narednu, sa pregledom mapiranja odeljenja, opcijom kreiranja nedostajućih ciljnih odeljenja i cross-year istorijom.

### Added

- **Servis i DTO** (`app/Services/ClassTransferService.php`, `app/DTOs/ClassTransferPreviewDTO.php`, `app/DTOs/ClassTransferResultDTO.php`, `app/Enums/ClassTransferRowStatusEnum.php`) — preview predloga prebacivanja, automatsko uparivanje odeljenja po razredu i nazivu, kreiranje nedostajućih ciljnih odeljenja, transakciono izvršavanje i rezultat po odeljenju
- **API** (`app/Http/Controllers/SchoolClassesController.php`, `app/Http/Requests/ClassTransferPreviewRequest.php`, `app/Http/Requests/ClassTransferRequest.php`, `routes/api.php`, `app/Policies/SchoolClassPolicy.php`, `app/Services/AuthorizationService.php`) — `GET /api/v1/classes/transfer/preview`, `POST /api/v1/classes/transfer`, `transferStudents` permisija i proširene opcije sa brojem odeljenja i podrazumevanom izvornom godinom
- **Istorija** (`database/migrations/2026_11_20_000001_add_previous_school_year_to_classroom_history_table.php`, `app/Models/ClassroomHistory.php`, `database/factories/ClassroomHistoryFactory.php`, `app/Services/SchoolClassService.php`) — `previous_school_year_id`, composite FK za prethodno odeljenje i check da su prethodna godina i odeljenje popunjeni zajedno; same-year promene i cross-year transfer sada koriste istu istoriju
- **Refaktor dodele** (`app/Services/SchoolClassService.php`) — izdvojene privatne metode za pronalaženje, kreiranje i premeštanje upisa, upis historyja i `transferStudentsToClass()`; ponašanje postojeće dodele učenika je nepromenjeno
- **Frontend** (`frontend/src/pages/classes/class-transfer-page.tsx`, `frontend/src/pages/classes/classes-page.tsx`, `frontend/src/App.tsx`, `frontend/src/types.ts`, `frontend/src/lib/api.ts`, `frontend/src/components/ui/alert-dialog.tsx`, i18n) — stranica `/classes/transfer` sa padajućim listama godina, tabelom mapiranja, čekiranjem odeljenja po redu (sva prenosiva odeljenja su podrazumevano izabrana), statusima, checkboxom za kreiranje odeljenja, potvrdom i rezultatom; dugme i baner na stranici odeljenja
- **Seeder** (`database/seeders/ClassTransferDemoSeeder.php`, `database/seeders/DatabaseSeeder.php`) — idempotentni podaci u biblioteci Akademija Filipovic: prethodna školska godina, 16 odeljenja i 240 učenika za testiranje transfera i automatskog kreiranja ciljnih odeljenja

### Pravila

- prebacivanje je moguće samo u neposredno narednu školsku godinu
- izvorno i ciljno odeljenje moraju biti iz iste biblioteke
- ciljno odeljenje mora biti aktivno i za jedan razred više
- razred 8 završava školovanje i ne dobija ciljno odeljenje
- učenici bez aktivnog članstva i učenici sa postojećim upisom u drugom odeljenju ciljne godine se preskaču i prijavljuju
- ponovno pokretanje transfera ne pravi duplikate

### Tests

- Cela suite na PostgreSQL-u prolazi (541 test, 2058 assertiona u trenutnom radnom stablu)
- `pint --test` za izmenjene fajlove prolazi
- `npm run build` prolazi

## [20.11.2026] Odeljenja: pregled, kreiranje i dodela učenika

Dodata je stranica odeljenja na nivou biblioteke, sa karticama, detaljima odeljenja i dodelom postojećih korisničkih naloga.

### Added

- **API i servisi** (`app/Http/Controllers/SchoolClassesController.php`, `app/Services/SchoolClassService.php`, `app/Policies/SchoolClassPolicy.php`, `app/Http/Requests/{StoreSchoolClassRequest,UpdateSchoolClassRequest,AssignSchoolClassStudentsRequest}.php`, `app/Http/Resources/{SchoolClassResource,ClassStudentResource,ClassCandidateResource}.php`, `app/Queries/SchoolClassesSearch.php`, `app/DTOs/StudentAssignmentResultDTO.php`, `app/Enums/StudentAssignmentOutcomeEnum.php`, `routes/api.php`) — `GET/POST/PUT/DELETE /api/v1/classes`, opcije za filtere, lista učenika, dostupni učenici, dodela i uklanjanje
- **Pravila** — bibliotekar, administrator biblioteke i superadmin vide odeljenja i učenike aktivne biblioteke; kreiranje/izmena/brisanje odeljenja je dostupno administratoru biblioteke i superadminu; odeljenja se kreiraju samo u aktivnoj školskoj godini; superadmin može promeniti godinu odeljenja samo ako ono nema učenike ni istoriju
- **Dodela učenika** — dodeljuju se samo postojeći aktivni članovi biblioteke sa rolom `user`; premeštanje između odeljenja menja current zapis i upisuje `classroom_history`; uklanjanje takođe upisuje istoriju; neaktivno odeljenje ne prima nove učenike
- **Frontend** (`frontend/src/pages/classes/{classes-page,class-detail-page}.tsx`, `frontend/src/components/classes/{school-class-form-modal,add-class-students-modal}.tsx`, `frontend/src/{App.tsx,components/layout/app-shell.tsx,types.ts,lib/api.ts}`, i18n) — `/classes` kao grid kartica sa filterima, `/classes/:id` sa detaljima i listom učenika, modal za kreiranje/izmenu odeljenja i modal za dodelu postojećih korisnika uz upozorenje o premeštanju
- **Testovi** (`tests/Feature/Auth/SchoolClassApiTest.php`, `tests/Feature/Auth/SchoolClassStudentApiTest.php`) — CRUD, scope po aktivnoj biblioteci i godini, validacija, dozvole, dodela/premeštanje/uklanjanje i istorija

### Changed

- **Lista učenika** (`frontend/src/pages/classes/class-detail-page.tsx`) — klik na red učenika ili na njegovo ime otvara profil korisnika sa karticama, podacima, rezervacijama i pozajmicama; uklanjanje iz odeljenja ne pokreće navigaciju

### Tests

- Cela suite na PostgreSQL-u: 500 testa, 1880 assertiona
- `pint --test` prolazi
- `npm run build` prolazi

## [19.11.2026] Školske godine, odeljenja i centralni DB exception handler

Postavljena je baza, modeli, CRUD i scheduler za školske godine i odeljenja, testovi su prebačeni na PostgreSQL, a neobrađene data-integrity greške sada vraćaju kontrolisan API odgovor.

### Added

- **Migracije** (`database/migrations/2026_11_19_000001_create_school_years_table.php`, `2026_11_19_000002_create_classes_table.php`, `2026_11_19_000003_create_student_class_table.php`, `2026_11_19_000004_create_classroom_history_table.php`) — globalne `school_years`, `classes` sa obaveznim `library_id` i `school_year_id`, current `student_class` po korisniku/biblioteci/godini i append-only `classroom_history`; composite FK-ovi čuvaju da odeljenje pripada istoj biblioteci i školskoj godini, a CHECK constrainti pokrivaju datume, `grade` 1–8 i smislen history događaj
- **Modeli i enum** (`app/Enums/SchoolGrade.php`, `app/Models/SchoolYear.php`, `SchoolClass.php`, `ClassEnrollment.php`, `ClassroomHistory.php`, dopune `User` i `Library`) — `SchoolGrade` 1–8 sa rimskim labelama, `SchoolYear` sa izvedenim nazivom `2026/2027`, odeljenja sa castom razreda, current raspored po korisniku/biblioteci/godini, append-only istorija promena i relacije ka korisnicima i bibliotekama
- **Fabrike i seeder** (`database/factories/SchoolYearFactory.php`, `SchoolClassFactory.php`, `ClassEnrollmentFactory.php`, `ClassroomHistoryFactory.php`, `database/seeders/SchoolYearSeeder.php`, `DatabaseSeeder`) — idempotentno kreiranje tekuće i naredne godine, aktivna podešavanja i konzistentni test podaci
- **`DatabaseExceptionService`** (`app/Services/DatabaseExceptionService.php`) — prepoznavanje PostgreSQL FK (`23503`), unique (`23505`) i check (`23514`) grešaka
- **Centralni exception handler** (`bootstrap/app.php`) — za API/JSON zahteve vraća generički 422 za neobrađene FK, unique i check violation greške, sa porukama na sva tri jezika
- **Testovi** (`tests/Feature/Auth/DatabaseExceptionHandlerTest.php`, `tests/Unit/DatabaseExceptionServiceTest.php`, `tests/Feature/SchoolYearModelTest.php`) — unique/check fallback kroz stvarni API zahtev, klasifikacija SQLSTATE kodova i modeli/relacije/seeder

### Changed

- **Test baza** (`phpunit.xml`, `README.md`) — testovi više ne koriste SQLite, već PostgreSQL bazu `ebiblioteka_testing`; host, korisnik i lozinka se preuzimaju iz `.env`
- **Notifikacije** (`app/Services/Notification/NotificationDeliveryService.php`) — deduplikacija koristi `insertOrIgnore` (`ON CONFLICT DO NOTHING`), pa unique konflikt ne abortuje spoljnu PostgreSQL transakciju
- **Brisanje korisnika** (`app/Http/Controllers/UsersController.php`) — `forceDestroy` je u `DB::transaction` (savepoint u testovima), a lokalni FK `try/catch` je uklonjen u korist centralnog handlera
- **Validacija** (`lang/{sr-Cyrl,sr-Latn,en}/validation.php`) — generičke poruke za povezane zapise, duplikate i nevalidne podatke

### Školske godine — CRUD, aktivacija i notifikacije

- **CRUD API** (`app/Http/Controllers/SchoolYearsController.php`, `app/Http/Requests/StoreSchoolYearRequest.php`, `UpdateSchoolYearRequest.php`, `app/Http/Resources/SchoolYearResource.php`, `app/Policies/SchoolYearPolicy.php`, `routes/api.php`) — superadmin-only `GET/POST/PUT/DELETE /api/v1/system/school-years`, aktivacija i prekidač automatske aktivacije; `SchoolYearValidator` centralizuje proveru datuma, preklapanja i zaključavanja godine
- **Servisi** (`app/Services/SchoolYearService.php`, `SchoolYearAutoCreationService.php`, `app/Providers/AppServiceProvider.php`) — aktivna godina iz settings tabele, ručna/automatska aktivacija, kreiranje predstojeće godine preko zasebnog servisa i obaveštenje o promeni aktivne godine
- **Scheduler** (`routes/console.php`, `app/Console/Commands/ActivateSchoolYear.php`, `NotifySchoolYearUpcoming.php`) — `school-years:activate` 1. septembra u 00:00 UTC i `school-years:notify-upcoming` svakodnevno u 08:00 UTC; podsetnik se šalje u sedmodnevnom prozoru
- **Notifikacije** (`app/Services/Notification/SchoolYearNotificationService.php`, `SchoolYearNotificationMail.php`, `SendSchoolYearNotification.php`, `app/Enums/SchoolYearNotificationType.php`, `resources/views/emails/school-year/*`, `lang/*/emails.php`) — „upcoming“ i „activated“ emailovi samo za bibliotekare, administratore biblioteka i superadministratore, uz `notification_deliveries` deduplikaciju i prevode
- **Frontend** (`frontend/src/components/settings/school-year-settings-card.tsx`, `school-year-form-modal.tsx`, `frontend/src/pages/settings/system-settings-page.tsx`, `frontend/src/{types.ts,lib/api.ts}`, i18n) — lista godina, kreiranje/izmena/brisanje, aktivacija i prekidač automatske aktivacije u sistemskim podešavanjima

### Globalni API error fallback

- **`bootstrap/app.php` + `lang/{sr-Cyrl,sr-Latn,en}/errors.php`** — neobrađene greške na API/JSON zahtevima vraćaju generički 500 JSON sa prevedenom porukom; validacione, autentifikacione, `HttpResponse` i HTTP greške ispod 500 zadržavaju svoj standardni odgovor
- **Test** (`tests/Feature/Auth/ApiExceptionHandlerTest.php`) — provera generičkog 500 odgovora za neobrađenu API grešku

### Tests

- Cela suite na PostgreSQL-u: 477 testa, 1747 assertiona
- `pint --test` prolazi

## [17.11.2026] Notifikacije: fallback jezika i tekst dnevnog pregleda

### Changed

- **Fallback jezika emailova** (`app/Services/Mail/TransactionalMailService.php`) — nepodržan `APP_LOCALE` ili jezik primaoca koristi `sr-Cyrl`, umesto sirovih translation ključeva
- **Dnevni digest** (`lang/sr-Cyrl/emails.php`) — naslov i uvod sada koriste „pregled aktivnosti“ umesto „pregled cirkulacije“

### Tests

- **Testovi notifikacija** (`tests/Feature/Auth/CirculationNotificationTest.php`) — pokriveni su staff obaveštenja za superadmine i fallback na podržani jezik emaila
- **Playwright testovi notifikacija** — proverene su situacije slanja različitih tipova obaveštenja korisnicima i bibliotekarima, u zavisnosti od tipova uključenih u podešavanjima biblioteke

## [16.11.2026] Notifikacije: rezervacije, pozajmice, rokovi i dnevni digest

Dodat email notification sloj za cirkulaciju sa deduplikacijom, queue-om i schedulerom.

### Added

- **Modeli i migracije** (`database/migrations/2026_11_16_*`, `app/Models/NotificationDelivery.php`) — `notification_deliveries` sa unique `dedupe_key`, `users.locale` i notifikaciona podešavanja u `library_settings`
- **Servisi** (`app/Services/Notification/CirculationNotificationService.php`, `NotificationDeliveryService.php`) — potvrde za rezervacije i pozajmice, podsetnici, deduplikacija i evidentiranje statusa isporuke
- **Queue slanje** (`app/Jobs/SendCirculationNotification.php`) — worker šalje email, a `notification_deliveries` se označava kao poslato tek nakon uspešnog slanja ili kao neuspešno nakon iscrpljenih pokušaja; `composer dev` sluša `emails` i `default` redove
- **Mail sloj** (`app/Mail/CirculationNotificationMail.php`, `app/Enums/CirculationNotificationType.php`, `resources/views/emails/circulation/*`, `lang/*/emails.php`) — jedan generički Mailable sa tipovima i HTML/text šablonima na tri jezika
- **Cron komande** (`notifications:reservation-expiring`, `notifications:user-loans-due`, `notifications:staff-daily-digest`) — podsetnici za istek rezervacije, rok vraćanja, prekoračenja i dnevni digest za bibliotekare
- **Scheduler** (`routes/console.php`) — satni podsetnik za rezervacije i dnevni podsetnici/digest u 08:00
- **Jezik primaoca** — `users.locale` i izbor jezika email obaveštenja u profilu
- **Podešavanja biblioteke** (`app/DTOs/LibrarySettingsData.php`, `app/Enums/LoanReminderWindow.php`) — rokovi podsetnika, zajednički DTO za API odgovore i tipizovan prozor podsetnika; uključivanje/isključivanje staff i user notifikacija
- **Testovi** (`tests/Feature/Auth/CirculationNotificationTest.php`) — potvrde, otkazivanja, istek, due/overdue podsetnici, dnevni digest, deduplikacija i statusi queue slanja

## [14.11.2026] Javni sajt: proizvodna početna, registracija škole, demo i FAQ

### Added

- **Nova početna** (`resources/views/public/home.blade.php`, `resources/views/public/home/*`) — hero sa registracijom i demom, činjenice, argument „papir/Excel → softver“, moduli, srpski školski sistem sa razredima i školskim godinama, demo uloge, vodič, FAQ, kontakt i prošireni footer; preporuke knjiga uklonjene su sa početne, a stranice biblioteka ostaju nepromenjene
- **Registracija škole** (`app/Http/Controllers/PublicLibraryRequestController.php`, `app/Http/Requests/StoreLibraryRequestRequest.php`, `app/Models/LibraryRequest.php`, `app/Enums/LibraryRequestStatus.php`, `database/migrations/2026_11_14_000001_create_library_requests_table.php`, `resources/views/public/library-requests/create.blade.php`, ruta `/registracija`) — zahtev se čuva u `library_requests`, a mejl ide svim superadminima uz `Reply-To` na kontakt škole; Turnstile i throttle zaštita
- **Mejl o zahtevu** (`app/Mail/LibraryRequestReceived.php`, `resources/views/emails/library-request*.blade.php`, `lang/*/emails.php`) — HTML i tekstualna verzija sa podacima o školi, tipu, gradu, adresi, kontaktu i poruci
- **Demo i sadržaj** (`config/public_site.php`) — demo uloge administrator/bibliotekar/korisnik, FAQ, vodič, moduli, poređenje i kontakt podaci; demo nalozi se kasnije kreiraju seederom
- **Dizajn i interakcija** (`resources/css/app.css`, `resources/js/app.ts`) — novi blokovi u postojećem jeziku sajta, ARIA tabovi za demo, native FAQ akordeon i generički flash modal
- **SEO** (`resources/views/layouts/public.blade.php`) — meta opis, canonical, Open Graph i FAQPage JSON-LD
- **Testovi** (`tests/Feature/PublicHomeTest.php`, `tests/Feature/PublicLibraryRequestTest.php`) — nove sekcije, uklanjanje preporuka, validacija, upis, mejl superadminima, fallback primalac, Turnstile i success modal

## [14.11.2026] Nalozi: email sa novom lozinkom pri admin resetu

### Added

- **Mejl o promeni lozinke** (`app/Mail/PasswordChanged.php`, `app/Services/Mail/UserMailService.php`, `resources/views/emails/password-changed.blade.php`, `resources/views/emails/password-changed-text.blade.php`, `lang/*/emails.php`) — kada administrator promeni lozinku korisniku, na `emails` queue se šalje transakcioni mejl sa novom lozinkom i linkom za prijavu
- **Testovi** (`tests/Feature/Auth/PasswordChangedMailTest.php`) — provera slanja pri admin resetu i da promena sopstvene lozinke preko profila ne pokreće ovaj mejl

## [13.11.2026] Cirkulacija: izdavanje i razduživanje pozajmica

Realizovan legacy tok pozajmica: izdavanje po barkodu fizičke jedinice, izdavanje bez rezervacije, realizacija rezervacije, razduživanje sa obračunom prekoračenja i indeks pozajmica biblioteke.

### Added

- **Modeli i migracije** (`database/migrations/2026_11_13_000008_add_lending_settings_to_library_settings_table.php`, `2026_11_13_000009_create_borrows_table.php`, `app/Models/Borrow.php`) — `borrows` sa vezom na rezervaciju, rokovima, povratkom i obračunom prekoračenja; `library_settings` dobija `lend_days` i `overdue_price_per_day`
- **Domenska logika** (`app/Services/BorrowService.php`, `app/Services/ReservationService.php`) — izdavanje bez rezervacije, izdavanje rezervisanog primerka, potvrda zamene primerka, razduživanje i audit kroz `book_history`
- **API i autorizacija** (`app/Http/Controllers/BorrowsController.php`, `app/Http/Requests/StoreBorrowRequest.php`, `app/Http/Resources/BorrowResource.php`, `app/Policies/BorrowPolicy.php`, `app/Queries/BorrowFilters.php`, `routes/api.php`) — `GET/POST /api/v1/borrows`, `GET /borrows/library`, `GET /borrows/lookup`, `POST /borrows/{id}/return`, `GET /users/{id}/borrows` i `POST /reservations/{id}/issue`
- **Rezervacija → pozajmica** — ako korisnik ima rezervaciju za drugi primerak, API vraća `409` sa detaljima konflikta; izdavanje se nastavlja tek uz `confirm_reservation_exchange`
- **Frontend** (`frontend/src/pages/borrows/*`, `frontend/src/components/borrows/*`) — stranice „Moje pozajmice“ i „Pozajmice biblioteke“, modal za izdavanje, dijalog razduženja, akcije na fizičkim jedinicama, profilu korisnika i rezervacijama
- **Šifarnici** (`frontend/src/components/layout/app-shell.tsx`, `frontend/src/pages/settings/system-settings-page.tsx`) — regije, mesta, novosti i sistemska podešavanja grupisani u „Šifarnici“; sistemska podešavanja su dostupna samo superadminu
- **Lokalizacija i audit** (`frontend/src/i18n/locales/*.json`, `lang/*/validation.php`) — novi tekstovi za pozajmice, podešavanja i akcije `borrow`/`return`; ispravljeno ugnježđivanje `bookHistory` prevoda
- **Testovi** (`tests/Feature/Auth/BorrowApiTest.php`) — izdavanje, konflikti rezervacija, razduživanje, prekoračenje, scope i podešavanja

## [01.10.2026] Knjige: štampa bar-kodova celog fonda kroz `print` queue

Realizovan deo PRD §14 — brza štampa cele biblioteke jednim klikom (legacy paritet sa `barcode_prints`; serverske liste za štampu ostaju za sledeću fazu).

### Added

- **Model i migracija** (`database/migrations/2026_10_01_000001_create_barcode_print_jobs_table.php`, `app/Models/BarcodePrintJob.php`, `app/Enums/BarcodePrintJobStatus.php`) — `barcode_print_jobs` sa `scope` (`library`), `format`, statusima `pending/processing/completed/failed`, privatnom putanjom fajla, brojačima `items_count`/`invalid_count` i `failure_reason`
- **Queue posao i servis** (`app/Jobs/GenerateBarcodePrintPdf.php`, `app/Services/BarcodePrintService.php`) — `print` queue (`tries=1`, `timeout=600`), idempotencija; PDF obuhvata sve nearhivirane jedinice aktivne biblioteke (uklj. otpisane), bez jedinica arhiviranih naslova/kopija, u redosledu inventarnog broja; neispravni EAN-13 se preskaču i broje
- **API i autorizacija** (`app/Http/Controllers/BarcodePrintJobsController.php`, `app/Http/Requests/StoreBarcodePrintJobRequest.php`, `app/Http/Resources/BarcodePrintJobResource.php`, `app/Policies/BarcodePrintJobPolicy.php`, `routes/api.php`) — `GET/POST /api/v1/barcode-print-jobs`, `GET /{id}`, `GET /{id}/download` (409 dok posao nije gotov), `DELETE /{id}` (briše i fajl); scope po aktivnoj biblioteci, pristup za `superadmin`/`library_admin`/`librarian`
- **Privatni disk i log kanal** (`config/filesystems.php`, `config/logging.php`) — `barcode` disk (`storage/app/private/barcode-print`) i `barcode` log kanal
- **Worker** (`docker-compose.yml`) — `queue-print` servis (`queue:work database --queue=print --tries=1 --timeout=600`) izolovan od email/inventory queue-a
- **Frontend** (`frontend/src/pages/books/books-barcode-print-page.tsx`, `frontend/src/hooks/useBarcodePrintJobStatus.ts`, `frontend/src/types.ts`, `frontend/src/lib/api.ts`, `frontend/src/App.tsx`, `frontend/src/pages/books/books-landing-page.tsx`) — stranica `/books/barcode-print` sa karticom na books landing-u, izborom formata (`label`/`a4`), listom poslova sa automatskim polling-om na 10s, preuzimanjem i brisanjem uz potvrdu, i napomenom o „Actual size"
- **Lokalizacija** (`lang/{sr-Cyrl,sr-Latn,en}/barcode.php`, `frontend/src/i18n/locales/*.json`) — statusi, greške, kolone i tekstovi stranice na tri jezika
- **Testovi** (`tests/Feature/Auth/BarcodePrintJobApiTest.php`) — dispatch na `print` queue, scope aktivne biblioteke, 409 pre generisanja, preskakanje nevalidnih barkoda i arhiviranih jedinica, generisanje PDF-a i failure tok, brisanje fajla i zapisa

## [16.09.2026] Katalog: tagovi i kategorije po aktivnoj biblioteci i reaktivna promena biblioteke

### Added

- **Tagovi i kategorije striktno zahtevaju aktivnu biblioteku** (`app/Http/Controllers/TagsController.php`, `app/Http/Controllers/CategoriesController.php`) — oba kontrolera koriste `ActiveLibraryService::requireActiveLibrary`, pa bez izabrane aktivne biblioteke vraćaju `422 active_library_required`. Superadmin sa aktivnom bibliotekom može eksplicitnim `library_id` (TagSelect/CategorySelect, page filter) da preusmeri na drugu biblioteku; ne-superadmin je uvek vezan za aktivnu.
- **Testovi** (`tests/Feature/Auth/{TagCrudApiTest,LibraryAdminTagsTest,CategoryCrudApiTest,SearchTransliterationTest}.php`) — superadmin vidi samo stavke aktivne biblioteke, 422 bez aktivne, eksplicitni filter nadjačava aktivnu, a ne-superadmin ne može da je nadjača

### Changed

- **Reaktivna promena aktivne biblioteke** (`frontend/src/pages/categories/categories-page.tsx`, `frontend/src/pages/tags/tags-page.tsx`, `frontend/src/hooks/useInventoryBookStatus.ts`) — `activeLibrary.id` je dodat u `queryKey`, pa se liste kategorija, tagova i inventarnih knjiga same osveže pri promeni aktivne biblioteke (bez ručnog refresh-a)
- **Frontend guard** (`frontend/src/pages/categories/categories-page.tsx`, `frontend/src/pages/tags/tags-page.tsx`) — bez aktivne biblioteke prikazuje se `books.activeLibraryRequired`, a upit se ne šalje (`enabled`)
- **`useInventoryBookStatus`** (`frontend/src/hooks/useInventoryBookStatus.ts`) — prima `libraryId` umesto `enabled`; upit je vezan za aktivnu biblioteku

## [16.09.2026] Katalog: aktivna biblioteka obavezna za sve book/copy liste

### Added

- **`ActiveLibraryService::requireActiveLibrary`** (`app/Services/ActiveLibraryService.php`) — vraća aktivnu biblioteku ili baca `ValidationException` (`validation.custom.active_library_required`, HTTP 422); koristi se na svim listama kataloga
- **Testovi izolacije i 422** (`tests/Feature/Auth/{BookCopyApiTest,BookCrudApiTest,InventoryBookApiTest}.php`) — superadmin vidi samo stavke aktivne biblioteke; bez izabrane aktivne biblioteke liste vraćaju 422

### Changed

- **Server enforce aktivne biblioteke i za superadmina** (`app/Http/Controllers/BooksController.php`, `BookCopiesController.php`, `InventoryBooksController.php`) — `GET /books`, `/books/archive`, `/book-copies`, `/book-copies/archive`, `/inventory-books` uvek scope-uju na aktivnu biblioteku iz sesije; superadmin više ne vidi sve biblioteke na ovim listama, a `library_id` query param više nije zaobilaznica
- **Frontend guard** (`frontend/src/pages/books/book-detail-page.tsx`, `books-archive-page.tsx`, `books-inventory-books-page.tsx`, `frontend/src/hooks/useInventoryBookStatus.ts`) — bez izabrane aktivne biblioteke prikazuje se `books.activeLibraryRequired`, a zahtevi se ne šalju (`enabled`)
- **Postojeći testovi** (`tests/Feature/Auth/{BookCopyApiTest,BookCrudApiTest,BookCopyOrderingTest}.php`) — superadmin pozivi listama postavljaju aktivnu biblioteku preko `withSession`

## [16.09.2026] Katalog: filteri fizičkih jedinica po svim poljima

### Added

- **Kolone filteri na `GET /book-copies`** (`app/Queries/BookCopyFilters.php`) — nova `BookCopyFilters` klasa po uzoru na `UserFilters`; podržava tekstualne filtere (`publisher`, `publish_place`, `publish_year`, `issue_number`, `dimension`, `part`, `udk`, `book_number`, `place_on_shelf`, `notice`, `rec_error_notice`) sa transliterovanom pretragom, enum filtere (`binding`, `origin`), boolean stanja (`borrowed`, `reserved`, `rec_error`), opsege (`price_from`/`price_to`, `num_of_pages_from`/`num_of_pages_to`, `date_add_from`/`date_add_to`) i izvedeni `status` (`available`/`borrowed`/`record_error`/`written_off`)
- **Kolapsibilna „Filteri" ploča** (`frontend/src/components/books/book-copies-filters-panel.tsx`) — nova komponenta sa svim poljima fizičke jedinice, „Primeni"/„Poništi" i brojačem aktivnih filtera
- **Testovi** (`tests/Feature/Auth/BookCopyApiTest.php`) — pokriveni publisher/binding, origin/price opseg, broj strana/datum opseg, `notice` kroz pisma, boolean stanja, izvedeni status i nepoznata enum vrednost

### Changed

- **`BookCopiesController@index`** (`app/Http/Controllers/BookCopiesController.php`) — kolonski filteri delegirani na `BookCopyFilters`, zadržana `library_id`/`book_id` scoping i numeričko sortiranje po inventarnom broju
- **Stranica fizičkih jedinica** (`frontend/src/pages/books/book-copies-page.tsx`) — četiri polja brze pretrage (inv. broj, naslov, barkod, ISBN) ostaju u header traci sa istom logikom; `rec_error` select zamenjen izvedenim `status` filterom u novoj ploči; filteri se čuvaju u URL-u i badge prikazuje broj aktivnih
- **i18n** (`frontend/src/i18n/locales/sr-Cyrl.json`, `sr-Latn.json`, `en.json`) — dodat `books.copies.filters.*` na sva tri jezika

## [16.09.2026] Inventar: PDF knjiga inventara sa generisanjem u pozadini

### Added

- **Model i migracija** (`app/Models/InventoryBook.php`, `app/Enums/InventoryBookStatus.php`, `database/migrations/2026_09_16_000001_create_inventory_books_table.php`) — evidencija zahteva sa statusima `pending`/`processing`/`completed`/`failed`, vezom na biblioteku i korisnika, brojem stavki i putanjom fajla
- **Generisanje PDF-a** (`app/Services/InventoryBookPdfService.php`, `app/Jobs/GenerateInventoryBookPdf.php`) — legacy TCPDF port (landscape, 10 redova/stranica) pokrenut kroz `inventory` queue
- **API i autorizacija** (`app/Http/Controllers/InventoryBooksController.php`, `app/Http/Resources/InventoryBookResource.php`, `app/Policies/InventoryBookPolicy.php`, `routes/api.php`, `app/Services/AuthorizationService.php`) — `GET/POST /inventory-books`, `show` i `download` uz `managesLibrary`/superadmin; fajlovi na privatnom `inventory` disku (`serve => false`)
- **Frontend** (`frontend/src/pages/books/books-inventory-books-page.tsx`, `frontend/src/hooks/useInventoryBookStatus.ts`, `frontend/src/App.tsx`, `frontend/src/lib/api.ts`, `frontend/src/types.ts`, `frontend/src/pages/books/books-landing-page.tsx`) — stranica `/books/inventory-books` sa polling-om na 10s, statusima i preuzimanjem PDF-a
- **i18n i testovi** (`lang/{sr-Latn,sr-Cyrl,en}/inventory.php`, `tests/Feature/Auth/InventoryBookApiTest.php`) — prevodi i testovi za store/index/download/queue

### Changed

- **Konfiguracija** (`config/filesystems.php`, `config/logging.php`, `docker-compose.yml`) — privatni `inventory` disk, `inventory` log kanal i `queue-inventory` worker

## [16.09.2026] Zajednička normalizacija barkoda

### Changed

- **Izdvojen `normalizeBarcode`** (`frontend/src/lib/barcode.ts`, `frontend/src/components/users/user-filters-panel.tsx`) — funkcija za dopunu vodeće nule premeštena u zajednički modul

## [15.09.2026] UI: mobilne liste, paginacija i skraćivanje naslova

### Added

- **Mobilne liste kataloga** (`frontend/src/components/books/books-mobile-list.tsx`, `frontend/src/components/books/book-copies-mobile-list.tsx`, `frontend/src/components/books/books-archive-mobile-lists.tsx`) — prikaz naslova, fizičkih jedinica i arhive kao lista na telefonu (umesto tabele), sa akcijama izmena/brisanje i restore/force-delete, po uzoru na postojeće liste biblioteka
- **Mobilne liste šifarnika** (`frontend/src/components/places/places-mobile-list.tsx`, `frontend/src/components/regions/regions-mobile-list.tsx`, `frontend/src/components/news/news-mobile-list.tsx`) — mesta, regioni i vesti dobili mobilni prikaz sa ikonom, naslovom i akcijama
- **„Izaberi sve" na mobilnom** (`frontend/src/components/books/book-copies-mobile-list.tsx`, `frontend/src/components/users/users-mobile-list.tsx`) — checkbox u zaglavlju mobilne liste sa `indeterminate` stanjem, sinhronizovan sa `allPageSelected`/`somePageSelected` logikom tabele

### Changed

- **Prelazak tabela na mobilne liste** (`frontend/src/pages/books/books-page.tsx`, `frontend/src/pages/books/book-copies-page.tsx`, `frontend/src/pages/books/books-archive-page.tsx`, `frontend/src/pages/books/book-detail-page.tsx`, `frontend/src/pages/places/places-page.tsx`, `frontend/src/pages/regions/regions-page.tsx`, `frontend/src/pages/news/news-page.tsx`, `frontend/src/pages/users/users-page.tsx`) — tabele su sakrivene ispod `lg`, a na telefonu se prikazuju nove liste bez horizontalnog skrola; uklonjen stari inline mobilni prikaz vesti
- **Skraćivanje naslova sa „…"** (`frontend/src/components/ui/list.tsx`, `frontend/src/components/books/books-mobile-list.tsx`, `frontend/src/components/books/book-copies-mobile-list.tsx`, `frontend/src/components/news/news-mobile-list.tsx`) — `ListItemTitle` sada ima `truncate`, a inline linkovi naslova su `block truncate`, pa se dugi naslovi skraćuju umesto da prelivaju sadržaj
- **Kompaktna paginacija na mobilnom** (`frontend/src/components/pagination-bar.tsx`, `frontend/src/i18n/locales/sr-Cyrl.json`, `sr-Latn.json`, `en.json`) — na malim ekranima prikazuje se samo `Prethodna / Strana X od Y / Sledeća`, a brojevi strana tek od `sm`; dodat `pagination.pageOf` na sva tri jezika
- **Dinamički viewport i safe-area** (`frontend/src/components/layout/app-shell.tsx`, `frontend/src/components/auth/guards.tsx`, `frontend/src/pages/auth/auth-layout.tsx`) — `h-screen` → `h-dvh`, `min-h-0` na skrol kontejneru i `safe-area-inset-bottom` padding, da donja traka mobilnog browsera (Chrome/Brave) ne krije paginaciju
- **Prva kartica detalja knjige** (`frontend/src/pages/books/book-detail-page.tsx`) — zaglavlje je `flex-col` na mobilnom (`sm:flex-row`), sadržaj ima `min-w-0`, bedževi se prelamaju, a dugme „Izmeni" i bedž sa inventarnim brojevima više ne prelivaju horizontalno

## [15.09.2026] Katalog: po-bibliotečni barkod i dedup COBISS seed-a

### Changed

- **Po-bibliotečna jedinstvenost barkoda** (`database/migrations/2026_09_15_000001_scope_book_copies_barcode_to_library.php`) — `unique(barcode)` zamenjen sa `unique(library_id, barcode)`; dve biblioteke sada mogu imati isti inventarni broj/barkod (legacy ponašanje)
- **COBISS seeder bez offseta i sa dedup-om** (`database/seeders/CobissBookSeeder.php`) — uklonjeno primovanje sekvence na `library->id * 1_000_000`; `deduplicate()` zadržava po jedan zapis po naslovu i po ISBN-u (fixture ~210 → 200), čime numeracija ostaje neprekidna
- **Podrazumevani broj kopija** (`config/cobiss.php`) — `copies_max` `3 → 5`
- **COBISS seeder testovi** (`tests/Feature/CobissBookSeederTest.php`) — verifikacija EAN-13 barkoda, neprekidne numeracije (`1..8`) i idempotencije, uz test-only `configureCobissSeeder()` helper

## [15.09.2026] Katalog: pretraga fizičkih jedinica i naslova po ISBN-u

### Added

- **Pretraga kopija po ISBN-u** (`app/Http/Controllers/BookCopiesController.php`, `frontend/src/pages/books/book-copies-page.tsx`) — novi `isbn` filter (`LIKE %term%`) na `GET /book-copies` i polje u formi pretrage fizičkih jedinica
- **Pretraga naslova po ISBN-u** (`app/Http/Controllers/BooksController.php`, `frontend/src/pages/books/books-page.tsx`) — `isbn` filter preko aktivnih kopija (`whereHas('activeCopies')`) i polje u formi pretrage naslova
- **i18n i testovi** (`frontend/src/i18n/locales/*.json`, `tests/Feature/Auth/{BookCopyApiTest,BookCrudApiTest}.php`) — `books.searchIsbn` i `books.copies.searchIsbn` na sva tri jezika; testovi za filtriranje kopija i naslova po ISBN-u

## [15.09.2026] Katalog: COBISS uvoz, detekcija duplikata i brzi ISBN unos

### Added

- **COBISS+ harvest** (`app/Console/Commands/HarvestCobissCatalog.php`, `app/Services/Catalog/CobissHarvestService.php`, `config/cobiss.php`) — resumable `cobiss:harvest` komanda koja pretragom prikuplja COBISS ID-eve, čita `/full` JSON i normalizuje zapise u lokalni fixture uz poštovanje `Crawl-delay`; prihvataju se samo zapisi na srpskom (`cobiss.languages`)
- **NBS provider za harvest** (`app/Services/Isbn/NbsCatalogProvider.php`) — `search()` po proizvoljnom upitu i `lookupRecord()` direktno po COBISS ID-u (bez ISBN gejta), čitanje `languageCard` i izdvajanje prvog validnog ISBN-a iz polja sa više vrednosti
- **COBISS seeder i mapiranje kategorija** (`database/seeders/CobissBookSeeder.php`, `app/Services/Catalog/CobissCategoryMapper.php`, `database/seeders/CategorySeeder.php`) — idempotentan uvoz realnih naslova/kopija po aktivnim bibliotekama iz lokalnog fixture-a (`database/seeders/data/cobiss_books.json`), uz mapiranje vrste građe/UDK na drvo kategorija (`seedFor()`)
- **Detekcija duplikata naslova** (`app/Services/Isbn/BookMatcher.php`, `app/Http/Controllers/BooksController.php`, `routes/api.php`) — `duplicates()` sa kanonskim ključem naslova (bez podnaslova/odgovornosti, transliteracija, bez dijakritika) i neosetljivim redosledom autora; novi `GET /books/duplicate-check` i `409` sa `duplicate_books` pri kreiranju naslova bez `confirm_duplicate`
- **Brzi unos po ISBN-u** (`frontend/src/components/books/book-copy-quick-add-modal.tsx`, `book-copy-barcode-print-modal.tsx`, `book-copy-metadata-fields.tsx`, `copy-form.ts`) — modal za dodavanje kopije/naslova iz ISBN-a sa reuse/create tokom, zajednička polja metapodataka i izdvojen modal za štampu bar-koda
- **i18n i testovi** (`frontend/src/i18n/locales/*.json`, `tests/Feature/{CobissHarvestTest,CobissCategoryMapperTest,CobissBookSeederTest}.php`, `tests/Feature/Auth/{BookDuplicateApiTest,BookCopyOrderingTest}.php`) — `books.duplicate`, `books.quickAdd`, `barcode.formats.*Hint`; harvest/lookup, mapiranje kategorija, seeder, duplikati i numeričko sortiranje

### Changed

- **Separator autora** (`frontend/src/components/books/copy-form.ts`, `book-form-modal.tsx`, `book-copy-add-modal.tsx`) — autori se razdvajaju tačkom-zarezom (`;`) jer je zarez deo formata „Prezime, Ime"; prikaz autora u katalogu i detaljima ide sa `; `
- **Numeričko sortiranje inventarnih brojeva** (`app/Http/Controllers/BookCopiesController.php`, `app/Services/Isbn/IsbnLookupService.php`, `app/Models/Book.php`) — `CAST(order_number AS BIGINT)` umesto leksikografskog reda; dosledan `id` tiebreaker na listama (books, authors, categories, tags, regions, places, libraries, users, `ActiveLibraryService`, `LibraryCatalog`)
- **Izbor formata bar-koda** (`frontend/src/components/barcode/barcode-print-format-picker.tsx`) — komponenta premeštena iz `users/` u `barcode/` i koristi zajednički `barcode.formats` namespace
- **Zajednička polja kopije** (`book-copy-add-modal.tsx`, `book-form-modal.tsx`) — duplirani meta-podaci kopije i kalkulacija količine izdvojeni u `BookCopyMetadataFields`/`copy-form`, uz `onUseExistingTitle` tok
- **Scope kategorija po aktivnoj biblioteci** (`app/Http/Controllers/CategoriesController.php`) — superadmin bez eksplicitnog `library_id` dobija kategorije aktivne biblioteke; eksplicitni filter ima prednost, nesuperadmin ne može zaobići aktivnu biblioteku
- **Dvostruki skrol** (`frontend/src/components/layout/app-shell.tsx`, `frontend/src/components/ui/table.tsx`) — `overflow: hidden` na `html`/`body` dok je dashboard montiran i `overflow-y-hidden` na kontejneru tabele

### Fixed

- **Razmak „extended" nalepnica** (`app/Services/BarcodePdfService.php`) — bar-kod, EAN cifre i naziv biblioteke pomereni za 1 mm u oba formata (`label` i `a4`)
- **NBS parsiranje autora** (`app/Services/Isbn/NbsCatalogProvider.php`) — ispravljen regex za uklanjanje godina na kraju imena
- **Detalji naslova** (`frontend/src/pages/books/book-detail-page.tsx`, `book-copy-detail-page.tsx`) — zajednički modal za štampu bar-koda i `;` separator autora

## [15.09.2026] Datumi: jedinstven `d.m.Y` unos i prikaz kroz forme i API

### Added

- **`DateInput` komponenta** (`frontend/src/components/ui/date-input.tsx`) — maskiran unos datuma kao `dd.mm.yyyy` uz internu ISO (`Y-m-d`) vrednost; provera stvarnog datuma, lepljenje ISO oblika i normalizacija na blur
- **Formatirani datumi u resursima** (`app/Http/Resources/NewsResource.php`, `BookCopyResource.php`, `BookCopyWriteOffResource.php`) — `date_formatted` (`d.m.Y.`) za datum vesti i `date_add_formatted` za kopiju; `occurred_at`/`cancelled_at`/`created_at`/`updated_at`/`deleted_at` kao `d.m.Y. H:i`

### Changed

- **Forme** (`frontend/src/components/books/{book-form-modal,book-copy-add-modal,book-copy-edit-modal,book-copy-action-dialogs}.tsx`, `frontend/src/components/news/news-form-modal.tsx`) — native `type="date"` polja zamenjena `DateInput` komponentom
- **Prikaz datuma** (`frontend/src/pages/news/news-page.tsx`, `frontend/src/pages/books/book-copy-detail-page.tsx`, `frontend/src/types.ts`) — uklonjeno klijentsko `formatDate()`; koriste se `date_formatted`/`date_add_formatted` iz API-ja

## [14.09.2026] Knjige i fizičke jedinice: katalog, ISBN unos, inventarni brojevi i arhiva

### Added

- **Migracije** (`database/migrations/2026_09_14_00000{2..8}_*.php`) — `books` (slug, soft delete), `book_authors` (pivot), `book_copies` (puni legacy paritet + soft delete + `rec_error`), `book_copy_write_offs` (append-only otpisi sa snapshotom), `book_inventory_seq` (per-library sekvenca) i `slug` kolone za `libraries`/`categories` (sa backfill-om)
- **Modeli i concern** (`app/Models/Book.php`, `BookCopy.php`, `BookCopyWriteOff.php`, `BookInventorySequence.php`, `app/Models/Concerns/HasSlug.php`) — relacije, cast-ovi, `activeWriteOff`, `isWrittenOff`; `Library` na kreiranju pravi sekvencu, `Author`/`Category` dopunjeni relacijama
- **Servisi inventara** (`app/Services/InventoryNumberService.php`, `InventoryReconciliationService.php`, `BookCopyService.php`, `BookCopyWriteOffService.php`, `BookCopyAvailabilityService.php`, `BookService.php`) — atomska dodela inv. broja (`lockForUpdate`), EAN-13 barkod izveden iz broja, blokada preskoka, otpis/poništaj, računata dostupnost i upis naslova sa autorima
- **Režim numeracije po biblioteci** (`app/Models/Library.php`, `app/Http/Requests/{Store,Update}LibraryRequest.php`, `app/Http/Resources/LibraryResource.php`, `frontend/src/components/libraries/library-form-modal.tsx`, `frontend/src/types.ts`) — `inv_number_auto` (auto/ručni) sa default `true`, checkbox u formi biblioteke i per-library sekvenca na kreiranju
- **Nalepnice za knjige** (`app/Services/BarcodePdfService.php`, `app/Support/BarcodeLabel.php`) — naslov knjige iznad bar-koda (`title`) i dodatni redovi ispod EAN cifara (`captions`), skraćivanje teksta sa `…`; layout korisničkih nalepnica ostaje nepromenjen
- **ISBN pipeline** (`app/Services/Isbn/*`, `config/isbn.php`, `app/Providers/AppServiceProvider.php`) — normalizacija ISBN-10/13, redosled izvora **interna baza → Open Library → Google Books → NBS scraping**, keširanje (uključujući negativne rezultate) i `BookMatcher` za postojeće naslove
- **API i autorizacija** (`app/Http/Controllers/BooksController.php`, `BookCopiesController.php`, `app/Http/Requests/*`, `app/Http/Resources/{Book,BookCopy,BookCopyWriteOff}Resource.php`, `app/Policies/{Book,BookCopy}Policy.php`, `routes/api.php`) — CRUD, arhiva/restore/force, `isbn-lookup`, dodavanje kopija, otpis/poništaj, `rec-error`, bulk štampa i `inventory-sequence/sync`; `globalPermissions` dobija `books`/`book_copies`
- **Frontend admin** (`frontend/src/pages/books/*`, `frontend/src/components/books/*`, `frontend/src/components/ui/{textarea,date-input}.tsx`, `frontend/src/App.tsx`, `frontend/src/components/layout/app-shell.tsx`, `frontend/src/lib/api.ts`, `frontend/src/types.ts`) — landing sa karticama **Naslovi / Fizičke jedinice**, forme naslova sa ISBN pretragom, dodavanje/izmena kopija, otpis, `rec_error`, štampa nalepnica, reconciliation modal i ekran arhive
- **Izbor kategorija** (`frontend/src/components/categories/category-select.tsx`, `app/Http/Controllers/CategoriesController.php`) — opcija `allowCreate` za inline kreiranje kategorije, `seed`/`autoSelectSingle` za auto-izbor iz ISBN pretrage i transliterovana pretraga kategorija u oba pisma
- **Javni katalog** (`app/Support/LibraryCatalog.php`, `tests/Feature/PublicCatalogTest.php`) — realni podaci biblioteka/kategorija/naslova sa računatom dostupnošću umesto hardkodiranog stub-a
- **i18n** (`frontend/src/i18n/locales/{en,sr-Cyrl,sr-Latn}.json`, `lang/{en,sr-Cyrl,sr-Latn}/{books.php,validation.php}`) — `books` namespace, razlozi otpisa i validacione poruke
- **Testovi** (`tests/Feature/Auth/{InventoryNumber,BookCrudApi,BookCopyApi,IsbnLookup}Test.php`, `tests/Unit/IsbnNormalizerTest.php`, `tests/Feature/PublicCatalogTest.php`) — sekvenca/barkod, auto/ručni režim, reconciliation blokada, arhiva, otpis, ISBN izvori i padovi providera, javni katalog

### Changed

- **Javni katalog** — `PublicHomeTest` i javne stranice koriste realne biblioteke (slug, kategorije, naslovi) umesto fiksnih slugova iz stub-a
- **`.env.example`** — dokumentovane `GOOGLE_BOOKS_API_KEY`, `ISBN_HTTP_TIMEOUT`, `ISBN_CACHE_TTL` i NBS scraping promenljive
- **`README.md`** — status: katalog i fizičke jedinice označeni kao završeni, dodata stavka Import/Export (Excel/PDF)

### Notes

- ISBN se čuva na fizičkoj jedinici (legacy paritet); dedup pre eksternog poziva ide preko `book_copies.isbn`
- Nema denormalizovanih `available`/`total` — računa se iz kopija (otpisane i arhivirane nisu u fondu)
- Nema preskoka inventarnih brojeva: discrepancy blokira dodavanje kopija (409) i traži rešavanje arhive; `sync` poravnava sekvencu na najveći postojeći broj
- NBS scraping je podrazumevano isključen i zahteva `NBS_CATALOG_SEARCH_URL` i XPath izraze

## [11.09.2026] Korisnici: EAN-13 bar-kodovi, štampa nalepnica i pretraga u oba pisma

### Added

- **EAN-13 bar-kod generator** (`app/Support/BarCode.php`) — server-side generisanje sa kontrolnom cifrom (`calculateChecksum`), `validate()` i `generateFromBaseNumber()` za inventarne brojeve; atomska dodela osnove kroz `bar_code_seq` tabelu sa `lockForUpdate` u transakciji
- **Sekvenca bar-kodova** (`database/migrations/2026_09_11_000003_create_bar_code_seq_table.php`) — legacy-kompatibilna `bar_code_seq` tabela (inicijalna vrednost 0) radi jednostavnije kasnije migracije podataka
- **SVG bar-kod i DTO nalepnice** (`app/Support/BarCodeImage.php`, `app/Support/BarcodeLabel.php`) — rezolucijski nezavisan EAN-13 prikaz (95 modula, spajanje susednih crta) i nosilac podataka jedne nalepnice sa rezervisanim `captions`
- **PDF servis nalepnica** (`app/Services/BarcodePdfService.php`, `app/Enums/BarcodePrintFormat.php`, `composer.json`) — TCPDF `write1DBarcode` bez GD zavisnosti; `label` (62×29 mm, jedan bar-kod po strani) i `a4` (4×12 mreža, 48 nalepnica, row-major)
- **Zahtevi i resurs** (`app/Http/Requests/PrintUserBarcodeRequest.php`, `app/Http/Requests/PrintUserBulkBarcodeRequest.php`, `app/Http/Resources/UserDetailResource.php`) — validacija `format`/`user_ids` i `bar_code_svg` u detaljima korisnika
- **Bulk bar-kod endpointi i autorizacija** (`app/Http/Controllers/UsersController.php`, `app/Policies/UserPolicy.php`, `routes/api.php`) — `POST /users/bulk/barcode` (regeneracija) i `POST /users/bulk/barcode/print` (štampa), plus `GET /users/{user}/barcode` i `GET /users/{user}/barcode/print`; `guardBulkBarcodeScope()` ograničava admina biblioteke na članove aktivne biblioteke, a štampa odbija korisnike bez validnog bar-koda (422)
- **Frontend bar-kod komponente** (`frontend/src/components/users/user-barcode.tsx`, `barcode-print-format-picker.tsx`, `user-barcode-print-modal.tsx`, `user-barcode-bulk-print-modal.tsx`, `user-barcode-bulk-modal.tsx`, `frontend/src/pages/users/user-detail-page.tsx`, `frontend/src/pages/users/users-page.tsx`) — prikaz bar-koda, izbor formata i modalne akcije za pojedinačnu i bulk štampu/regeneraciju
- **Preuzimanje PDF-a** (`frontend/src/lib/api.ts`) — `api.download()` sa POST + CSRF i `downloadBlob()` helper
- **Transliterovana pretraga** (`app/Support/Text.php`, `app/Queries/Concerns/AppliesTransliteratedSearch.php`, `app/Queries/LibraryFilters.php`, `app/Queries/TagFilters.php`) — `Text::lat()`, `Text::searchVariants()` i zajednički trait koji gradi ILIKE uslove za oba pisma; ekstrahovani filteri za biblioteke i tagove
- **i18n i validacija** (`lang/{en,sr-Cyrl,sr-Latn}/barcode.php`, `frontend/src/i18n/locales/{en,sr-Cyrl,sr-Latn}.json`, `lang/{en,sr-Cyrl,sr-Latn}/validation.php`) — prevodi formata i akcija, `users_without_barcode` poruka
- **Testovi** (`tests/Unit/{BarCode,BarCodeImage,BarcodePdfService,BarcodePrintFormat,Text}Test.php`, `tests/Feature/Auth/{UserBarcode,UserBarcodePrint,UserBulkBarcode,UserBulkBarcodePrint,SearchTransliteration}Test.php`) — checksum, SVG sekvenca, PDF layout, transliteracija, scope i autorizacija

### Changed

- **Kreiranje korisnika** (`app/Http/Requests/StoreUserRequest.php`, `app/Http/Controllers/UsersController.php`) — klijentski `bar_code` se ignoriše; server uvek dodeljuje validan EAN-13
- **Izmena korisnika** (`app/Http/Requests/UpdateUserRequest.php`, `app/Http/Controllers/UsersController.php`, `frontend/src/components/users/user-form-modal.tsx`) — umesto ručnog unosa bar-koda, opcija `regenerate_barcode` (checkbox) eksplicitno traži novi kod
- **Pretraga korisnika** (`app/Queries/UserFilters.php`, `frontend/src/components/users/user-filters-panel.tsx`) — `UserFilters` koristi transliterovane varijante i normalizuje skenirani bar-kod (dodaje vodeću nulu na 12 cifara); filter panel je `<form>` sa submit-om
- **Filteri biblioteka i tagova** (`app/Http/Controllers/LibrariesController.php`, `app/Http/Controllers/TagsController.php`) — inline pretraga zamenjena `LibraryFilters`/`TagFilters` klasama
- **PRD** (`PRD_laravel_react_migracija.md`, `PRD_laravel_react_migracija.html`) — dokumentovana EAN-13 generacija, `bar_code_seq` i pravilo bez skraćivanja inventarnog broja

### Removed

- **`GET /users/barcode/next`** (`routes/api.php`, `app/Http/Controllers/UsersController.php`, `frontend/src/lib/api.ts`) — uklonjen endpoint i `nextBarcode()` metoda; frontend više ne poziva `barcodeNext`

## [11.09.2026] Kategorije i autori: CRUD moduli sa hijerarhijom i autorizacijom

### Added

- **Category model i migracija** (`app/Models/Category.php`, `database/migrations/2026_09_11_000001_create_categories_table.php`) — hijerarhijska struktura (`parent_id` self-FK sa `restrictOnDelete`), `fullName()` rekurzivna putanja i `hasAncestor()` za detekciju ciklusa; `cascadeOnDelete` na biblioteku
- **Author model i migracija** (`app/Models/Author.php`, `database/migrations/2026_09_11_000002_create_authors_table.php`) — `displayName()` formatira klasična imena u „Prezime, Ime" samo za prikaz; unique (`library_id`, `name`)
- **Categories/Authors CRUD API** (`app/Http/Controllers/CategoriesController.php`, `app/Http/Controllers/AuthorsController.php`, `app/Http/Requests/{Store,Update}{Category,Author}Request.php`, `app/Http/Requests/Concerns/ValidatesCategoryParent.php`, `app/Http/Resources/{Category,Author}Resource.php`, `routes/api.php`) — `index/store/update/destroy`, paginacija, pretraga, `library_id` scope i `all=1`; validacija roditelja (ista biblioteka + zabrana ciklusa); brisanje kategorije sa potkategorijama se odbija (422)
- **Policy** (`app/Policies/{Category,Author}Policy.php`, `app/Services/AuthorizationService.php`) — `viewAny/view/create/update/delete` za superadmina i bibliotečkog administratora; `categories` i `authors` dodati u globalne permisije
- **Factory i seeder** (`database/factories/{Category,Author}Factory.php`, `database/seeders/{Category,Author}Seeder.php`, `database/seeders/DatabaseSeeder.php`) — idempotentni razvojni podaci školskog fonda za biblioteku Akademija Filipovic
- **Admin frontend** (`frontend/src/pages/{categories,authors}/*`, `frontend/src/components/{categories,authors}/*`, `frontend/src/App.tsx`, `frontend/src/lib/api.ts`, `frontend/src/types.ts`) — tabele, mobilne liste, modalne forme i `CategorySelect` sa pretragom; rute `/categories` i `/authors`
- **Navigacija i i18n** (`frontend/src/components/layout/app-shell.tsx`, `frontend/src/i18n/locales/{en,sr-Cyrl,sr-Latn}.json`, `lang/{en,sr-Cyrl,sr-Latn}/validation.php`) — stavke menija, prevodi na tri jezika i validacione poruke (`category_has_children`, `category_parent_invalid`, `author_duplicate`)
- **Testovi** (`tests/Feature/Auth/CategoryCrudApiTest.php`, `tests/Feature/Auth/AuthorCrudApiTest.php`, `tests/Feature/Auth/LibraryAdminCategoryAuthorTest.php`) — CRUD, hijerarhija/ciklusi, unique po biblioteci, scope i autorizacija

### Changed

- **Filter biblioteke na tagovima** (`frontend/src/pages/tags/tags-page.tsx`) — uklonjen Select za ne-superadmin korisnike i poravnanje filtera (`sm:items-start`) usaglašeno sa ostalim stranicama

## [10.09.2026] Auth: prikaz/skrivanje lozinke na prijavi

### Changed

- **Login stranica** (`frontend/src/pages/auth/login-page.tsx`) — dodato dugme sa `Eye`/`EyeOff` ikonom unutar password polja koje prebacuje `type` između `password` i `text` (`showPassword` stanje); input dobija `pr-10` da ne preklapa ikonu
- **i18n** (`frontend/src/i18n/locales/{en,sr-Cyrl,sr-Latn}.json`) — dodati ključevi `auth.showPassword` i `auth.hidePassword` sa prevodima na tri jezika (uključujući `aria-label`)

## [09.09.2026] News modul: vesti sa rich-text editorom i javnim stranicama

### Added

- **News model i migracija** (`app/Models/News.php`, `database/migrations/2026_09_09_000001_create_news_table.php`) — `title`, `slug`, `body`, `date`, `image`; `image_url` pristupnik vraća root-relative URL sličice iz storage diska
- **News CRUD API** (`app/Http/Controllers/NewsController.php`, `app/Http/Requests/StoreNewsRequest.php`, `app/Http/Requests/UpdateNewsRequest.php`, `app/Http/Resources/NewsResource.php`) — `index/show/store/update/destroy` plus `POST /news/upload-image` (upload inline slika iz rich-text editora u `news` direktorijum)
- **NewsPolicy** (`app/Policies/NewsPolicy.php`, `app/Services/AuthorizationService.php`, `routes/api.php`) — autorizacija po `viewAny/create/view/update/delete`; `news` dodato u globalne permisije
- **NewsFactory i NewsSeeder** (`database/factories/NewsFactory.php`, `database/seeders/NewsSeeder.php`, `database/seeders/DatabaseSeeder.php`) — tri uvodne vesti (idempotentno po `slug`-u)
- **Javne stranice vesti** (`app/Http/Controllers/PublicNewsController.php`, `resources/views/public/news/index.blade.php`, `resources/views/public/news/show.blade.php`, `routes/web.php`) — listing `/novosti` i detalj `/novosti/{news:slug}`; detalj ima naslovnu sliku sa lightbox dijalogom (`<dialog>`) i „Још новости" sekciju
- **Admin frontend za vesti** (`frontend/src/pages/news/news-page.tsx`, `frontend/src/components/news/news-form-modal.tsx`, `frontend/src/components/ui/rich-text-editor.tsx`, `frontend/src/lib/api.ts`, `frontend/src/types.ts`) — tabela vesti, forma za kreiranje/izmenu i rich-text editor (TipTap + `@tiptap/extension-image`) sa upload-om slika kroz toolbar, paste i drag&drop
- **i18n** (`frontend/src/i18n/locales/{en,sr-Cyrl,sr-Latn}.json`) — prevodi za news modul na tri jezika
- **Testovi** (`tests/Feature/Auth/NewsCrudApiTest.php`, `tests/Feature/PublicNewsTest.php`) — CRUD autorizacija i javni listing/detalj

### Changed

- **Navigacija** (`resources/views/public/partials/nav.blade.php`, `resources/views/public/home.blade.php`) — link „Новости" i „Све новости ↗" vode na `news.index`; nav izdvojen u partial (home koristi `@include`), anchor vs route po `request()->routeIs('home')`
- **Javni layout** (`resources/views/public/{contact,libraries,project}.blade.php`, `resources/views/public/partials/footer.blade.php`) — usaglašeno korišćenje nav partial-a i dodati linkovi ka novostima
- **Stilovi vesti** (`resources/css/app.css`, `resources/js/app.ts`) — `news-detail-hero`/`news-detail-cover`/`.news-lightbox` stilovi, lightbox JS logika (otvaranje/zatvaranje dijaloga)
- **PRD** (`PRD_laravel_react_migracija.md`) — dokumentacija news modula

## [08.09.2026] Security: Cloudflare Turnstile zaštita kontakt forme

### Added

- **TurnstileService** (`app/Services/Security/TurnstileService.php`) — verifikacija tokena prema Cloudflare Turnstile `siteverify` endpointu (Managed mode); proverava `success`, `action` i dozvoljene `hostname`-e; HTTP greške i izuzeci se loguju i vraćaju `false` (fail-closed)
- **Turnstile widget na kontakt formi** (`resources/views/public/contact.blade.php`, `resources/views/layouts/public.blade.php`) — eksplicitno renderovanje (`render=explicit`), token se upisuje u skriveno polje `turnstile_token`; dugme „Пошаљите поруку" onemogućeno dok widget ne vrati token; skripta se učitava samo ako postoji `TURNSTILE_SITE_KEY`
- **Rate limiting** (`app/Providers/AppServiceProvider.php`, `routes/web.php`) — `throttle:contact` (5/min po IP) na `POST /kontakt`
- **Konfiguracija** (`config/services.php`, `.env.example`) — `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET`, `TURNSTILE_HOSTNAMES`, `services.turnstile.action/hostnames`
- **Testovi** (`tests/Unit/TurnstileServiceTest.php`, `tests/Feature/PublicContactTest.php`) — uspešna/odbijena verifikacija, provera action/hostname, HTTP greške i izuzeci; feature testovi sa mockovanim servisom

### Changed

- **PublicContactController** (`app/Http/Controllers/PublicContactController.php`) — verifikuje `turnstile_token` pre slanja; slanje kroz `mail.transactional_mailer` sa lokalizacijom (`locale(app()->getLocale())`); greške slanja se loguju i vraćaju kroz `contact_error` flash umesto izuzetka
- **Kontakt forma** (`resources/views/public/contact.blade.php`, `resources/css/app.css`, `resources/js/app.ts`) — poruke uspeha/greške prikazane u `<dialog>` modalu (`contact_sent`/`contact_error`) umesto inline poruke; stilovi modalnog prozora i `contact-turnstile`
- **Konfiguracija kontakta** (`config/contact.php`) — `recipient` podržava više primalaca (zarezom razdvojena lista iz `CONTACT_EMAIL`)

## [08.09.2026] Mail: Transakcioni mejlovi (nalog kreiran, reset lozinke) i queue worker

### Added

- **TransactionalMailService** (`app/Services/Mail/TransactionalMailService.php`) — slanje kroz `mail.transactional_mailer` uz `locale(app()->getLocale())`
- **UserMailService** (`app/Services/Mail/UserMailService.php`) — `sendPasswordReset()` i `sendAccountCreated()`; gradi reset/login URL preko `FrontendUrl`
- **AccountCreated mail** (`app/Mail/AccountCreated.php`, `resources/views/emails/account-created.blade.php`, `account-created-text.blade.php`) — šalje kredencijale (email + plaintext lozinka) i link za prijavu nakon kreiranja naloga
- **ResetPassword mail** (`app/Mail/ResetPassword.php`, `resources/views/emails/reset-password.blade.php`, `reset-password-text.blade.php`) — prilagođen reset mejl (umesto default Laravel notifikacije) sa expiration informacijom
- **Email layout** (`resources/views/emails/layout.blade.php`) — zajednički HTML šablon sa brand zaglavljem (embeded logo `public/img/ebiblioteka-logo.png`) i footerom
- **Lokalizacija mejlova** (`lang/{en,sr-Cyrl,sr-Latn}/emails.php`) — subjecti, pozdravi, labele i CTA tekstovi na tri jezika
- **Queue worker servis** (`docker-compose.yml`) — `ebiblioteka-queue` kontejner (`queue:work database --queue=emails,default`) za asinhrono slanje
- **Testovi** (`tests/Feature/Auth/AccountCreatedMailTest.php`, `tests/Feature/Auth/PasswordResetTest.php`) — kreiranje naloga šalje mejl sa kredencijalima; reset lozinke koristi prilagođeni `ResetPassword` mail

### Changed

- **User model** (`app/Models/User.php`) — prepisana `sendPasswordResetNotification()` da koristi `UserMailService`
- **UsersController::store** (`app/Http/Controllers/UsersController.php`) — čuva plaintext lozinku pre heširanja i šalje `AccountCreated` mejl
- **AppServiceProvider** (`app/Providers/AppServiceProvider.php`) — uklonjen `ResetPassword::createUrlUsing` (premešten u `UserMailService`)
- **ContactMessage mail** (`app/Mail/ContactMessage.php`, `resources/views/emails/contact-message.blade.php`, `contact-message-text.blade.php`) — postaje `ShouldQueue`, lokalizovan subject/sadržaj, koristi zajednički layout i tekstualnu verziju
- **config/mail.php** — dodati `transactional_mailer` (Postmark) i `marketing_mailer` (budući Mailgun), čitljivi iz `MAIL_TRANSACTIONAL_MAILER`/`MAIL_MARKETING_MAILER`
- **composer.json** — dodati `symfony/http-client` i `symfony/postmark-mailer`; `.env.example` i `phpunit.xml` ažurirani za nove mailere

## [08.09.2026] UI: Uklanjanje Teme 2 (reference tema)

### Removed

- **Reference tema** (`resources/views/themes/ref/`, `resources/css/reference.css`) — kompletan odvojeni vizuelni sistem Teme 2 (layout, nav, footer, home, project, libraries, contact)
- **PublicTheme** (`app/Support/PublicTheme.php`) i **PublicThemeMiddleware** (`app/Http/Middleware/PublicThemeMiddleware.php`) — mehanizam razrešavanja teme iz query parametra/cookija
- **Theme switcher** (`resources/views/public/partials/theme-switch.blade.php`) i njegovi stilovi u `resources/css/app.css`
- **public_theme konfiguracija** (`config/app.php`) i `PublicThemeReferenceTest` (`tests/Feature/PublicThemeReferenceTest.php`)

### Changed

- **Javni kontroleri** (`PublicHomeController`, `PublicProjectController`, `PublicLibraryController`, `PublicContactController`) — `PublicTheme::view()` zamenjen direktnim `view()`
- **bootstrap/app.php** — `PublicThemeMiddleware` uklonjen iz web middleware grupe
- **vite.config.js** — uklonjen `reference.css` iz build ulaza

## [08.09.2026] UI: Mobilne liste i brand (logo, header library switcher)

### Added

- **List primitiv** (`frontend/src/components/ui/list.tsx`) — `List`, `ListItem`, `ListItemHeader`, `ListItemTitle`, `ListItemMeta`, `ListItemField` za mobilne kartice
- **Mobilne liste** (`frontend/src/components/users/users-mobile-list.tsx`, `libraries/libraries-mobile-list.tsx`, `tags/tags-mobile-list.tsx`) — responsive prikaz redova kao kartica na malim ekranima (checkbox selekcija za korisnike, akcije po redu)
- **Logo** (`frontend/src/assets/ebiblioteka-logo.svg`, `public/img/ebiblioteka-logo.png`) — SVG/PNG brand logo
- **HeaderLibrarySwitcher** (`frontend/src/components/layout/library-switcher.tsx`) — Ajax pretraga/izbor aktivne biblioteke u header-u (samo superadmin); prazan izbor vraća na „sve biblioteke"

### Changed

- **Brand** (`frontend/src/components/brand.tsx`) — `BrandMark` koristi logo umesto `BookOpen` ikonice
- **App shell** (`frontend/src/components/layout/app-shell.tsx`) — `LocaleSwitcher` u header-u zamenjen `HeaderLibrarySwitcher`-om
- **LibrarySwitcher** (`frontend/src/components/layout/library-switcher.tsx`) — dashboard kartica „aktivna biblioteka" samo za ne-superadmina (superadmin vodi iz header-a)
- **useAuth** (`frontend/src/hooks/useAuth.tsx`) — promena aktivne biblioteke invalidira `users`/`tags`/`libraries` query cache
- **Stranice** (`users-page.tsx`, `libraries-page.tsx`, `tags-page.tsx`) — tabele sakrivene na malim ekranima u korist mobilnih listi; `tags-page` filter biblioteke preko `LibrarySelect` (superadmin) / selektovanih biblioteka (ostali)
- **user-detail-page** (`frontend/src/pages/users/user-detail-page.tsx`) — delete flow prebačen iz AlertDialoga u `UserMembershipModal` (mode `delete`)
- **Frontend build** (`frontend/dist/`) — regenerisani asseti

## [08.09.2026] Admin: bulk akcije nad izabranim korisnicima (članstvo i nalog)

### Added

- **Bulk membership rute** (`routes/api.php`, `app/Http/Controllers/UserMembershipsController.php`) — `POST /users/memberships/deactivate`, `POST /users/memberships/activate`, `DELETE /users/memberships`; rade nad aktivnom bibliotekom aktera (`ActiveLibraryService::resolve`), bez aktivne → 422 `active_library_required`
- **Bulk nalog rute** (`routes/api.php`, `app/Http/Controllers/UsersController.php`) — `POST /users/bulk/deactivate` (soft brisanje naloga) i `DELETE /users/bulk/force` (trajno brisanje); zaštita sopstvenog naloga (422), FK `RESTRICT` → rollback cele operacije + 422 `cannot_force_delete` (sve-ili-ništa)
- **Policy bulk abilities** (`app/Policies/UserPolicy.php`) — `bulkManageMemberships` (superadmin), `bulkRemoveMemberships` (superadmin + library_admin), `bulkDelete`, `bulkForceDelete` (superadmin)
- **Idempotentni toggle** — bulk deactivate preskače već deaktivirane, bulk activate preskače već aktivne; kada niko od izabranih nema odgovarajuće članstvo → 422 `memberships_none_eligible` (nova poruka u `lang/sr-Latn|sr-Cyrl|en`)
- **Frontend bulk modal** (`frontend/.../user-memberships-bulk-modal.tsx`) — potvrdni dijalog za 5 akcija (deactivate/activate/remove članstvo + deaktivacija/brisanje naloga) sa nazivom izabrane akcije, brojem izabranih, aktivnom bibliotekom (read-only) i opisom akcije; role-gating dugmadi u toolbaru izbora (`users-page.tsx`)
- **Testovi** (`tests/Feature/Auth/LibraryMembershipTest.php`, `UserCrudApiTest.php`) — toggle skip ponašanje, 422 bez aktivne/bez kvalifikovanih, dozvole po ulogama, bulk remove/soft/force, sam-sele, FK rollback

### Changed

- **API klijent** (`frontend/src/lib/api.ts`) — dodati bulk endpointi (`usersMemberships*`, `usersBulkDeactivate`, `usersBulkForce`)
- **i18n** (`frontend/src/i18n/locales/*.json`) — ključevi za bulk nalog akcije, poruke brojanja i aktivne biblioteke
- **Frontend build** (`frontend/dist/`) — regenerisani asseti

## [08.09.2026] Admin: uklanjanje članstva za admina biblioteke i opisi akcija u modalu

### Added

- **UserPolicy::removeMemberships** (`app/Policies/UserPolicy.php`) — nova ability: trajno uklanjanje članstava dozvoljeno superadminu ili `library_admin`-u koji deli biblioteku sa ciljnim korisnikom; `delete`/`forceDelete`/`manageMemberships` ostaju superadmin-only
- **Ruta** (`routes/api.php`) — `DELETE /users/{user}/libraries` prebačena na `can:removeMemberships,user` (deactivate/activate ostaju na `manageMemberships`)
- **`can.removeMemberships` u API-ju** (`app/Http/Resources/UserResource.php`) — dodat u `can` mapu; vraćena polja `deactivated_libraries` i `tags` koja su u WIP izmeni bila uklonjena
- **DB konvencija za brisanje naloga** (`README.md`) — buduće poslovne/istorijske relacije ka `users` (pozajmice, rezervacije, članarine, izdavanja) koriste `ON DELETE RESTRICT`; pivot tabele stanja (`library_user`, `tag_user`) ostaju CASCADE; soft brisanje naloga nije blokirano
- **Prepoznavanje FK povrede** (`app/Http/Controllers/UsersController.php`) — `forceDestroy` razlikuje FK `RESTRICT`/constraint povredu (PostgreSQL `23503`, MySQL `23000`/`1451`, SQLite `19`/`787`) i vraća 422 `cannot_force_delete`
- **Opisi akcija u membership modalu** (`frontend/.../user-membership-modal.tsx`, i18n sr-Cyrl/Latn/en) — objašnjenja šta rade uklanjanje članstva, deaktivacija naloga i brisanje celog naloga; admin biblioteke u modalu vidi samo „Ukloni članstvo"
- **Bulk dodela/uklanjanje tagova po aktivnoj biblioteci** (`app/Http/Controllers/UserTagsController.php`) — bulk `assign`/`remove` više ne primaju `library_id`; biblioteka se rešava iz aktivne biblioteke aktera (`ActiveLibraryService::resolve`), bez aktivne → 422 `active_library_required`
- **„Biblioteka" filter u pretrazi korisnika samo za superadmina** (`app/Http/Controllers/UsersController.php`) — ne-superadminu se `library_id` ignoriše; superadmin sa `library_id` ne sužava dodatno na aktivnu biblioteku (filter ima prednost)
- **Vidljivost opisa akcija po roli** (`frontend/.../user-membership-modal.tsx`) — pun blok „Šta se dešava?" vidi samo superadmin; admin biblioteke vidi samo opis uklanjanja članstva
- **Testovi** (`tests/Feature/Auth/LibraryMembershipTest.php`, `UserCrudApiTest.php`, `UsersApiTest.php`, `UserTagAssignmentTest.php`) — admin može ukloniti članstvo iz svoje biblioteke (204), ne može iz tuđe (422), ne može deactivate/activate (403), ne može soft/force obrisati nalog (403); edit čuva članstva u bibliotekama kojima admin ne upravlja; DB-level FK blokada force delete-a (422); library_admin filter ignoriše `library_id`; superadmin filter ima prednost nad aktivnom bibliotekom; bulk assign/remove koristi aktivnu biblioteku i traži je (422)

### Changed

- **UserMembershipsController::destroy** — za ne-superadmina svaki `library_ids` mora biti u bibliotekama kojima upravlja; inače 422 `library_not_managed`
- **UsersController::update** — ne-superadmin pri izmeni korisnika spaja skup biblioteka sa postojećim članstvima u bibliotekama kojima ne upravlja (zatvoren „bypass" kojim se članstvo indirektno uklanjalo iz tuđe biblioteke)
- **Frontend liste korisnika** (`users-page.tsx`) — ikonica za brisanje/uklanjanje (UserX) vidljiva i kada postoji samo `removeMemberships` (library admin); `Power` toggle ostaje superadmin
- **Bulk tag modal** (`frontend/.../user-tags-bulk-modal.tsx`) — uklonjen Select biblioteke; koristi aktivnu biblioteku (read-only), bez aktivne → poruka i onemogućeno dugme; payload bez `library_id`
- **Filter panel korisnika** (`frontend/.../user-filters-panel.tsx`) — polje „Biblioteka" prikazano samo superadminu; za admina se `library_id` čisti pre primene filtera
- **Frontend build** (`frontend/dist/`) — regenerisani asseti

## [04.09.2026] README i .env.example: projektni pregled i uklanjanje konkretnih vrednosti iz šablona

### Changed

- **README.md** (`README.md`) — zamenjen default Laravel sadržaj projektnim pregledom po PRD-u: opis novog projekta (rewrite Symfony 2 → Laravel API + React), ciljna arhitektura, tehnologije, role model, domeni/moduli, autentikacija, status implementacije i roadmap; linkovi ka `PRD_laravel_react_migracija.md`, `TUNNEL.md` i `CHANGELOG.md`
- **.env.example** (`.env.example`) — produkcijske vrednosti (`FRONTEND_URL_PUBLIC`, `SESSION_COOKIE_DOMAIN_PUBLIC`, `CONTACT_EMAIL`) zamenjene generičkim placeholderima uz komentare; konkretni domeni i email prebačeni u lokalni `.env`
- **Config contact** (`config/contact.php`) — uklonjen hardkodovani fallback `akademijafilipovic@gmail.com`; `recipient` se čita isključivo iz `env('CONTACT_EMAIL')`

### Added

- **Policy autorizacija** (`app/Policies/UserPolicy.php`, `LibraryPolicy.php`, `RegionPolicy.php`, `PlacePolicy.php`, `TagPolicy.php`) — zamenjena ad-hoc `Gate` pravila (`manage-users`, `manage-libraries`) Laravel policy-ima; rute koriste `can:` abilities (`viewAny`, `view`, `create`, `update`, `delete`, `restore`, `forceDelete`, `manageMemberships`)
- **AuthorizationService** (`app/Services/AuthorizationService.php`) — jedinstveni sloj koji prevodi policy rezultate u API oblike: `resourceCan()` (per-resource `can`), `collectionPermissions()` i `globalPermissions()` (za `/me` i sidebar)
- **InteractsWithResourceAbilities** (`app/Http/Resources/Concerns/InteractsWithResourceAbilities.php`) — ugrađuje `can` mapu u resurse (User, Library, Region, Place, Tag)
- **Tag CRUD** (`app/Http/Controllers/TagsController.php`, `app/Models/Tag.php`, `database/migrations/*_create_tags_table.php`, `*_create_tag_user_table.php`, `database/factories/TagFactory.php`, `app/Http/Resources/TagResource.php`) — model `Tag` sa `library_id`, jedinstveno ime po biblioteci, CRUD kontroler, `StoreTagRequest`/`UpdateTagRequest`
- **Dodela tagova korisnicima** (`app/Http/Controllers/UserTagsController.php`) — `sync` (po biblioteci, čuva tagove drugih biblioteka) i bulk `assign`/`remove` za više korisnika, uz validaciju pripadnosti taga/biblioteke i članstva
- **Profile API** (`app/Http/Controllers/ProfileController.php`, `UpdateProfileRequest.php`, `UpdatePasswordRequest.php`) — prikaz, izmena profila (bez mogućnosti promene `role`/`libraries`/`bar_code`), promena lozinke uz `current_password`
- **Izmena lozinke korisnika od strane superadmina** (`UpdateUserPasswordRequest.php`, `UsersController::updatePassword`) — bez `current_password`
- **Životni ciklus članstva** (`app/Services/LibraryMembershipService.php`, `app/Http/Controllers/UserMembershipsController.php`, `app/Models/LibraryUserPivot.php`, `database/migrations/*_add_deleted_at_to_library_user_table.php`) — deaktivacija (soft delete pivota), aktivacija (restore) i trajno uklanjanje članstva; `LibraryUserPivot` pivot sa `SoftDeletes` i prepisanim `delete()`
- **ActiveLibraryService** (`app/Services/ActiveLibraryService.php`) — serverski kontekst aktivne biblioteke u sesiji: izbor, fallback na jedinu biblioteku, scope korisnika po biblioteci; endpoint `/api/v1/auth/active-library`
- **UserFilters** (`app/Queries/UserFilters.php`) — kolonska pretraga korisnika (`email`, `username`, `first_name`, `last_name`, `bar_code`, `jmbg`, `city`, `role`, `library_id`) umesto catch-all `search`
- **SetSessionCookieDomain** (`app/Http/Middleware/SetSessionCookieDomain.php`, `config/session.php`, `.env.example`) — dinamiko postavljanje `session.domain` na `SESSION_COOKIE_DOMAIN_PUBLIC` za javne domene (deljenje kolačića između poddomena), localhost ostaje host-only
- **Blameable** (`app/Models/Concerns/Blameable.php`) — `created_by`/`updated_by` trait (Laravel ekvivalent Yii2 BlameableBehavior)
- **AuthorizesByCreator** (`app/Policies/Concerns/AuthorizesByCreator.php`) — ownership pattern za buduće modele sa `created_by`
- **Frontend stranice** (`frontend/src/pages/regions/regions-page.tsx`, `places/places-page.tsx`, `tags/tags-page.tsx`, `profile/profile-page.tsx`, `settings/settings-page.tsx`) — CRUD tabele za regione/mesta/tagove, profil korisnika i podešavanja (dark mode)
- **Form modali** (`frontend/src/components/regions/region-form-modal.tsx`, `places/place-form-modal.tsx`, `tags/tag-form-modal.tsx`, `profile/change-password-dialog.tsx`, `users/user-membership-modal.tsx`, `users/user-tag-modal.tsx`, `users/user-tags-bulk-modal.tsx`) — kreiranje/izmena i bulk dodela tagova, upravljanje članstvima
- **LibrarySwitcher i select** (`frontend/src/components/layout/library-switcher.tsx`, `components/libraries/library-select.tsx`, `components/tags/tag-select.tsx`) — izbor aktivne biblioteke i selectovi za biblioteke/tagove
- **DropdownMenu** (`frontend/src/components/ui/dropdown-menu.tsx`) — korisnički meni (profil, podešavanja, promena lozinke, odjava)
- **Testovi** (`tests/Feature/Auth/*`) — ActiveLibrary, LibraryAdminTags, LibraryMembership, ProfileApi, RegionPlaceCrudApi, TagCrudApi, UserTagAssignment; prošireni UserCrudApi/UsersApi (permissions, filteri, promena lozinke)

### Changed

- **Rute** (`routes/api.php`, `routes/auth.php`) — `manage-users`/`manage-libraries` zamenjene policy abilities; dodati profile, tagovi, članstva, active-library i restore biblioteke endpointi
- **`/me` odgovor** (`routes/auth.php`) — dodat `permissions`, `selectable_libraries` i `active_library`; `AppServiceProvider` bez inline `Gate` definicija
- **Nav baziran na permisijama** (`frontend/src/components/layout/app-shell.tsx`) — sidebar filtriran po `can(permission)` umesto po ulozi; dodate stavke regioni/mesta/tagovi; korisnički meni prebačen u DropdownMenu
- **useAuth** (`frontend/src/hooks/useAuth.tsx`) — `permissions`, `libraries`, `activeLibrary`, `can()` i `setActiveLibrary()`; `setUnauthorizedHandler` za 401
- **Tema** (`frontend/src/main.tsx`, `frontend/src/index.css`) — `next-themes` ThemeProvider (system/light/dark) sa `storageKey="ebib.theme"`
- **Javni view-ovi prevedeni na ćirilicu** (`resources/views/public/*`, `resources/css/app.css`) — home, project, contact, libraries, footer, nav; testovi `PublicContactTest`/`PublicHomeTest`/`PublicProjectTest` ažurirani
- **i18n** (`frontend/src/i18n/locales/*.json`) — ključevi za nav, profil, tagove, regione, mesta, članstva, podešavanja
- **Frontend build** (`frontend/dist/`) — regenerisani asseti

### Added

- **Users/Libraries CRUD API** (`app/Http/Controllers/UsersController.php`, `app/Http/Controllers/LibrariesController.php`, `routes/api.php`) — `show`/`update`/`destroy` endpointi za korisnike i biblioteke; soft delete korisnika (migracija `deleted_at` + `SoftDeletes` na `User`), biblioteka se deaktivira kroz postojeći `deleted` flag; zaštita od brisanja sopstvenog naloga
- **Request klase** (`app/Http/Requests/UpdateUserRequest.php`, `app/Http/Requests/UpdateLibraryRequest.php`) — validacija izmene uz ignorisanje sopstvenog `email`/`username`/`bar_code` i opcionu lozinku
- **UserResource** (`app/Http/Resources/UserResource.php`) — izložena profilska polja (`jmbg`, `address`, `city`, `post_code`)
- **Testovi** (`tests/Feature/Auth/UserCrudApiTest.php`) — prikaz, izmena, soft delete korisnika/biblioteke, samodelecija i pagination meta
- **Server-side paginacija** (`frontend/src/pages/users/users-page.tsx`, `frontend/src/pages/libraries/libraries-page.tsx`) — lista 10 po strani, sinhronizacija `page`/`q` kroz URL query parametre i shadcn `Pagination`
- **CRUD akcije u tabelama** — ikonice pogled/izmena/obriši po redu i AlertDialog potvrda za brisanje
- **Prikaz korisnika** (`frontend/src/pages/users/user-detail-page.tsx`) — ruta `/users/:id` sa karticom (avatar/inicijali, ime, uloga, bar-kod, biblioteke) i tabovima Podaci / Rezervacije / Pozajmice (samo Podaci su funkcionalni)
- **Prikaz biblioteke** (`frontend/src/pages/libraries/library-detail-page.tsx`) — read-only ruta `/libraries/:id`
- **Deljeni modali** (`frontend/src/components/users/user-form-modal.tsx`, `frontend/src/components/libraries/library-form-modal.tsx`) — kreiranje i izmena u istom dialogu
- **shadcn/ui komponente** (`frontend/src/components/ui/`) — `tabs`, `pagination`, `alert-dialog`, `avatar`, `table`, `checkbox`, `dialog`, `sonner`; uklonjen custom `modal`
- **PaginationBar** (`frontend/src/components/pagination-bar.tsx`) — numerisana kontrola i prikaz „Приказ X–Y од Z"
- **API klijent** (`frontend/src/lib/api.ts`) — `put`/`delete` metode i helperi `user(id)`/`library(id)`

### Changed

- **Store validacije premeštene u FormRequest** (`StoreUserRequest`, `StoreLibraryRequest`, `StorePlaceRequest`, `StoreContactRequest`) umesto inline `validate()` u kontrolerima (`UsersController`, `LibrariesController`, `PlacesController`, `PublicContactController`)
- **Libraries lista** — `index` vraća samo neobrisane biblioteke (`where('deleted', false)`)
- **Toast stil** (`frontend/src/App.tsx`, `frontend/src/components/ui/sonner.tsx`) — Toaster montiran preko `sonner` komponente sa theme tokenima; pozivi toast-a struktuirani (title + description)
- **Auth forme** — refaktor na shadcn komponente i RHF `onTouched` validaciju
- **Validation poruke** (`lang/{sr-Cyrl,sr-Latn,en}/validation.php`) — dodato `cannot_delete_self`
- **i18n** (`frontend/src/i18n/locales/*.json`) — ključevi za CRUD akcije, paginaciju, detail stranice i tabove (sr-Cyrl, sr-Latn, en)
- **`frontend/src/index.css`** — `tw-animate-css` i `@custom-variant dark`
- **Frontend build** (`frontend/dist/`) — regenerisani asseti

### Removed

- **Custom modal** (`frontend/src/components/ui/modal.tsx`) — zamenjen shadcn `dialog` komponentom
- **Inline validacija** u kontrolerima — premeštena u FormRequest klase

## [03.09.2026] Frontend: Link na početnu sajta sa guest auth stranica

### Changed

- **Auth layout** (`frontend/src/pages/auth/auth-layout.tsx`) — na `/login`, `/forgot-password` i `/reset-password` dodat link „Nazad na sajt" koji vodi na javnu početnu stranicu (`laravelBaseUrl()`)
- **Auth forme** (login, forgot, reset i admin modali) — `react-hook-form` prebačen na `mode: 'onTouched'` da se validacione greške čiste dok korisnik kuca (izbegava se prikaz zastarelih „required" poruka)

## [03.09.2026] Frontend: React dashboard shell, auth ekrani i i18n (ćirilica default)

### Added

- **Frontend stack** (`frontend/`) — Tailwind CSS v4, shadcn/ui komponente (button, input, label, card, badge, select, modal), React Router, TanStack Query, React Hook Form + Zod
- **Dizajn tokeni** (`frontend/src/index.css`) — shadcn look zadržan; blagi žuti akcenat (`#ffd968`) na sidebar/nav aktivnim stavkama i brand elementima; fontovi ne menjani
- **Auth ekrani** (`frontend/src/pages/auth/`) — `/login`, `/forgot-password`, `/reset-password` sa split layout-om (brand panel u ćirilici/latinici/engleskom), jezičkim menjačem i shadcn formama
- **Dashboard shell** (`frontend/src/components/layout/app-shell.tsx`) — sidebar (Početna, Users, Libraries prema ulozi), header sa jezičkim menjačem i odjavom; `/` dashboard početna sa praznim widget prostorom
- **Users/Libraries stranice** (`frontend/src/pages/users/`, `frontend/src/pages/libraries/`) — liste sa pretragom i forme za kreiranje korisnika (sa rolom, bibliotekama m2m, auto bar-kod) i biblioteka (region → mesto kaskada)
- **API klijent** (`frontend/src/lib/api.ts`) — fetch sa `credentials: include`, Sanctum CSRF flow, `X-Locale` header, tipizirane rute
- **i18n** (`frontend/src/i18n/`) — i18next, default `sr-Cyrl`, opcije `sr-Latn` i `en` (JSON prevodi), pamćenje izbora u localStorage

### Changed

- **Auth context** (`frontend/src/hooks/useAuth.tsx`) — stanje autentikacije iz `/api/v1/auth/me`; login/logout kroz TanStack Query
- **Javni portal** — uklonjen CTA „Kreiraj nalog" (nema javne registracije); ostaje „Prijava"
- **Frontend build** (`frontend/dist/`) — regenerisani asseti

## [03.09.2026] Backend: Role model (Postgres enum), Users/Libraries API i server i18n

### Added

- **Role enum** (`app/Enums/UserRole.php`) — `superadmin`, `library_admin`, `librarian`, `user` sa `EnumToArray` trait-om (`toArray`, `toArrayWithValue`, lokalizovan `getLabel`) i mapiranjem iz Symfony/FOS legacy-ja
- **Migrations** — `user_role` native Postgres enum tip, profilska polja na `users` (username, first/last name, jmbg, address, city, post_code, bar_code), tabele `regions`, `places`, `libraries`, pivot `library_user` (m2m korisnik–biblioteka)
- **Modeli** — `Region`, `Place`, `Library` + relacije; `User` sa role cast-om, `libraries()`, `displayName()`
- **Users/Libraries API** (`app/Http/Controllers/`) — liste i kreiranje korisnika (bar-kod auto-generisan kroz API), biblioteka, regija i mesta; `/api/v1/roles` i `/roles/assignable`; Gate za superadmin upravljanje
- **UserResource** — `/api/v1/auth/me` vraća korisnika sa rolom
- **Superadmin seed** (`app/Console/Commands/EnsureSuperAdmin.php`) — `admin@ebiblioteka.rs`
- **Početne regije/mesta** (`database/seeders/LocationSeeder.php`)
- **Server i18n** — `SetLocale` middleware (`X-Locale`), `lang/{sr-Cyrl,sr-Latn,en}` fajlovi (auth, passwords, roles, validation); reset email link vodi na React `/reset-password`
- **Testovi** (`tests/Feature/Auth/UsersApiTest.php`) — role pristup, kreiranje korisnika/biblioteke, lokalizovane role labele, bar-kod

### Removed

- **Javna registracija** — `POST /api/v1/auth/register`, `RegisteredUserController`, `RegistrationTest`

## [02.09.2026] Frontend: React environment konfiguracija i Vite host podešavanja

### Added

- **Environment helper** (`frontend/src/lib/environment.ts`) — `laravelBaseUrl()` koji bira Laravel origin na osnovu hostname-a ili `VITE_LARAVEL_URL` override-a
- **Tunnel dokumentacija** (`TUNNEL.md`) — vodič za Cloudflare named tunnel deljenje lokalnog stack-a (Laravel na `demo.ebiblioteka.rs`, React na `dashboard.ebiblioteka.rs`)

### Changed

- **React aplikacija** (`frontend/src/App.tsx`) — „Nazad na početnu stranicu" link koristi `laravelBaseUrl()`
- **React stil** (`frontend/src/styles.css`) — DM Sans umesto monospace u kicker etiketi
- **Vite dev server** (`frontend/vite.config.ts`) — `host: 0.0.0.0` i dozvoljeni hostovi za tunnel (dashboard.ebiblioteka.rs, trycloudflare.com)
- **Frontend build** (`frontend/dist/`) — regenerisani JS/CSS asseti (`index-jrFFmw56.js`, `index-BqoD0GO7.css`) sa ažuriranim reference-ama u `index.html`

## [02.09.2026] Contact: Javna kontakt forma sa email notifikacijom

### Added

- **Kontakt strana** (`resources/views/public/contact.blade.php`) — javna kontakt forma sa hero sekcijom, info karticom Akademije Filipović i formom (ime, email, organizacija, poruka)
- **Email poruka** (`app/Mail/ContactMessage.php`, `resources/views/emails/contact-message.blade.php`) — mailable sa subject-om „Nova poruka sa eBiblioteka kontakt forme" i replyTo postavljenim na pošiljaoca
- **Kontakt konfiguracija** (`config/contact.php`) — primalac iz `CONTACT_EMAIL` env var
- **Testovi** (`tests/Feature/PublicContactTest.php`) — provera renderovanja stranice i slanja email poruke

### Changed

- **PublicContactController** (`app/Http/Controllers/PublicContactController.php`) — `create` prikazuje formu kroz `PublicTheme::view()`, `store` validira i šalje poruku na konfigurisanu adresu uz redirect sa `contact_sent` flash porukom

## [02.09.2026] UI: Tema 2 (reference) sa theme switcher-om i ćiriličnim sadržajem

### Added

- **Theme switcher** (`resources/views/public/partials/theme-switch.blade.php`) — lat/cyr toggle za prebacivanje između Teme 1 (classic) i Teme 2 (reference)
- **Reference tema** (`resources/css/reference.css`, `resources/views/themes/ref/`) — potpuno odvojen vizuelni sistem i Blade view-ovi Teme 2 (layout, nav, footer, home, project, libraries, contact) preuzeti sa prototipa
- **PublicTheme support** (`app/Support/PublicTheme.php`) — razrešavanje aktivne teme iz query parametra, cookija (`public_theme`) i konfiguracije
- **Cyrillic transliteracija** (`app/Support/Text.php`) — `Text::cyr()` za prevođenje latiničnih podataka u ćirilicu u referentnoj temi
- **LibraryCatalog support** (`app/Support/LibraryCatalog.php`) — izdvojen statički katalog biblioteka sa kategorijama i knjigama
- **Testovi Teme 2** (`tests/Feature/PublicThemeReferenceTest.php`) — provera ćiriličnog prikaza i linkova na home, catalog, library i book stranama sa `?theme=ref`

### Changed

- **PublicThemeMiddleware** (`app/Http/Middleware/PublicThemeMiddleware.php`) — persistor teme u cookie na osnovu `theme` query parametra; registrovan na web grupu u `bootstrap/app.php`
- **Javni kontroleri** (`PublicHomeController.php`, `PublicProjectController.php`, `PublicLibraryController.php`) — vraćaju view preko `PublicTheme::view()` i koriste `LibraryCatalog`
- **Nav/footer** (`resources/views/public/partials/nav.blade.php`, `footer.blade.php`, `home.blade.php`) — integrisan theme switcher, SVG logo, dinamički frontend linkovi i active stanje navigacije
- **Classic CSS** (`resources/css/app.css`) — stilovi theme switcher-a, vidljivost na mobilnom (≤620px), DM Sans umesto DM Mono
- **Vite ulaz** (`vite.config.js`) — dodat `resources/css/reference.css` u build ulaz

## [02.09.2026] Auth: Migracija auth ruta na /api/v1/auth sa Sanctum session autentikacijom

### Added

- **Frontend URL helper** (`app/Support/FrontendUrl.php`) — novi helper koji bira lokalni (`http://localhost:3001`) ili javni (`https://dashboard.ebiblioteka.rs`) frontend origin na osnovu request host-a
- **Current-user ruta** (`routes/auth.php`) — dodata `GET /api/v1/auth/me` koja vraća autentikovanog korisnika
- **Konfiguracija okruženja** (`.env.example`) — dodate `FRONTEND_URL`, `FRONTEND_URL_PUBLIC` i `SANCTUM_STATEFUL_DOMAINS` (localhost, 127.0.0.1, react-frontend)

### Changed

- **Auth API migracija** (`routes/auth.php`, `routes/api.php`, `routes/web.php`) — sve auth rute (register, login, logout, forgot-password, reset-password, email-verification, verify-email) premeštene iz web grupe u `routes/api.php` pod `v1/auth` prefiksom; `require routes/auth.php` uklonjen iz `routes/web.php`
- **Sanctum middleware** (`bootstrap/app.php`) — omogućen `EnsureFrontendRequestsAreStateful` na api grupi i `trustProxies` za proxy podešavanje
- **CORS** (`config/cors.php`) — dozvoljeni frontend origini iz `FRONTEND_URL` i `FRONTEND_URL_PUBLIC`
- **Email verifikacija** (`app/Http/Controllers/Auth/VerifyEmailController.php`) — redirect posle verifikacije koristi `FrontendUrl::url()` umesto fiksnog konfiga
- **Auth testovi** (`tests/Feature/Auth/`) — ažurirani na nove `/api/v1/auth` rute sa `Origin`/`Accept` headerima (Sanctum stateful zahtev)

### Added

- **PRD dokumentacija** (`PRD_laravel_react_migracija.md`) — dodata sekcija 3.6 „Autentikacija: Laravel Sanctum session-based (cookie auth)" sa flow-om, React i Laravel zahtevima i CORS smernicama

## [31.08.2026] Initial Laravel + React project setup with Docker

### Added

- **Project documentation** (`PRD_laravel_react_migracija.md`, `PRD_laravel_react_migracija.html`) — PRD for Laravel + React migration
- **Docker infrastructure** (`docker-compose.yml`, `php/Dockerfile`, `nginx/Dockerfile`, `nginx/default.conf`, `frontend/Dockerfile`, `frontend/.dockerignore`) — complete Docker Compose stack for PHP-FPM, Nginx, PostgreSQL, Redis
- **Laravel application skeleton** (`config/app.php`, `routes/web.php`, `app/Http/Controllers/`) — PublicHomeController, PublicLibraryController, PublicProjectController
- **Frontend React application** (`frontend/`, `vite.config.js`, `resources/js/app.ts`, `resources/js/bootstrap.ts`) — Vite + React + TypeScript setup with DM Sans font
- **Public views** (`resources/views/`) — home, libraries (index, show, book, category), project, layouts, partials (nav, footer)
- **Styling** (`resources/css/app.css`, `frontend/src/styles.css`) — global styles with DM Sans typography, removed DM Mono
- **Database structure** (`ebiblioteka_bib_structure_dump.sql`) — initial database schema dump
- **Testing** (`tests/Feature/`) — PublicHomeTest, PublicProjectTest
- **Postman collections** (`postman/`) — API environment and collection for testing
- **Frontend build assets** (`frontend/dist/`, `public/favicon.svg`) — compiled Vite assets
- **Dependencies** (`package.json`, `package-lock.json`, `frontend/package.json`, `frontend/package-lock.json`) — npm and Composer dependencies

### Changed

- **Config** (`config/app.php`) — updated application configuration
- **Routes** (`routes/web.php`) — added public routes for home, libraries, projects

### Removed

- **DM Mono font** — replaced with DM Sans across all stylesheets
