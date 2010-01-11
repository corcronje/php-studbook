# Studbook

A small, single-association studbook application written for PHP 5.2 and
MySQL. Administrators maintain studs, animals, pedigrees and evaluations.
Breeders can switch between their assigned studs, view their animals and
certificates, and mark animals as culled.

## Installation

1. Create an empty MySQL database and user.
2. Copy `config/config.example.php` to `config/config.php` and enter the
   database details.
3. Configure PHP with the mysqli and hash extensions and `magic_quotes_gpc`
   disabled. The application reads `/dev/urandom` for random values.
4. Run `php bin/migrate.php`, then `php bin/create-admin.php USERNAME`.
   The password prompt is visible; use a private terminal.
5. Point the web server document root to `public/` and open the application.

Back up the database before applying migrations. MySQL may commit schema
changes individually, so a failed migration may require manual repair before
it is retried.

The questionnaire records conformation, movement and temperament from 0 to 5
each. These are simple demonstration criteria, not an association's official
standard. Culling marks an animal as culled; it does not delete the record.

PDF certificates use TCPDF 3.0.002 and Bitstream Vera fonts, and the culling
confirmation uses jQuery 1.2.3. Their licenses are included with the libraries.
TCPDF's configured paths were adjusted for this installation. PHPUnit 3-style
test code is in `tests/`.

## Warning and disclaimer
PHP 5.2 and its contemporary dependencies are obsolete and unsupported. This
application must not be exposed to the public internet or used to
store sensitive production data.
