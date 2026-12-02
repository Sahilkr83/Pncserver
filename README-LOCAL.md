# Paymenter local development on WSL

Use Ubuntu 24.04 in WSL 2 with Docker Desktop WSL integration enabled for the distribution. Run the commands below from the Linux workspace, for example `/home/sahil/projects/paymenter`. Use the Docker Desktop engine supplied by that integration.

## Existing local installation

Validate the Compose model and start the existing services from Bash in WSL.

```bash
docker compose -f compose.dev.yml config --quiet
docker compose -f compose.dev.yml up -d app nginx database redis mailpit
```

Open [Paymenter](http://localhost:8080) or [Mailpit](http://localhost:8025). PHP, MariaDB and Redis use the internal runtime network. Nginx and Mailpit publish their web UIs on loopback. Browser requests for remote theme resources follow the browser's network settings.

The Compose app runs with `APP_ENV=local`. Payment and provisioning adapters, their admin routes and scheduled integrations are disabled locally. Citadel Editor remains available when enabled. Local mail is captured by Mailpit and testing uses an in-memory transport. Use synthetic accounts and data. Keep queue workers and the scheduler stopped. Use configuration, routes and events without compiled caches in the local app.

The source is mounted into PHP and Nginx. Default and Citadel assets build separately using the locked Node dependencies already present in the development volume.

```bash
docker compose -f compose.dev.yml run --rm node run build
docker compose -f compose.dev.yml run --rm node run build -- citadel
```

Use compiled builds for development. Keep the Vite dev server stopped pending advisory review. The Filament panel also uses the default build.

The first-time dependency steps apply only when provisioning a new local checkout. Use the locked packages and review the setup tooling before running any install.

```bash
docker compose -f compose.dev.yml build app composer
docker compose -f compose.dev.yml run --rm composer install --no-interaction --prefer-dist --no-scripts
docker compose -f compose.dev.yml run --rm node ci
docker compose -f compose.dev.yml exec app php artisan package:discover --ansi
```

Composer's normal scripts invoke `filament:upgrade`. Generate local keys, create synthetic users and migrate only a confirmed fresh local database as part of an approved initialization. For this existing installation, preserve the current database, app key and Passport keys until the rotation plan is approved. Review the public-disk contents before creating any public storage symlink.

## Verify the running development stack

Run this from WSL with your existing Docker Desktop permissions.

```bash
bash docker/dev/verify-runtime.sh
```

The script prints counts and configuration comparisons. It checks the named project and local MariaDB identity, Docker ports and networks, queue/scheduler processes in the project, FPM-user key readability and pair matching, filesystem permissions, effective Redis drivers, and effective Mailpit settings. It performs no mail send or provider request. Application startup can warm the normal settings cache. A denied Docker socket requires running from an authorized WSL session with Docker Desktop integration.

The app rejects stale compiled configuration, route and event caches. If startup stops for that reason, privately move only the specific generated cache files aside after checking that no other environment uses them. The usual paths are `bootstrap/cache/config.php`, `bootstrap/cache/routes-v7.php` and `bootstrap/cache/events.php`. Leave package-discovery files in place.

## Isolated tests

The separate Compose project uses its own MariaDB volume and internal network. It mounts the development vendor volume read-only and uses temporary cache and storage. It validates the test database hostname and schema before booting Laravel and again before applying pending test migrations. PHPUnit uses fake mail, notifications, provisioning jobs and explicitly stubbed payment HTTP. The suite includes ProxTree's existing unit cases.

Create a private test environment file once. The command refuses to overwrite an existing file and prints no generated credentials.

```bash
(
    umask 077
    set -o noclobber
    {
        printf 'TEST_APP_KEY=base64:%s\n' "$(openssl rand -base64 32)"
        printf 'TEST_DB_PASSWORD=%s\n' "$(openssl rand -hex 24)"
        printf 'TEST_DB_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 24)"
    } > .env.phase2a-testing
)
```

Use the same test credentials when reusing the test volume. The test runner uses the existing development PHP and MariaDB images without pulling or rebuilding them. The vendor volume must already contain the locked development dependencies, including PHPUnit. An existing root `.env.testing` file makes this runner refuse to boot because it could override the test environment.

```bash
docker image inspect --format '{{.Id}}' paymenter-local-app mariadb:10.11
docker volume inspect --format '{{.Name}}' paymenter-local_paymenter_vendor
docker compose --env-file .env.phase2a-testing -f compose.test.yml config --quiet
docker compose --env-file .env.phase2a-testing -f compose.test.yml run --rm tests
docker compose --env-file .env.phase2a-testing -f compose.test.yml down
```

Test startup applies pending migrations only to the verified isolated schema. Keep test and development volumes intact. Do not run the test suite inside the development app container.

## Stop development services

```bash
docker compose -f compose.dev.yml down
```

Use plain `down` to retain volumes. Keep production services, credentials and customer records outside this environment. See [PHASE-2A-REPORT.md](PHASE-2A-REPORT.md) for the permission, verification, credential rotation and rollback plans.
