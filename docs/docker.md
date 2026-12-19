# Docker

Docker lets you run Easy!Appointments on your computer without installing Apache, PHP, or a database manually. Everything runs inside containers — isolated mini-environments that are easy to start and stop.

## Getting Started

1. Make sure you have [Docker](https://www.docker.com/) installed.
2. Clone or download the project.
3. Edit the `config.php` file in the root folder to match the Docker setup:

```php
class Config {
    // GENERAL SETTINGS
    const BASE_URL      = 'http://localhost';
    const LANGUAGE      = 'english';
    const DEBUG_MODE    = TRUE;

    // DATABASE SETTINGS
    const DB_HOST       = 'mysql';
    const DB_NAME       = 'easyappointments';
    const DB_USERNAME   = 'user';
    const DB_PASSWORD   = 'password';

    // GOOGLE CALENDAR SYNC
    const GOOGLE_SYNC_FEATURE   = FALSE;
    const GOOGLE_CLIENT_ID      = '';
    const GOOGLE_CLIENT_SECRET  = '';
}
```

   To use PostgreSQL instead of MySQL, add `const DB_DRIVER = 'postgre';` and set `DB_HOST` to `postgres`. The `postgres` service uses the same database name, user and password.

4. Start everything with:

```bash
docker compose up
```

If you put a reverse proxy in front of the containers, set the `PROXY_IPS` environment variable on the PHP container to the proxy address or subnet (e.g. `PROXY_IPS=172.18.0.0/16`), so the client IP addresses are read from the `X-Forwarded-For` header instead of every visitor looking like the proxy.

## What's Included

Once running, you can access these services in your browser:

| Service | URL | Credentials |
|---------|-----|-------------|
| **Easy!Appointments** | http://localhost | (your admin account) |
| **phpMyAdmin** (database manager) | http://localhost:8080 | `root` / `secret` |
| **PostgreSQL** (alternative database) | `localhost:5432` (`POSTGRES_PORT`) | `user` / `password` |
| **Mailpit** (email testing) | http://localhost:8025 | (no login needed) |
| **Baikal** (CalDAV testing) | http://localhost:8100 | `admin` / `admin` |
| **phpLDAPadmin** (LDAP testing) | http://localhost:8200 | `cn=admin,dc=example,dc=org` / `admin` |

## CalDAV Sync with Baikal

To test CalDAV syncing locally:

1. Open Baikal at http://localhost:8100 and create a new user.
2. In Easy!Appointments, click **Enable Sync** → **CalDAV** and enter:
   - **URL:** `http://baikal/dav.php/calendars/<your-username>/default/`
   - **Username:** your Baikal username
   - **Password:** your Baikal password

The `baikal` host resolves to a private address, so the connection dialog asks you to confirm it. Click
**Allow and connect** and the host is added to the allowed connection URLs for you. See
[CalDAV Calendar Sync](caldav-calendar-sync.md) for the details.

## LDAP

OpenLDAP runs on the `openldap` container (ports `389` and `636`). You can manage it through phpLDAPadmin at http://localhost:8200.

> **Note:** The `docker compose` setup above is for **development only**. Don't use it in production. For production, use the image below or the official one at https://github.com/alextselegidis/easyappointments-docker

## Production Image

The `Dockerfile` at the root of the repository builds a production image (PHP with Apache, no Xdebug):

```bash
docker build -t easyappointments .
```

The container writes `config.php` from environment variables on every start: `BASE_URL`, `DEBUG_MODE`, `DB_DRIVER`, `DB_HOST`, `DB_NAME`, `DB_USERNAME`, `DB_PASSWORD`, `SSO_SECRET`, the `GOOGLE_*` and the `MAIL_*` ones.

- `DB_DRIVER` defaults to `mysqli`. Set it to `postgre` to use PostgreSQL.
- The image has the `pgsql` and `mysqli` PHP extensions, and the PostgreSQL 16 client for `console backup`.
- If your PostgreSQL server has another major version, build with `--build-arg PG_CLIENT_VERSION=<version>`, so `pg_dump` matches the server.

*This document applies to Easy!Appointments v1.6.1.*

[Back](readme.md)
