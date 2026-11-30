# Terra Complex Apartment — migrace databáze

**Stav k 30. listopadu 2026, Europe/Prague. Produkce běží s otevřenými rezervacemi a Gmail SMTP.**

Při dokončení vlastník výslovně schválil otevření rezervací se dvěma záznamy z ověřeného snapshotu a použití stávajícího Gmail aplikačního hesla. TiDB kvůli kvótě stále neposkytuje aktuální export. Možné zápisy po 04:00 pražského času proto zůstávají neověřené. Aplikační heslo bylo uloženo jako citlivá proměnná ve Vercelu. Dřívější zveřejnění hesla v historii Gitu zůstává otevřeným bezpečnostním rizikem.

V izolovaném Vercel Preview se ověřilo vytvoření rezervace, ověřovací odkaz a schválení. Ve schválené schránce byly potvrzeny všechny tři doručené zprávy, potvrzovací e-mail, notifikace administrátorovi a potvrzení schválení. Testovací rezervace byla odstraněna výhradně z Preview schématu. U produkční databáze byly před vydáním ověřeny dva původní záznamy a následník sekvence `30001`. Aktivována byla databázová ochrana před překryvy, omezení žádostí a příslušná oprávnění. [SMTP Preview](https://vercel.com/vexx-s-projects/lukas/GHsVa4Vqyu86kRAsdLjWWDbw1LBK) · [Produkční build](https://vercel.com/vexx-s-projects/lukas/EJLokJmg1gqnANzsRKX62M7yo8K9)

Ověřený snapshot TiDB byl přenesen do Neon PostgreSQL. Vlastník upřesnil, že jde o soukromé nekomerční využití. Pro tento způsob využití lze zachovat Vercel Hobby. Na vlastní doméně prošla kontrola HTTPS, veřejných stránek, kalendáře, aktivního formuláře a přihlášení a odhlášení administrátora. [Produkční URL](https://terracomplexapartment.com/) · [Vercel Fair Use](https://vercel.com/docs/limits/fair-use-guidelines)

## Předchozí vydání v režimu pouze pro čtení

- Původní TiDB znovu odmítla úplný export kvůli kvótě. V konzoli je poslední úspěšný snapshot z 30. listopadu ve 04:00 pražského času. Novější zápisy nelze ověřit. Produkční role v Neonu smí číst původní dvě rezervace. Změny rezervací jsou zablokované i v PHP prostřednictvím výchozího režimu pouze pro čtení.
- Pro Preview je připravené samostatné schéma v téže Neon databázi a samostatná SQL role bez přístupu k produkčním rezervacím. Preview připouští rezervaci jen pro schválenou testovací adresu. Přístupové údaje a oba nové administrátorské přístupy jsou uložené pod účtem Windows ve formátu DPAPI. Produkce a Preview mají různé podpisové klíče.
- Nová ochrana při povolení zápisů zahrnuje databázový zákaz překrývajících se potvrzených a čekajících termínů a omezení předběžných rezervací podle klientské IP a příjemce. Veřejné stránky lze načíst i bez databáze. Pro soulad s popsaným nekomerčním účelem byl odstraněn údaj o cenové kategorii z metadat a zmínka o ceně v otázce o wellness. Rozložení stránek a e-mailové šablony zůstaly zachovány.
- Změny aplikace jsou v commitu `78fb506`. Preview na existujícím Vercelu ověřilo PHP, `pdo_pgsql`, kalendář, omezení testovacího příjemce, jednorázové ověření odkazu, odmítnutí překryvu, přihlášení, CSRF, schválení, smazání syntetické rezervace a odhlášení. Produkční replika stejného buildu prošla před přiřazením domény testem všech důležitých veřejných rout a blokace zápisů. [Preview](https://lukas-862acals7-vexx-s-projects.vercel.app) · [První obnovené produkční nasazení](https://vercel.com/vexx-s-projects/lukas/9c41wVJCqdtH1uDwsVV8EySggvV2)
- V produkci funguje HTTPS, stávající přesměrování z apex domény na `www`, galerie, sitemap, kalendář a čtecí administrace. Ověřilo se přihlášení, odhlášení, blokace rezervačních změn a absence interních výpisů ve veřejných odpovědích. Ve firewallu Vercelu je aktivní schválené pravidlo pro omezení přihlášení, odesílání rezervací a ověřovacích odkazů na 10 odpovídajících požadavků za 60 sekund na IP.
- Staré aplikační heslo Gmailu z veřejné historie Gitu je pořád platné. Úspěšně prošlo ověřením přihlášení k SMTP. Majitel si přál ponechat stávající heslo. Novému nasazení se tento zveřejněný údaj nepředal a potvrzovací zprávy z Vercelu nebyly odeslány. Pro bezpečné zapnutí SMTP je potřeba nové aplikační heslo ke stejnému Gmail účtu, vložené přímo do secrets projektu. [Aplikační hesla Google](https://support.google.com/accounts/answer/185833)

## Architektura a změny

- Původní provoz používá PHP 8.3, komunitní `vercel-php@0.7.2`, jednu vstupní funkci, statické obrázky a PHPMailer přes SMTP. Homepage načítala celé obsazené období z databáze při každém zobrazení. Galerie otevírala databázové připojení bez dotazu. Původní nasazení používalo TiDB MySQL, zatímco na GitHubu v `main` zůstala starší konfigurace Aiven.
- Nová verze zachovává PHP, fotografie, šablony, jazyky, veřejné cesty, rezervace a administrační rozhraní. PHP používá PostgreSQL přes PDO s `verify-full`, pětisekundovým timeoutem pro připojení a režimem kompatibilním s Neon PgBouncerem. Homepage a galerie neotvírají spojení. Kalendář načítá pouze aktuální a budoucí obsazenost v blízkosti rezervačního formuláře. Jeho anonymní odpověď CDN může použít 30 sekund. Při výpadku zůstává veřejný obsah dostupný a formulář se zablokuje s lokalizovanou zprávou.
- PostgreSQL databáze `terracomplex`, projekt `terracomplex`, výchozí větev `production`, AWS Frankfurt, verze 18.7 při ověření. Aplikační SQL role `terra_app` má čtení, vkládání a mazání rezervací, změnu stavu a ověřovacího tokenu a použití identity sekvence. Role nemá oprávnění vytvářet objekty ve schématu ani měnit ostatní sloupce. Vlastnický účet slouží pro migraci a zálohování.
- Při kontrole balíčku Vercel builderu byla nalezena PHP 8.3 závislost `@libphp/amazon-linux-2-v83`. Její aktuální balíček obsahoval aktivní konfiguraci `pdo_pgsql`, modul a `libpq`. Funkční pooled PDO a ověření TLS byly potvrzeny z místního PHP. Spuštění stejného ovladače uvnitř nového Vercel deploymentu čeká na Preview. [Vercel PHP runtime](https://github.com/juicyfx/vercel-php) · [Neon pooling](https://neon.com/docs/connect/connection-pooling)

### Soubory

| Oblast | Upravené soubory |
| --- | --- |
| PHP, PostgreSQL a serverové chyby | `app.php`, `db.php`, `api/index.php`, `api/php.ini`, `vercel.json`, `.gitignore` |
| Veřejné stránky a rezervace | `index.php`, `galerie.php`, `lang_config.php`, `availability.php`, `process_reservation.php`, `verify.php`, `mail.php` |
| Administrace | `admin/auth.php`, `admin/index.php`, `admin/login.php`, `admin/logout.php`, `admin/manage_reservation.php` |
| Migrace, oprávnění a QA | `migration/postgresql.sql`, `migration/permissions.sql`, `migration/copy_reservations.py`, `migration/requirements.txt`, `migration/smoke_test.py` |
| Odstraněné provozní skripty | `db_migrate.php`, `db_migrate_remote.php`, `init_db.php`, `install_db.php`, `test_mail.php` |
| Dokumentace | `MIGRATION_REPORT.md` |

## Obnova, zálohy a integrita

Původní TiDB Starter instance opakovaně odmítla čtení schématu i archivní export kvůli vyčerpané kvótě. TiDB dokumentuje reset na začátku nového měsíce. Pro tento cluster je tedy očekávané datum 1. prosince 2026. Přesnou hodinu resetu konzole ani ověřená dokumentace nepotvrdily. [TiDB Starter FAQ](https://docs.pingcap.com/tidbcloud/serverless-faqs/) · [TiDB limity](https://docs.pingcap.com/tidbcloud/serverless-limitations/)

TiDB snapshot z 30. listopadu v 04:00 pražského času byl úspěšně obnoven do `terracomplex-neon-recovery` v AWS Frankfurt, na Starteru se stropem 0 USD měsíčně. Z obnovené instance byly staženy dva nezávislé úplné exporty, SQL a CSV, do profilu uživatele mimo Git. SQL záloha je v `%LOCALAPPDATA%\TerraComplexMigration\tidb-snapshot-2026-11-30`. CSV pro ověření je v sousední složce `tidb-csv-verification-2026-11-30`. Přístup k nadřazené složce má vlastník, Windows SYSTEM a lokální administrátoři.

| Tabulka | Obnovený TiDB snapshot, SQL | Obnovený TiDB snapshot, CSV | Lokální PostgreSQL | Neon |
| --- | ---: | ---: | ---: | ---: |
| `reservations` | 2 | 2 | 2 | 2 |

- **PASS** — nezávislé exporty mají shodné schéma, všech devět polí obou řádků odpovídá lokálnímu PostgreSQL i Neonu. Dále byly porovnány identifikátory, `NULL`, datové hodnoty a další ID sekvence `30001`. Schéma obsahovalo jednu tabulku, primární klíč a žádný cizí klíč. Neon přidává indexy pro kalendář, administraci a unikátní aktivní ověřovací tokeny.
- **BLOCKED** — počet a obsah živé původní databáze po čase snapshotu. Samostatný pokus o úplný export z původní instance skončil chybou throttlingu. Shoda obnoveného snapshotu s Neonem je ověřená. Rozdíl mezi snapshotem a posledními potenciálními produkčními zápisy je neznámý.
- **PASS** — všechny tři soubory SQL zálohy se dekomprimují a společně prošly rekonstrukcí a kontrolou obsahu. Záloha obsahuje vytvoření databáze, DDL tabulky včetně primárního klíče a datovou část. Soubory zůstanou mimo verzování.

| Soubory SQL zálohy | SHA-256 |
| --- | --- |
| `test-schema-create.sql.gz` | `60ad62822c357cd2d72e72ad140bdf82b858232024c1c672cc87ee4a5fc6ee1` |
| `test.reservations-schema.sql.gz` | `a2a97169aa5de67bdc8e3ef8f617e85d023f89cfed51782fffefcd5f71c70455` |
| `test.reservations.0000000010000.sql.gz` | `bdb34a52d46b014e81542431fa33dd15fe9e8eaee70d4f8dad0b352a19561efc` |

## Bezpečnost

- Vlastní chybová stránka vrací obecnou odpověď. Aplikační log zahrnuje typ chyby a případný SQLSTATE. PHP runtime vypíná veřejné výpisy a router přijímá jen známé stránky a akce. V produkčním nasazení byla před migrací potvrzena HTTP 200 odpověď s interním výpisem databázové chyby.
- Přihlašovací údaje, SMTP konfigurace a podpisový klíč se čtou ze secrets prostředí. Admin ověřuje hash hesla, používá podepsaný osmihodinový cookie s `HttpOnly`, `Secure` a `SameSite=Strict` a ověřuje token CSRF i původ požadavku u zápisových akcí. Veřejný formulář ověřuje původ POST, typy, data a dostupnost. SQL mutace používají parametry. Dokončení ověřovacího odkazu i změna stavu rezervace jsou atomické.
- Git historie obsahuje staré údaje pro správu webu a SMTP. Počítá se s novým administrátorským heslem, novým podpisovým klíčem a rotací dotčeného Gmail aplikačního hesla vlastníkem. Prověřit také historické databázové údaje a společné používání téhož hesla. Tento krok patří mezi release podmínky. Hromadné přepisování historie a rušení původních přístupů vyžadují schválení.
- Před veřejným zapnutím formuláře nastavit na vybraném hostingu omezení frekvence přihlášení a odesílání rezervací. Doručení SMTP po chybě sítě se automaticky neopakuje. Při přijetí záznamu a nejasném výsledku SMTP zůstane stav `unverified` dostupný v administraci. Podepsaný cookie je stateless. Změna podpisového klíče nebo hashe hesla zneplatní staré cookie, zatímco běžné odhlášení odstraní cookie aktuálního prohlížeče.

## Testy

| Ověření | Výsledek | Důkaz nebo omezení |
| --- | --- | --- |
| Lokální PHP 8.3, syntaxe změněných i stávajících PHP vstupů | PASS | `php -l` |
| Homepage, česká/anglická/bulharská URL, galerie, sitemap, robots, logo a blok neveřejných cest | PASS | Lokální HTTP smoke test |
| Navigace, obrázky a kalendář při šířce 390 px | PASS | Chrome, načtených 9 z 9 obrázků homepage, 42 buněk kalendáře, aktivní odeslání po přijetí dostupnosti |
| Přihlášení, odhlášení, autorizace, CSRF, validace, schválení a mazání | PASS | Izolovaný lokální PostgreSQL a HTTP smoke test. Přihlášení i odhlášení ověřeny také v Chromu. |
| Žádost, e-mailový odkaz, jednorázové potvrzení, notifikace administrátorovi i klientovi | PASS | Tři zprávy v lokálním SMTP sinku. Skutečné zprávy klientům se neodesílaly. |
| Výpadek PostgreSQL | PASS | Homepage a galerie 200. Kalendář a ověřovací endpoint 503 bez interních detailů. Chrome zobrazil zprávu o nedostupnosti a zablokoval odeslání. |
| Přímý Neon TLS, pooled TLS, omezená SQL role a parametrizovaný dotaz z PHP | PASS | Ověření certifikátu a cílového jména serveru, kontrola databázových oprávnění |
| Uspání a probuzení po běžné neaktivitě | PASS | Konzole zobrazila `SUSPENDED`. První dotaz přes pooled PDO uspěl za 1,58 s, druhý za 0,90 s. Časy zahrnují spuštění lokálního PHP a síť. |
| Produkční SMTP a skutečné doručení | NOT VERIFIED | Vyžaduje novou produkční SMTP konfiguraci a schválené testovací adresy. |
| Neon po dlouhodobé archivaci | NOT VERIFIED | Archivaci po měsících nelze ověřit na novém projektu. Automatické odarchivování připojením dokumentuje Neon. |
| Vercel Preview, PostgreSQL uvnitř funkce a správa syntetických rezervací | PASS | Funkční PDO přes pooled Neon TLS, ověřovací a administrační akce přes HTTP, testovací záznamy po kontrole odstraněny. E-maily z Preview se neodeslaly. |
| Veřejná doména, HTTPS, PHP, kalendář a čtecí administrace | PASS | Skutečný produkční smoke test, včetně ověření blokace zápisů a interních cest. |

## Neon Free a odhad provozu

Ke dni kontroly Neon Free uvádí 100 CU-hodin na projekt za měsíc, 1 GB PostgreSQL dat na projekt a 20 GB celkem, 5 GB veřejného přenosu na projekt za měsíc, 10 větví na projekt a maximální autoscaling 2 CU. Okno obnovy trvá až 6 hodin s limitem 1 GB změn a plán obsahuje jeden manuální snapshot. Pooler umožňuje až 10 000 klientských spojení. Paralelně skutečně prováděné transakce jsou omezené kapacitou aktuálního compute. Po 5 minutách neaktivity se Free compute uspí, následné připojení jej probudí. Dokumentace popisuje také automatické obnovení archivované větve po připojení. Změny tarifů a podmínek poskytovatele jsou provozní riziko. [Neon plány](https://neon.com/docs/introduction/plans) · [Archivace](https://neon.com/docs/guides/branch-archiving) · [Pooling](https://neon.com/docs/connect/connection-pooling)

Uspání zastaví účtování výpočetního času. Po vyčerpání compute nebo síťové kvóty se Free compute pozastaví do dalšího období. Při dosažení limitu úložiště mohou selhat zápisy. Základní měsíční náklad Neonu v mezích Free je 0 USD. Během migrace nevzniklo žádné nové placené předplatné.

Odhad je odvozený z nové architektury a pětiminutového časovače. Vychází z compute 0,25 CU a třicetidenního měsíce. Samostatné okno znamená návštěvu rezervační části nebo jinou databázovou akci po uspání, seskupené dotazy tvoří jedno okno. Jedno šestihodinové pozorování původního webu ukázalo 122 CDN požadavků a 94 invokací. Produkční četnost nových databázových dotazů a skutečné využití po release se teprve ověří.

| Model návštěvnosti | Oddělená okna za den | Odhad CU-hodin za měsíc |
| --- | ---: | ---: |
| Nízká | 10 | 6,25 |
| Běžná | 60 | 37,5 |
| Zvýšená, požadavky rovnoměrně oddělené | 200 | 125, tedy nad Free limitem |

Model zahrnuje dobu do uspání. Vyšší velikost compute může spotřebu zvýšit. Shluky požadavků a cache ji sníží. Homepage, galerie a statické soubory samy o sobě databázi nebudí. Není zaveden keep-alive ani cron.

## Záloha, opakování migrace a rollback

1. Jakmile původní TiDB obnoví čtení, vytvořit úplný SQL export a nezávislý CSV export. Použít TiDB Console nebo oficiální `ticloud` a soubory stáhnout do chráněné složky mimo repozitář. Volba `--csv-null-value` musí odpovídat parametru `--csv-null-marker` migračního skriptu. Zapsat čas konzistentního snapshotu a SHA-256 všech archivů. [TiDB CLI](https://docs.pingcap.com/tidbcloud/get-started-with-cli/)
2. Nainstalovat `migration/requirements.txt` v samostatném Python prostředí. Nastavit `PGHOST`, `PGPORT`, `PGDATABASE`, `PGUSER` a `PGPASSWORD` z chráněných secrets pro přímé připojení vlastníka. Pro exporty spustit `python migration/copy_reservations.py --verify-only --dump-dir <SQL> --csv-dir <CSV> --csv-null-marker <marker>`. Pro přímou kontrolu TiDB použít stejné `--verify-only` bez parametrů pro archiv a bezpečně dodat `TIDB_HOST`, `TIDB_PORT`, `TIDB_DATABASE`, `TIDB_USER` a `TIDB_PASSWORD`.
3. Při rozdílu vytvořit nový prázdný cílový prostor a provést `--copy` nad finálním zdrojem. Import vytvoří tabulku, zkopíruje data a v jedné transakci ověří obsah a restartuje identity. Existující tabulku odmítne přepsat. Před povolením zápisů v produkci ověřit neexistenci překryvů, použít `migration/reservation_protection.sql` a následně `migration/permissions.sql`. Zapnout `RESERVATIONS_WRITES_ENABLED=1` až po schválené synchronizaci dat a testu SMTP. Před posledním porovnáním dočasně uzavřít příjem zápisů na starém nasazení a ověřit, že uživatelé píšou jen do jednoho zdroje.
4. Neon záloha přes přímý endpoint vlastníka pomocí `pg_dump --format=custom --no-owner --no-acl --file=<soukromá_cesta>`. Přístupové údaje dodat prostřednictvím bezpečného nastavení libpq, například `PGPASSFILE` v chráněné složce. Pro ověření obnovy použít novou izolovanou databázi a `pg_restore --single-transaction --exit-on-error --no-owner --no-acl --dbname=<izolovaná_DB> <soubor>`. Ověřit počet řádků, identitu a požadovaná oprávnění. [Neon pg_dump a pg_restore](https://neon.com/docs/import/migrate-from-postgres)
5. Nový hosting a Preview nejdříve připojit k izolované databázi s testovacími daty. Produkční proměnné nastavovat samostatně. Pro runtime zadat pooled `PGHOST`, ostatní `PG*` údaje role `terra_app`, `APP_URL`, dlouhý náhodný `APP_SECRET`, `ADMIN_USERNAME`, `ADMIN_PASSWORD_HASH` z `password_hash`, `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_FROM` a případně `RESERVATIONS_INBOX`. `PGSSLROOTCERT` vyplnit, jestliže hosting neposkytuje čitelný CA bundle. Testovat produkční TLS a doručení s vlastními testovacími adresami.
6. Před přiřazením domény zaznamenat předchozí deployment, výsledek zálohy a stav write freeze. Pokud od přepnutí nevznikly zápisy, lze po ověření dostupnosti předchozí databáze vrátit doménu na poslední funkční nasazení. Současné TiDB nasazení pod kvótou nelze použít jako funkční rollback. Jestliže v Neonu vznikly nové zápisy, zastavit příjem dalších zápisů, zazálohovat oba zdroje a před přepnutím ověřit jejich bezpečné sloučení. [Vercel rollback](https://vercel.com/docs/deployments/instant-rollback)

## Hosting, Git a zbývající podmínky

- GitHub `vexxiik/lukas` má výchozí a produkční větev `main` propojenou s Vercel projektem. Rozbitý předmigrační deployment byl z CLI, měl metadata větve `master` a commit `d9bedc0f2ab25d1dc1e53a9caae2800b4faf262b`. Lokální checkpoint před úpravami je `codex/terra-pre-neon-6746dff`. Zdrojový kód veřejného vydání je v commitu `78fb506` z pracovní větve `codex/neon-postgresql-migration`. [GitHub](https://github.com/vexxiik/lukas) · [Projekt Vercel](https://vercel.com/vexx-s-projects/lukas)
- Cílové služby zůstávají Vercel Hobby, Neon Free a stávající Gmail SMTP. GitHub, projekt Vercel, PHP a doména zůstávají součástí stejné infrastruktury. [Vercel Hobby](https://vercel.com/docs/plans/hobby)
- Plný provoz vyžaduje ověření aktuálních dat z živého TiDB a funkční Gmail SMTP včetně testu doručení. Původní TiDB i izolovaná obnovená instance zůstávají jako body obnovy.
