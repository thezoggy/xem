Xross Entity Map (XEM)
======================

XEM is a open and crowd sourced method of providing mapping of different tv scraper data.

Many websites use different numberings, names and season titles for the same show.
XEM lets you create a map for an easy overview of all the different counting and naming systems.

In action here http://thexem.info/


## Local development (Docker)

Runs the site the way production does (Apache + mod_php 5.6), with MariaDB 11.4 and
[Mailpit](https://mailpit.axllent.org/) catching all outgoing email. Needs Docker with Compose v2.

```sh
docker compose up -d --build
```

| What | Where |
|---|---|
| Site | http://localhost:8080 |
| Sent email (Mailpit) | http://localhost:8025 |
| MariaDB | `127.0.0.1:3307`, user `xem` / password `xem` (root password `root`) |

The `xem` database holds the test data: the schema from `project_meta_data/xem.sql`, four test
accounts (all with the password `xem-dev`) and a small slice of real shows
(`docker/db/init/03-fixtures.sql`).

| User | Level |
|---|---|
| `test_user` | 1 |
| `test_editor` | 3 |
| `test_admin` | 4 |
| `test_super` | 5 |

The 10 shows keep their prod IDs, so their `/map` output matches thexem.info. They were picked to
cover locked, deleted and draft shows, anime absolute numbering, passthrus and per-season names (see
`scripts/build-fixtures.sh`).

`docker/db/init/04-large-show.sql` adds a synthetic show for performance work: "XEM Load Test
(synthetic)" (`/xem/show/90000`, tvdb id `9990001`). It is shaped like prod's largest mapping, with
about 2,000 direct rules across 71 seasons. The `xem` database loads it; the test suite's database
doesn't. Catalog-wide endpoints such as `/map/havemap` and `/map/allNames` only list these shows.

* `scripts/reset-db.sh` rebuilds `xem` from these files, discarding local edits. It also accepts
  another database name (for example `scripts/reset-db.sh xem_test`) and never touches `xem_prod`.
* `scripts/build-fixtures.sh` regenerates `03-fixtures.sql` from `xem_prod` (see below). Edit its
  show list rather than the generated file.

Registration is closed (`REGISTRATION_OPEN` in `application/config/constants.php`). Activation
emails link to thexem.info; swap the host for `localhost:8080` to activate an account locally.

### Using a copy of production data

Production dumps must be anonymized first (no real emails, usernames or password hashes) and kept
outside the repo. With an anonymized dump at `~/xem-data/xem-anon-YYYYMMDD.sql.gz`:

```sh
scripts/import-anon-dump.sh    # newest ~/xem-data/xem-anon-*.sql.gz, or pass a path
cp .env.example .env           # then set DB_NAME=xem_prod
docker compose up -d
```

The import script refuses dumps without the `_anonymized` marker table or still containing the scrub
step's `_pii_terms` table, and replaces the `xem_prod` database each time. Only the four test
accounts can log in to it.

### Everyday commands

* `docker compose logs -f app`: Apache and PHP errors
* `docker compose exec app sh -c 'cat application/logs/*.php'`: CodeIgniter's log
* `docker compose restart app`: restart; this also empties CodeIgniter's page cache
* `docker compose --profile test down`: stop everything, including the test app
* `docker compose down -v`: stop and delete all local databases, including `xem_prod`; the next `up`
  recreates `xem` from the files above

Ports, `DB_NAME`, `DB_DEBUG` and the reCAPTCHA keys can be overridden in `.env` (see `.env.example`).
The container sets `CI_ENV=docker`, so CodeIgniter reads `application/config/docker/*.php` in place of
`database.php`, `email.php` and `recaptcha.php`. Production doesn't set `CI_ENV` and is unaffected.

### Tests

`tests/` holds black-box HTTP tests (PHPUnit on PHP 8.4). They check the site from the outside, so
they keep working while the app moves between CodeIgniter and PHP versions.

```sh
docker compose run --rm tests                      # whole suite, about 40 seconds
docker compose run --rm tests --filter MapTest     # PHPUnit arguments pass through
UPDATE_SNAPSHOTS=1 docker compose run --rm tests   # rewrite expected output after an intended change
```

* The tests run against a second copy of the app (`app-test`, also at http://localhost:8081) on its
  own `xem_test` database. That database is rebuilt from the same SQL files as `xem` (without the
  synthetic large show) at the start of each run and before every test that changes data. `xem` and
  `xem_prod` are never touched.
* `/map` and `/api` responses are compared with `tests/snapshots/`: status, caching headers, cookies
  and the JSON body (value types count, key order doesn't). Pages are compared as summaries: title,
  redirect, linked shows and the forms each user level gets.
* After an intended change, rerun with `UPDATE_SNAPSHOTS=1` and review `git diff tests/snapshots`
  before committing.
* `KnownIssuesTest` records current bugs and security gaps. Fixing one means changing its test.


## Resolving Dependencies

### PHP 5.x
Only PHP 5.x is supported at this time due to legacy codeigniter used.

* php 5.4+ -- http://php.net/manual/en/ini.core.php#ini.short-open-tag

> short_open_tag in php.ini is now default to Off, which breaks xem. Change this back to On to fix.

**FIX:** `short_open_tag = On`


### mySQL (>8 and <8.0.33)

#### Database Access

In MySQL 8.0 the *caching_sha2_password* is the default authentication plugin rather than *mysql_native_password*, which is the default method in MySQL 5.7 and prior.
This project uses codeigniter 2.x which does not support this newer auth, so you must add a user with the legacy auth for it to work.

If you see this sort of error, it is because mssqli driver <> db is broken due to the auth:
```
    Message: mysqli_real_escape_string() expects parameter 1 to be mysqli, boolean given
    Filename: mysqli/mysqli_driver.php
    Line Number: 316
```

As of MySQL **8.0.34**, the mysql_native_password authentication plugin is deprecated and subject to removal in a future version of MySQL.

`CREATE USER 'nativeuser'@'localhost'IDENTIFIED WITH mysql_native_password BY 'password';`
or
`ALTER USER 'root'@'localhost' IDENTIFIED WITH mysql_native_password BY 'password';`


#### Database mode

We do not want `STRICT_TRANS_TABLES` or `ONLY_FULL_GROUP_BY` enabled as it can cause the search feature or drafts to not work.

* mysql 5.7.5+ -- http://mysqlserverteam.com/mysql-5-7-only_full_group_by-improved-recognizing-functional-dependencies-enabled-by-default/

> If you see that the search box returns 'no shows found' when you know thats a lie.. its probably due to "sql_mode=only_full_group_by"

**FIX:** `SET GLOBAL sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''));`

---

* mysql 5.7+ -- https://dev.mysql.com/doc/refman/5.7/en/sql-mode.html#sqlmode_strict_trans_tables

> If you see that creating a draft does not work, it's most likely due to the fact the backend isnt able to create a draft due to invalid sql.

**FIX:** `SET GLOBAL sql_mode=(SELECT REPLACE(@@sql_mode,'STRICT_TRANS_TABLES',''));`


#### Database my.cnf

Rather than doing temp work arounds for the current db session, it is best to just set the workarounds in the server global config and restart. 
Ideally before you do the initial setup.


#### mysql >8:
Already has sensible unicode defaults, just need to fixup auth and modes.
```
[mysqld]
default_authentication_plugin = mysql_native_password
sql_mode = "NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION"
```

#### mysql 5.7:
Legacy mysql had not great unicode defaults which can lead to issues, to prevent we use newer/expanded ascii set.
```
[mysqld]
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
sql_mode = "NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION"
```


## Production configuration

These settings live on the server, outside git:

* **Session key (required).** Copy `application/config/encryption_key.php-sample` to
  `application/config/encryption_key.php` and return 32+ random characters, for example from
  `php -r 'echo bin2hex(openssl_random_pseudo_bytes(32)), "\n";'`. Setting `XEM_ENCRYPTION_KEY` in the
  environment also works. Without a key the site and API keep working, but logins don't persist and
  an error is logged. Changing the key logs everyone out.
* **Hide PHP errors.** Add `SetEnv CI_ENV production` to the Apache vhost. Errors are still written to
  `application/logs/`.
