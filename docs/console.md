# Console

Easy!Appointments includes a set of command-line tools you can run from a terminal. These are useful for automating tasks like backups and database updates.

## Before You Start

Make sure PHP is installed and available in your terminal. You can check by running:

```
php -v
```

This should print the PHP version number. If it doesn't, you need to install PHP or add it to your system's PATH.

## Available Commands

All commands start with `php index.php console` and are run from the Easy!Appointments root folder.

### Migrate

Updates your database to the latest version:

```
php index.php console migrate
```

To reset the database and re-run all migrations from scratch:

```
php index.php console migrate fresh
```

> **Warning:** The `fresh` option deletes all existing data.

On PostgreSQL, the first 69 migrations are replaced by a single starting schema, so `migrate down` cannot go below version 69. See [PostgreSQL](postgresql.md).

### Seed

Adds sample data (a test admin, provider, customer, and service) so you can try things out:

```
php index.php console seed
```

### Install

Runs the installer from the command line (instead of using the browser):

```
php index.php console install
```

Make sure you've already filled in your `config.php` file before running this.

### Backup

Creates a backup of your data in the `storage/backups` folder:

```
php index.php console backup
```

To save the backup to a different folder:

```
php index.php console backup /path/to/your/folder
```

On PostgreSQL the backup is made with `pg_dump`, which must have the same major version as the database server.

### Import From MySQL

Copies all the data of a MySQL installation into the PostgreSQL database set in `config.php`. That database has to be freshly migrated (`php index.php console migrate`), not installed. Give the MySQL host, database and user, and the password in the `EA_IMPORT_MYSQL_PASSWORD` environment variable:

```
EA_IMPORT_MYSQL_PASSWORD=secret php index.php console import_mysql localhost easyappointments easyappointments
```

The copy runs in a single transaction and is checked row by row against MySQL. If anything fails, nothing is kept. See [Moving From MySQL to PostgreSQL](postgresql.md#moving-from-mysql-to-postgresql) for the full procedure.

### Sync

Syncs calendars for all providers who have calendar sync enabled:

```
php index.php console sync
```

**Tip:** Set this up as a [cron job](https://en.wikipedia.org/wiki/Cron) to run automatically (e.g. every hour) so your calendars stay up to date without manual work.

### Cleanup

Runs storage and data cleanup tasks:

```
php index.php console cleanup
```

This command removes expired sessions, old logs and cache files, and deletes old customer data based on your configured data retention settings.

**Tip:** Add this command to a [cron job](https://en.wikipedia.org/wiki/Cron) so cleanup runs automatically.

### Help

Shows a summary of all available commands:

```
php index.php console help
```

*This document applies to Easy!Appointments v1.6.1.*

[Back](readme.md)
