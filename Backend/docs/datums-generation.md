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
│   ├── DatumsServiceTest.php               # servisa testi
│   └── GenerateDatumsCommandTest.php       # komandas testi
├── docs/
│   └── datums-generation.md                # šī dokumentācija
├── phpunit.xml                             # testi ar SQLite atmiņā
└── phpunit.mysql.xml                       # testi ar MySQL/MAMP
```

Pilni ceļi šajā darba kopijā:

- `/home/user/StunduSaraksts2.0/Backend/app/Services/DatumsService.php`
- `/home/user/StunduSaraksts2.0/Backend/app/Console/Commands/GenerateDatums.php`
- `/home/user/StunduSaraksts2.0/Backend/app/Console/Kernel.php`
- `/home/user/StunduSaraksts2.0/Backend/tests/Feature/DatumsServiceTest.php`
- `/home/user/StunduSaraksts2.0/Backend/tests/Feature/GenerateDatumsCommandTest.php`
- `/home/user/StunduSaraksts2.0/Backend/phpunit.xml`
- `/home/user/StunduSaraksts2.0/Backend/phpunit.mysql.xml`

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

## Testi

### SQLite (ieteicamais variants)

Noklusējuma `phpunit.xml` izmanto SQLite atmiņā, tāpēc testiem nav vajadzīgs
MAMP un tie neaiztiek tavu īsto datubāzi:

```bash
php artisan test --filter='Datums|GenerateDatums'
```

Nepieciešams PHP paplašinājums `pdo_sqlite`. Pārbaudīt:

```bash
php -m | grep pdo_sqlite     # macOS/Linux
php -m | findstr pdo_sqlite  # Windows
```

### MySQL / MAMP

Ja gribi testus pret MySQL, izmanto atsevišķu testu datubāzi. `phpunit.mysql.xml`
izmanto hostu, portu un lietotāju no `.env`, bet datubāzes nosaukumu nomaina uz
`stundusaraksts_test`.

1. Izveido atsevišķu datubāzi (NEVIS `stundusaraksts`):

```sql
CREATE DATABASE stundusaraksts_test
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
```

2. Palaid testus ar MySQL konfigurāciju. Šeit jāizmanto PHPUnit tieši, jo
   `php artisan test` vienmēr piespiež `phpunit.xml`:

```bash
# macOS / Linux
vendor/bin/phpunit --configuration=phpunit.mysql.xml --filter='Datums|GenerateDatums'

# Windows
php vendor/phpunit/phpunit/phpunit --configuration=phpunit.mysql.xml --filter='Datums|GenerateDatums'
```

> **Uzmanību:** `RefreshDatabase` pirms katra testa notīra testu datubāzi.
> Nekad nenorādi `phpunit.mysql.xml` failā īsto `stundusaraksts` datubāzi.
