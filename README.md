# hgabka/cron-bundle

Az időzített parancsok egyetlen cron-sorból. A projekt crontabjába egy sor kerül, a bundle eldönti, melyik feladat esedékes, elindítja őket, rögzíti a futásokat, és az admin mutatja az állapotukat. **Worker nem kell** (nincs Messenger, supervisor, systemd), ezért Apache-os, `mod_php`-s szerveren is fut.

- A feladatot a parancs jelöli meg az `#[AsCronJob]` attribútummal, vagy a projekt YAML-ja adja meg
- Feladatonként külön folyamat, párhuzamosan, időkorláttal és zárral (egy feladat nem fut egyszerre két példányban)
- Rögzítés: indulás, vég, kilépési kód, a kimenet vége, ki indította (ütemezés, kézzel, crontab)
- Értesítés levélben, ha egy feladat hibázik, időtúllépéses, összeomlik vagy elmarad (egyszer, a hiba kezdetén)
- Sonata admin: a feladatok állapota (rendben, hibás, **elmaradt**, sorban áll, fut, kikapcsolva), előzmények, „Futtatás most", be- és kikapcsolás
- A meglévő crontab-sorokat nem kell átírni: az is rögzítődik, és a runner nem indítja el még egyszer, amit a crontab az időszeletében már elindított

## Telepítés

```bash
composer require hgabka/cron-bundle
```

A bundle a `config/bundles.php`-ba kerül (`Hgabka\CronBundle\HgabkaCronBundle`), a Doctrine mappinget magától regisztrálja. Utána migráció a `hg_cron_run`, `hg_cron_job_setting` és `hg_cron_job_alert` táblákra:

```bash
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

A migráció **a cron-sor előtt** fusson le (a deploy része legyen). Amíg a táblák hiányoznak, a `hgabka:cron:run`, `status` és `release` parancs egyértelmű üzenettel és 1-es kilépési kóddal áll le (a crontab ezt jelzi), nem adatbázis-kivétellel.

Végül a cron beállítása, lásd a következő szakaszt.

Szükséges: `hgabka/utils-bundle` (8.23-tól, az `#[AsCronJob]` attribútum itt él); a hiba-értesítéshez `hgabka/logger-bundle` 8.11-től, Doctrine ORM, `symfony/lock`, `symfony/process`. Az admin Sonata-t igényel.

## Mit kell cronra tenni

**Egyetlen sort, projektenként, percenként.** Minden mást (melyik feladat mikor fut, mi fut éppen) a `hgabka:cron:run` dönti el.

```cron
* * * * * cd /var/www/projekt && /usr/bin/php bin/console hgabka:cron:run --env=prod --no-debug >> /dev/null 2>&1
```

- **A sor percenként fut**, ez a minimum: a legsűrűbb feladat sem lehet gyakoribb, mint a runner. Ritkábbra nem érdemes állítani, mert az időzítések percre pontosak, és az „elmaradt" jelzés is erre épül.
- **A felhasználó** az legyen, amelyik a projektet futtatja (a webszerver felhasználója, vagy ahogy a deploy fájljai tulajdonosa): a `var/` mappába ír, és az adminból indított feladat is ezzel a felhasználóval megy. Rendszer-crontabban (`/etc/cron.d`) a felhasználó külön oszlop: `* * * * * www-data cd … && php bin/console …`.
- **A PHP és az útvonal** a projekté (a CLI PHP verziója legyen ugyanaz, mint a webé); a `cd` kell, mert a bundle az `bin/console` helyéből és a projekt gyökeréből indítja a feladatokat (a `hgabka_cron.console` paraméterrel állítható).
- **A kimenet** a `/dev/null`-ba mehet: a runner mindig 0-val lép ki, a hibák az adminban és a rögzítésben látszanak. Ha mégis naplót szeretnél, `>> var/log/cron.log 2>&1`.
- **Plesk, cPanel, tárhely:** a „Cron" felületen a parancs ugyanez (percenként, `* * * * *`), a PHP útvonalát a tárhely adja meg. Ha a felület nem enged percenkénti futást, a bundle órás vagy 5 perces ütemezéssel is működik, de a feladatok az ütemezésüknél később indulnak, és a percre pontos időzítés (pl. az időzített publikálás) elcsúszik.
- **systemd timer** is jó (`OnCalendar=*-*-* *:*:00`), ha a projekt nem crontabbal fut.

Ellenőrzés:

```bash
bin/console hgabka:cron:status        # a feladatok táblázata: ütemezés, állapot, utolsó és következő futás
bin/console hgabka:cron:run -v        # egy kézi kör: kiírja, mit indított
```

Az admin „Időzített feladatok" menüjében pár perc után látszik az első futás. Ha egy feladat „Elmaradt" állapotú, a runner sora nincs a crontabban, vagy nem fut.

### A meglévő crontab-sorok

A régi sorokat **nem kell azonnal kivenni**: a crontabból indított futás is rögzítődik, és a runner nem indítja el még egyszer, amit a crontab az időszeletében már elindított (így az „elmaradt" jelzés is működik). Egyszerűsíteni így érdemes:

1. Add hozzá a runner sorát, és nézd meg az adminban, hogy a feladatok rendben futnak.
2. Vedd ki a crontabból azokat a sorokat, amelyek a bundle-ök jelölt feladatait futtatták (`hgabka:nodes:cron`, `hgabka:links:check`): a runner átveszi őket az alapértelmezett ütemezéssel. Ha a régi sor más ütemezésű volt, azt a `hgabka_cron.jobs` alatt add meg, és úgy vedd ki.
3. A levélsor (`hgabka:email:send-emails`, `send-messages`) alapból ki van kapcsolva a runnerben: ha rá akarod bízni, kapcsold be a YAML-ban, és csak utána vedd ki a régi sort vagy timert. A kettő együtt is működik, de felesleges.
4. A saját parancsaidat jelöld meg `#[AsCronJob]`-bal (vagy vedd fel a `hgabka_cron.jobs` alá), és vedd ki a crontabból.

Ami nem feladat (nincs jelölve, nincs a YAML-ban), azt a runner nem ismeri, az továbbra is a crontabban marad.

## Feladatok

### A bundle-ek feladatai

A hgabka bundle-ök a saját parancsukat maguk jelölik, a cron-bundle nélkül az attribútum nem csinál semmit.

| Feladat | Ütemezés | Alapból |
|---|---|---|
| `hgabka:nodes:cron` (időzített publikálás) | `0 * * * *` (óránként) | be |
| `hgabka:links:check` (törött linkek) | `30 3 * * *` (éjjel) | be |
| `hgabka:links:check --external` (külső címek is, lassú) | `0 4 * * 0` (vasárnap) | be, de csak ha van `symfony/http-client` |
| `hgabka:email:send-emails` (levélsor) | `* * * * *` | **ki** |
| `hgabka:email:send-messages` (hírlevélsor) | `* * * * *` | **ki** |

> A `hgabka:nodes:cron` óránként fut, ezért az időzített publikálás akár egy órát késhet. Pontos időre a `hgabka_node` időlépésével azonos gyakoriság kell (pl. `*/15 * * * *`), lásd lent.

A levélsor azért van alapból kikapcsolva, mert a projektek különbözően kezelik (a `tranzit` pl. systemd timerrel). Aki a runnerre bízza, bekapcsolja, és a régi ütemezést megszünteti.

### Saját feladat

Egy parancs az attribútummal (ismételhető, több változatot is adhat):

```php
use Hgabka\UtilsBundle\Attribute\AsCronJob;

#[AsCommand(name: 'app:report')]
#[AsCronJob(schedule: '0 6 * * 1', description: 'A heti riport')]
class ReportCommand extends Command
```

Az attribútum paraméterei: `schedule` (cron-kifejezés, kötelező), `options` (a parancs kapcsolói, pl. `--external`), `name` (a feladat neve; alapból a parancs és a kapcsolói), `timeout` (másodperc, alapból 3600), `enabled`, `title` (rövid, embereknek szóló cím: az admin ezt mutatja a parancs helyett; fordítási kulcs vagy szöveg, a `hgabka/utils-bundle` 8.23-tól), `requires` (egy osztály, amely nélkül a feladat nem elérhető), `manual` (alapból `true`; `false`: a feladat kézzel nem futtatható, lásd lent), `description` (az admin listában látszik; fordítási kulcs is lehet a `messages` doménben, ekkor lefordítva jelenik meg, egyébként a szöveg magát mutatja).

### Konfiguráció

```yaml
hgabka_cron:
    console: '%kernel.project_dir%/bin/console'
    arguments: []        # minden feladat parancssorához; üres: --env=<környezet> és --no-debug (ha nincs debug)
    timezone: ~          # az ütemezések időzónája (pl. Europe/Budapest); üres: a PHP időzónája (date.timezone)
    output_limit: 8192   # a kimenet végéből ennyi bájtot őriz meg
    retention_days: 30   # ennél régebbi futások törlődnek
    success_retention_days: 2   # a sikeres futások már ennyi nap után (legkésőbb retention_days után)
    notify:
        enabled: prod                  # always | prod | debug | never: mikor megy levél a hibákról (alapból éles módban)
        recipients: [hgabka@gmail.com] # kinek (alapból ez; üres lista: a logger-bundle címzettjei)
        exclude: []                    # ezekről a feladatokról nem szól
    exclude: []          # ezek a feladatok nem is léteznek itt (lásd lent), pl. [hgabka:email:send-emails]
    jobs:
        hgabka:nodes:cron:
            schedule: '*/15 * * * *'   # másik ütemezés
        hgabka:links:check: false      # kikapcsolva
        hgabka:email:send-emails: true # bekapcsolva
        app:cleanup:                   # a projekt saját feladata, parancs nélküli jelöléssel
            schedule: '30 2 * * *'
            command: app:cleanup       # alapból a feladat neve
            options: '--days=30'
            timeout: 600
            title: Takarítás           # az adminban a parancs helyett ez látszik
            description: A 30 napnál régebbi fájlok törlése
        app:invoicing:
            manual: false              # kézzel nem futtatható
```

A futások törlését a runner végzi, óránként. A sok sikeres futás hamar (`success_retention_days`), a hibás, időtúllépett, összeomlott és a kézzel lezárt futás tovább (`retention_days`) marad meg. Minden feladat legutóbbi futása és legutóbbi sikeres futása korától függetlenül megmarad, hogy a ritkán futó feladat ne látsszon soha nem futottnak.

A rétegek sorrendje: a parancs jelölése, rá a YAML, rá az adminban beállított be- és kikapcsolás (az utóbbi az adatbázisban él, és a YAML-t is felülírja; az admin „visszaállít" gombja nincs, a kapcsoló újra átbillentése a YAML állapotára törli a felülírást).

## A runner

`hgabka:cron:run` minden percben megnézi, mi esedékes. Egy feladat akkor esedékes, ha az utolsó ütemezett ideje (a „slotja") elmúlt, és azóta senki nem indította el, **bárki is** (runner, crontab, kézzel). Ebből következik:

- ahol a feladat a projekt crontabjából már fut, ott a runner nem indítja el kétszer;
- ha a szerver leállt, a kimaradt feladat egyszer pótlódik;
- ha a feladat még soha nem futott, csak a slotja körüli percekben indul (a bundle telepítése nem indít el mindent azonnal);
- az adatbázis egy futását „fut" állapotban elhagyó folyamat (kilőtték, újraindult a szerver) a következő futáskor „összeomlott"-nak jelölődik.

### Időzóna

Az ütemezési kifejezéseket (`0 5 * * *`) a runner **alapból a PHP időzónájában** (`date.timezone`) értelmezi, vagyis nem kell semmit beállítani, ha a CLI PHP időzónája az, amit a kifejezések feltételeznek. A régi crontab a szerver időzónájában futott: ha a szerver PHP-ja más zónán van (pl. UTC), az ütemezések eltolódnának. Ezt a bundle beállítása védi ki, a PHP és a szerver beállításától függetlenül:

```yaml
hgabka_cron:
    timezone: Europe/Budapest   # alapból üres: a PHP időzónája
```

A beállítás csak az ütemezési kifejezések kiértékelését érinti (és a téli-nyári időszámítást is ennek a zónának megfelelően kezeli). A futások időpontja, az admin és a `hgabka:cron:status` kimenete továbbra is a PHP időzónájában van, hogy a lista egységes legyen. Egy ismeretlen zónanév konfigurációs hiba (az alkalmazás indulásakor, nem egy rossz időpontban).

### Egymásra futás

Egy feladat sosem indul el egy még futó példány fölött, akárhonnan jön az indítás (runner, „Futtatás most", `--job`):

- a runner feladatonként `flock` zárat vesz, amely a folyamattal együtt szűnik meg, ha az elhal;
- a zár csak a runner saját folyamatait fogja, ezért indítás előtt a rögzítést is megnézi: a crontabból vagy kézzel indított, még „fut" állapotú példány fölött sem indít;
- az admin gombja a futó vagy már sorban álló feladatnál le van tiltva, és egy feladatról egyszerre csak egy kérés állhat sorban.

#### Beragadt futás

A `flock` zár nem ragad be: az operációs rendszer felszabadítja, amint a folyamat véget ér vagy elhal. Beragadni a rögzített „fut" állapotú sor tud (a folyamatot kilőtték, a szerver újraindult). Ezt a runner a feladat időkorlátja plusz 5 perc után magától „összeomlott"-nak jelöli. Ha nem akarsz addig várni, kézzel is feloldható:

- az adminban a futó feladat „Feloldás" gombja (`ROLE_HG_CRON_ADMIN_JOB_EDIT`);
- parancssorból: `bin/console hgabka:cron:release "app:report"`.

A feloldás csak a rögzítést zárja le („Feloldva" állapottal), a folyamatot nem állítja meg. Ha az még él, a zárja továbbra is megakadályozza az újraindítást, amíg véget nem ér. Egy tényleg lefagyott folyamatot a szerveren kell leállítani (`ps`, `kill`).

A zár a gépen belüli (`flock`): a projektek egy szerveren futnak. Több szerver esetén szerverenként külön futás lenne, ott zárat kell hozzá adni.

Kapcsolók:

```bash
bin/console hgabka:cron:run -v                    # kiírja, mit indított
bin/console hgabka:cron:run --job="app:report"    # egy feladat most, az ütemezéstől és a kapcsolótól függetlenül (kézi futásként rögzül)
bin/console hgabka:cron:status                    # a feladatok táblázata
bin/console hgabka:cron:status --problems         # kilépési kód 1, ha valami hibás vagy elmaradt (figyelő szkriptnek)
```

A `hgabka:cron:run` kilépési kódja akkor is 0, ha egy feladat hibázott: a hiba a rögzítésben és az adminban látszik, a crontab így nem küld e-mailt percenként.

### Állapotok

| Állapot | Jelentése |
|---|---|
| Rendben | az utolsó futás sikeres, és nem maradt el az azóta esedékes |
| Hibás | az utolsó futás hibával, időtúllépéssel vagy összeomlással ért véget |
| Elmaradt | el kellett volna indulnia, és 5 perc után sem indult el (a runner nincs a crontabban, a szerver állt) |
| Fut | |
| Még nem futott | |
| Kikapcsolva | a projekt vagy az admin kikapcsolta |
| Nem elérhető | a feladat `requires` osztálya nincs telepítve |

## Admin

A „Rendszer" csoportban az „Időzített feladatok" menü: fölül a feladatok táblája (ütemezés, állapot, utolsó futás, következő idő, gombok), alatta a futások előzménye szűrőkkel, a futás részletein a kimenet vége. A lista a projekt saját `list` sablonjára épül (az `sonata_admin.templates.list` beállítására), ezért a projekt layoutját, breadcrumbját használja.

A jogosultságot a Sonata az admin kódjából képzi (`hg_cron.admin.job`), nem az osztálynévből:

| Szerep | Mit enged |
|---|---|
| `ROLE_HG_CRON_ADMIN_JOB_LIST`, `ROLE_HG_CRON_ADMIN_JOB_VIEW` | a feladatok és a futások látása, a részletek |
| `ROLE_HG_CRON_ADMIN_JOB_EDIT` | „Futtatás most", be- és kikapcsolás |
| `ROLE_HG_CRON_ADMIN_JOB_ALL` | mindez |

```yaml
security:
    role_hierarchy:
        ROLE_CRON_ADMIN: [ROLE_HG_CRON_ADMIN_JOB_ALL]
```

A „Futtatás most" csak a deklarált feladatot indítja, a rögzített kapcsolókkal, soha nem tetszőleges parancsot.

**A gomb nem indít folyamatot a webkérésből.** Csak egy „sorban áll" kérést rögzít, és a runner (a cron-sor) a következő körében, legfeljebb egy percen belül veszi fel, és indítja el ugyanúgy, mint az ütemezett feladatokat. Így a feladat ugyanazzal a PHP-val, felhasználóval és környezettel fut, mint a többi, és nem függ a webszervertől (FPM, Apache), a webes felhasználó jogaitól vagy a PHP útvonalától. Ebből következik:

- a kérés a feladat kikapcsolt állapotától függetlenül lefut, de **csak ha a runner sora a crontabban van**: ha nincs, a kérés sorban marad, és fél óra után „Feloldva" állapottal lezárul (nem indul el órákkal később);
- ha a feladat éppen fut, a kérés megvárja a végét;
- a sorban álló kérés a „Feloldás" gombbal (vagy `hgabka:cron:release`) visszavonható.

### Feladat kihagyása (exclude)

Ha egy bundle feladata a projektben felesleges (pl. a levélsor-feladatok, mert nincs levélsor), a `jobs` alatt `false`-szal csak kikapcsolható: nem fut, de **látszik a listában** „Kikapcsolva" állapotban. Ha egyáltalán nem akarod látni, az `exclude` listával a nyilvántartásból **kivehető**:

```yaml
hgabka_cron:
    exclude:
        - hgabka:email:send-emails
        - hgabka:email:send-messages
```

A kihagyott feladat nem fut, nem látszik az adminban és a `hgabka:cron:status` kimenetében, nem riaszt, nem indítható kézzel, és a crontabból futtatott példánya sem rögzül. A nevek a listában látszó nevek (a parancs és az opciói, pl. `hgabka:links:check --external`). A kihagyás erősebb a `jobs` beállításánál (egy bekapcsolt és kihagyott feladat kihagyott). Egy névre, amelyhez nincs feladat (elírás, vagy a bundle nincs telepítve), a `hgabka:cron:status` figyelmeztet. A feladat korábbi futásai (az előzmények) megmaradnak az adatbázisban a megőrzési idő végéig.

## Kézzel futtatás tiltása

Van feladat, amely nem futhat az idején kívül (pl. a havi számlázás). Ennek `manual: false` adható az attribútumon, vagy a projekt konfigjában:

```php
#[AsCronJob(schedule: '0 5 1 * *', manual: false)]
```

```yaml
hgabka_cron:
    jobs:
        app:invoicing: { manual: false }   # a konfiguráció az attribútumot is felülírja (true: engedi)
```

Ilyen feladatnál az admin nem kínál „Futtatás most" gombot (és a kérést a vezérlő is elutasítja), a `hgabka:cron:run --job` pedig megtagadja, hacsak nem adod meg a `--force` kapcsolót (a terminálnál ülő üzemeltető tudatos döntésére). Egy korábban sorba állított kérést, amelynek a feladata azóta tiltott lett, a runner „Feloldva" állapottal zár le (nem hiba, nem riaszt). Az ütemezett futást ez nem érinti.

## Értesítés a hibáról

Ha egy feladat hibával ér véget (nem nulla kilépési kód), túllépi az időkorlátját, összeomlik, vagy nem indul el az idején („Elmaradt"), a bundle **egyszer** levelet küld az üzemeltetésnek: amikor a baj kezdődik, nem percenként, amíg tart. Ha a feladat újra rendben fut, a bundle elfelejti, így a következő hibáról megint szól. Egy kézzel „Feloldott" futás nem hiba. A levél leírja a feladatot, az ütemezést, a futás számát, idejét és kilépési kódját, de **a feladat kimenetét nem**, mert az személyes adatot is tartalmazhat: azt az admin mutatja.

A levélküldést a `hgabka/logger-bundle` végzi (feladó, return-path, formátum), ezért a levélhez az kell (8.11.0-tól); nélküle nem megy értesítés. A **kapcsoló és a címzett viszont a cron-bundle beállítása**, nem függ a logger `mails.enabled` kapcsolójától:

- `hgabka_cron.notify.enabled`: `always`, `prod` (alapból: éles módban, `debug` nélkül), `debug` vagy `never`;
- `hgabka_cron.notify.recipients`: alapból `hgabka@gmail.com`; egy saját lista (`[ops@example.com, noc@example.com]`) ezt váltja; egy üres lista a logger-bundle címzettjeit használja;
- `hgabka_cron.notify.exclude`: a felsorolt feladatokról nem szól.

Ugyanezek esemény is (8.14.0): a `JobAlertEvent` egyszer, amikor a baj kezdődik, a `JobRecoveredEvent`, amikor a feladat rendbe jött. A levélküldés kikapcsolása mellett is kiváltódnak (az `exclude` rájuk is vonatkozik). A `hgabka/notification-bundle` ^8.1 ezekből készít admin értesítést.

Ha a runner (a cron-sor) egyáltalán nem fut, nem tud levelet küldeni, ezt csak kívülről lehet figyelni (`hgabka:cron:status --problems`).

## Kimenet és adatvédelem

A feladat kimenetének vége személyes adatot is tartalmazhat (pl. levélcímeket). Csak az admin látja, a `retention_days` után törlődik, a mérete az `output_limit`. A crontabból vagy kézzel indított futásokról csak az állapot és a kilépési kód ismert, kimenet nincs.

## Fejlesztés

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

A tárolós és a runner tesztek memóriabeli SQLite-ot használnak (`pdo_sqlite` kell, enélkül kihagyódnak).

## 8.16.0: a feladatok a rendszerállapot oldalon

A `hgabka/utils-bundle` 8.18 rendszerállapot oldalán (`hgabka_utils.system_info`) megjelenik a bekapcsolt feladatok száma, az utolsó indulás és a hibás vagy elmaradt feladatok neve. Beállítani nem kell. A `/health` végpontot nem befolyásolja.

## 8.16.2

- Az admin listáin a dátumok a nyelv szerinti formában jelennek meg.

## 8.17.0

- Az admin és a rendszerállapot oldal dátumai a `hgabka/utils-bundle` 8.21 közös formátumában (a nyelv hosszú dátuma) jelennek meg.

## 8.18.0

- Az admin oldal magától frissül: a feladatok és a futások táblázata 3 másodpercenként, ha valami fut vagy sorban áll, egyébként 20 másodpercenként. Háttérben lévő fülön nem kérdez le, az oldal tetején kikapcsolható.
- A feladatoknak címe lehet (`title` az `#[AsCronJob]`-ban vagy a YAML-ban): az admin ezt mutatja a parancsnév helyett. Cím nélkül a parancsnév látszik.
- Javítás: a `hgabka:cron:run --job=…` az adott feladat sorban álló kérését hajtja végre, nem indít mellé újat.
