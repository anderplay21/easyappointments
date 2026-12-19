# PostgreSQL

Easy!Appointments uses MySQL by default. It can store its data in PostgreSQL instead. Everything works the same: the booking page, the backend, the REST API, webhooks, calendar sync and the console commands.

This page explains how to:

- install Easy!Appointments on PostgreSQL;
- move an existing MySQL installation to PostgreSQL;
- write code that works on both databases.

## Requirements

- **PostgreSQL 13 or newer.** It has been tested with PostgreSQL 16.
- The **pgsql** PHP extension. Check it with `php -m | grep pgsql`.
- A database user that **owns** the database. On first install, Easy!Appointments creates two extensions in it:
  - `citext`, which makes emails and usernames case-insensitive;
  - `unaccent`, which makes searches ignore accents.

  The owner of the database can create both of them, so you don't need a superuser.
- For backups, the `pg_dump` client, with the **same major version as the server**. See [Backups](#backups).

## New Installation

1. Create the user and the database:

   ```sql
   CREATE ROLE easyappointments LOGIN PASSWORD 'your-password';
   CREATE DATABASE easyappointments OWNER easyappointments;
   ```

2. Add `DB_DRIVER` to your `config.php` and point the database settings to PostgreSQL:

   ```php
   const DB_DRIVER   = 'postgre';
   const DB_HOST     = 'localhost';
   const DB_NAME     = 'easyappointments';
   const DB_USERNAME = 'easyappointments';
   const DB_PASSWORD = 'your-password';
   ```

   If `DB_DRIVER` is missing or set to `mysqli`, Easy!Appointments uses MySQL, as before.

3. Install as usual, from the browser or with `php index.php console install`. See the [Installation Guide](installation-guide.md).

## How It Differs From MySQL

You don't need to change anything because of these differences. They help you know what to expect.

- **Starting schema.**
  - On MySQL, the database is built by running migrations 1 to 69 one after the other.
  - On PostgreSQL, those first 69 migrations are skipped. The equivalent schema is created in one step (the `Postgres_schema` library), and the migration version is set to 69.
  - Newer migrations, from 70 on, run on both databases.
  - Because of this, `php index.php console migrate down` cannot go below version 69 on PostgreSQL.
- **Search.**
  - On PostgreSQL, searches in the backend and the API ignore both upper/lower case and accents: "jose perez" finds "José Pérez". On MySQL, its default collation already behaves this way.
  - Emails and usernames are compared without regard to case, so logging in with `Admin` works for the user `admin`.
- **Column types.**
  - Yes/no columns, such as `is_unavailability` or `is_private`, stay numeric (0/1) on both databases. The API returns the same values on both.
  - Dates are stored without time zone, as in MySQL.

## Backups

`php index.php console backup` works on both databases. On PostgreSQL it runs `pg_dump` and saves a compressed SQL file, `easyappointments-backup-<date>.gz`, in `storage/backups`.

`pg_dump` must have the same major version as the server. A newer `pg_dump` writes settings that an older server rejects on restore. For example, `pg_dump` 17 writes `SET transaction_timeout`, which PostgreSQL 16 cannot read.

To restore a backup into an empty database:

```bash
gunzip -c easyappointments-backup-2026-01-01-120000.gz | psql -U easyappointments -d easyappointments -v ON_ERROR_STOP=1
```

## Moving From MySQL to PostgreSQL

The `import_mysql` console command copies all the data of a MySQL installation into PostgreSQL:

- appointments, customers, providers, admins and secretaries;
- services and categories;
- working plans and blocked periods;
- settings, consents and webhooks.

Appointment and user ids stay the same, and new records continue the same numbering. The REST API, webhook receivers and other integrations keep working without changes.

### Steps

1. **Bring the MySQL installation up to date.** Run `php index.php console migrate` on it.
2. **Take a backup of MySQL.** For example, run `mysqldump --single-transaction easyappointments > before.sql`.
3. **Prepare an empty PostgreSQL database**, as described in [New Installation](#new-installation), steps 1 and 2.
4. **Create the schema without installing:**

   ```
   php index.php console migrate
   ```

   Don't run the installer. The import refuses a database that already has users or appointments.
5. **Stop Easy!Appointments** (or put it in maintenance) so nobody books during the copy.
6. **Run the import.** Pass the MySQL host, database and user. Give the password in the `EA_IMPORT_MYSQL_PASSWORD` environment variable, so it doesn't show up in the shell history:

   ```
   EA_IMPORT_MYSQL_PASSWORD=secret php index.php console import_mysql localhost easyappointments easyappointments
   ```

7. **Start Easy!Appointments again** with `DB_DRIVER = 'postgre'`.

### What the Import Checks

Before copying, the import refuses to run when:

- the two databases are at different migration versions;
- their tables have different columns;
- the PostgreSQL database already holds users or appointments.

The whole copy runs in a single transaction:

1. It copies every table, in batches.
2. It moves the id counters forward to where MySQL left them.
3. It compares every row of every table with MySQL.

If any step fails, nothing is kept and the command exits with an error. You can fix the problem and run it again.

Two kinds of MySQL values cannot be stored in PostgreSQL and are adjusted during the copy:

- Zero dates (`0000-00-00 00:00:00`) become empty (`NULL`).
- Invisible NUL characters inside text are removed.

The output lists each table with its number of rows. It ends with `Import completed, every table matches the MySQL database.`

### Moving a Docker Installation

With the image built from this repository, run steps 4 and 6 in a one-off container. The regular container stays stopped meanwhile, so nobody sees a half-copied database:

```bash
docker compose stop easyappointments
docker compose run --rm --no-deps -T -e EA_IMPORT_MYSQL_PASSWORD=secret --entrypoint bash easyappointments -c \
  "sed '/^apache2-foreground/d' /usr/local/bin/docker-entrypoint.sh | bash \
   && php index.php console migrate \
   && php index.php console import_mysql mysql easyappointments easyappointments"
docker compose up -d --no-deps easyappointments
```

The `sed` line writes `config.php` from the environment variables, as the container normally does on start, without starting Apache.

## For Developers

Code that touches the database has to work on both MySQL and PostgreSQL:

- **Use the query builder.** Don't write backticks or MySQL-only functions in raw SQL.
  - When you need a quoted name, use `$this->db->escape_identifiers()`.
  - Put SQL string literals in single quotes, for example `CONCAT_WS(' ', first_name, last_name)`. PostgreSQL reads double quotes as column names.
- **Write migrations from number 70 on for both databases.** Use `dbforge` or SQL that both understand, and test `migrate` and `migrate down` on each. Never edit migrations 1 to 69. If a new migration changes the schema, update `Postgres_schema` only when you also move the baseline.
- **Pass booleans as PHP `true`/`false`.** The PostgreSQL driver (`EA_DB_postgre_driver`) turns them into 1/0, which is what the numeric flag columns expect.
- **Rely on the driver for searches.** `like()` and `or_like()` become accent- and case-insensitive on PostgreSQL. You don't need special code for that.
- **Run the unit tests:** `composer test`. The PostgreSQL driver, schema and import have their own tests, which run without a database server.

*This document applies to Easy!Appointments v1.6.1.*

[Back](readme.md)
