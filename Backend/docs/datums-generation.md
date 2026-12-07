# Automātiska datumu ģenerēšana

`Datums` ieraksti apzīmē vienu mācību nedēļu: `PirmaisDatums` ir pirmdiena un
`PedejaisDatums` ir piektdiena. Lai tās nevajadzētu pievienot ar roku, ir
komanda `datums:generate`.

## Kur atrodas faili

Visi ceļi ir attiecībā pret projekta sakni:

```
Backend/
├── app/
│   ├── Console/
│   │   ├── Commands/GenerateDatums.php     # php artisan datums:generate
│   │   └── Kernel.php                      # grafiks (scheduler)
│   └── Services/
│       └── DatumsService.php               # datumu loģika
├── tests/Feature/
│   ├── AbsenceServiceTest.php              # prombūtņu servisa testi
│   ├── ApiEndpointsTest.php                # API testi
│   ├── DatumsServiceTest.php               # datumu servisa testi
│   ├── GenerateDatumsCommandTest.php       # datumu komandas testi
│   └── ModelRelationshipsTest.php          # modeļu saišu testi
├── docs/
│   └── datums-generation.md                # šī dokumentācija
└── phpunit.xml                             # testi ar MySQL/MAMP
```

Pilni ceļi šajā darba kopijā:

- `/home/user/StunduSaraksts2.0/Backend/app/Services/DatumsService.php`
- `/home/user/StunduSaraksts2.0/Backend/app/Console/Commands/GenerateDatums.php`
- `/home/user/StunduSaraksts2.0/Backend/app/Console/Kernel.php`
- `/home/user/StunduSaraksts2.0/Backend/tests/Feature/AbsenceServiceTest.php`
- `/home/user/StunduSaraksts2.0/Backend/tests/Feature/ApiEndpointsTest.php`
- `/home/user/StunduSaraksts2.0/Backend/tests/Feature/DatumsServiceTest.php`
- `/home/user/StunduSaraksts2.0/Backend/tests/Feature/GenerateDatumsCommandTest.php`
- `/home/user/StunduSaraksts2.0/Backend/tests/Feature/ModelRelationshipsTest.php`
- `/home/user/StunduSaraksts2.0/Backend/phpunit.xml`

Visas komandas jāpalaiž no `Backend/` mapes, jo tur atrodas `artisan`:

```bash
cd Backend
```

## Kā tas strādā

- Tiek veidotas pilnas pirmdiena–piektdiena nedēļas.
- Mācību gads tiek uzskatīts par periodu no 1. septembra līdz 31. maijam.
  Tiek iekļauta jebkura nedēļa, kas satur vismaz vienu mācību dienu šajā
  periodā. Piemēram, ja 1. septembris ir otrdiena, tiek izveidota arī nedēļa
  no 31. augusta līdz 4. septembrim, lai pirmās mācību dienas būtu
  ieplānojamas. Līdzīgi tiek iekļauta nedēļa, kas sākas maija beigās.
- Komanda ir idempotenta: esošie ieraksti netiek mainīti vai dublēti.
  Nedēļa tiek identificēta pēc `PirmaisDatums`.
- Ja datubāzē jau ir nedēļa ar tādu pašu pirmdienu, tā tiek izlaista pat tad,
  ja tās `PedejaisDatums` atšķiras.

## Lietošana

Ģenerēt konkrētu mācību gadu (2025./2026.):

```bash
php artisan datums:generate --school-year=2025
```

Bez opcijām tiek izvēlēts aktuālais mācību gads. Janvārī–maijā tas ir
iepriekšējā gada septembris, bet jūnijā–augustā — gaidāmais mācību gads.

Ģenerēt noteiktu nedēļu skaitu no pirmdienas:

```bash
php artisan datums:generate --start=2025-09-01 --weeks=20
```

Ģenerēt visas nedēļas līdz noteiktam datumam:

```bash
php artisan datums:generate --start=2025-09-01 --end=2025-12-31
```

Pārbaudīt rezultātu, neko nesaglabājot:

```bash
php artisan datums:generate --school-year=2025 --dry-run
```

## Automātiska palaišana

`app/Console/Kernel.php` ir pievienots grafiks, kas komandu palaiž katra mēneša
1. dienā plkst. 04:00. Uz servera ir jābūt ieslēgtam Laravel scheduler:

```bash
* * * * * cd /path/to/Backend && php artisan schedule:run >> /dev/null 2>&1
```

## MySQL / MAMP iestatīšana

Programma (nevis testi) izmanto `Backend/.env` datubāzes iestatījumus.
MAMP gadījumā tie parasti izskatās šādi:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=8889          # MAMP macOS; MAMP Windows parasti 3306
DB_DATABASE=stundusaraksts
DB_USERNAME=root
DB_PASSWORD=root
```

Precīzu portu un paroli rāda MAMP sākumlapa. Izmanto `127.0.0.1`, nevis
`localhost` — ar `localhost` PHP var mēģināt savienoties pa nepareizo socketu.
Ja `.env` vēl nav, izveido to no šablona:

```bash
cp .env.example .env
php artisan key:generate
```

Ja `php` komanda terminālī nav atrodama, izmanto MAMP PHP:

```bash
# macOS (versija var atšķirties)
/Applications/MAMP/bin/php/php8.2.0/bin/php artisan migrate

# Windows (versija var atšķirties)
C:\MAMP\bin\php\php8.2.0\php.exe artisan migrate
```

Pēc tam izveido datubāzi (phpMyAdmin vai MySQL konsolē) un palaid migrācijas:

```sql
CREATE DATABASE stundusaraksts
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
```

```bash
php artisan migrate
```

## Testi (MySQL / MAMP)

Testi izmanto MySQL, tāpēc MAMP MySQL serverim jābūt palaistam. `phpunit.xml`
nosaka:

```xml
<env name="DB_CONNECTION" value="mysql"/>
<env name="DB_DATABASE" value="stundusaraksts"/>
```

Hosts, ports, lietotājs un parole tiek ņemti no `Backend/.env`.

> **Uzmanību:** testi strādā ar īsto `stundusaraksts` datubāzi.
> `RefreshDatabase` pirms testiem izdzēš visas tabulas un izveido tās no jauna,
> tāpēc **visi dati tiks izdzēsti**. Pirms katras testu palaišanas izveido
> dublējumu.

### Dublējums pirms testiem

macOS / MAMP (noklusējuma ports 8889):

```bash
mkdir -p ~/backup

/Applications/MAMP/Library/bin/mysqldump \
    -u root -proot -h 127.0.0.1 -P 8889 \
    --single-transaction stundusaraksts \
    > ~/backup/stundusaraksts-$(date +%Y%m%d-%H%M%S).sql
```

Windows / MAMP (noklusējuma ports 3306):

```bat
"C:\MAMP\bin\mysql\bin\mysqldump.exe" -u root -proot ^
    -h 127.0.0.1 -P 3306 --single-transaction stundusaraksts ^
    > "%USERPROFILE%\backup\stundusaraksts.sql"
```

### Testu palaišana

```bash
# Visi testi
php artisan test

# Tikai ar datumiem saistītie
php artisan test --filter='Datums|GenerateDatums'

# Jaunie API, prombūtņu un modeļu testi
php artisan test --filter='ApiEndpoints|AbsenceService|ModelRelationships'
```

### Datu atjaunošana pēc testiem

```bash
/Applications/MAMP/Library/bin/mysql \
    -u root -proot -h 127.0.0.1 -P 8889 stundusaraksts \
    < ~/backup/stundusaraksts-YYYYMMDD-HHMMSS.sql
```

> Ja negribi riskēt ar īstajiem datiem, izveido atsevišķu datubāzi
> `stundusaraksts_test` un `phpunit.xml` norādi to. Tādā gadījumā testi
> neaiztiks `stundusaraksts`.
