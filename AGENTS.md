# Paymenter Project Instructions

These instructions apply to the entire repository.

## Required skills

- Use the `paymenter-dev:paymenter-dev` skill for every relevant Paymenter, Laravel, PHP, hosting-system, reseller, database, frontend, debugging, optimization, or testing task.
- Use the `ponytail:ponytail` skill for every relevant development task to avoid overengineering and make the smallest change that fully solves the task.
- Read and follow both relevant skills before inspecting or changing project files.

## Development practices

- Follow the existing project architecture, conventions, and established patterns.
- Inspect only the files needed for the task; avoid broad or unnecessary file scanning.
- Minimize unnecessary token consumption while gathering enough context to work safely.
- Reuse existing components, services, helpers, queries, styles, and other code before introducing new implementations.
- Maintain security, authorization, validation, customer data isolation, and credential secrecy.
- Optimize database access and avoid unnecessary queries.
- Keep changes narrowly scoped and preserve unrelated user changes.
- Keep responses concise.
- Test all modified functionality with relevant, proportionate checks before reporting completion.
- Never claim completion when required tests have not passed; clearly report any test limitations or failures.
- Ask for permission before production deployment.
- Do not perform destructive database changes without explicit approval.

## Local development architecture

- Use `compose.dev.yml` and `Dockerfile.dev` for local development; do not repurpose the production Dockerfile.
- The local stack consists of Nginx, PHP-FPM 8.3, MariaDB 10.11, Redis, Node.js 22, Composer 2, and Mailpit.
- Application source is bind-mounted at `/app`; `vendor`, `node_modules`, MariaDB data, and Redis data use named volumes.
- Browser access is limited to `http://127.0.0.1:8080`; Mailpit is limited to `http://127.0.0.1:8025`.
- The runtime Docker network is internal. Do not add outbound access without explicit justification and approval.

## Local commands

- Validate configuration: `docker compose -f compose.dev.yml config`
- Install PHP dependencies without Composer hooks: `docker compose -f compose.dev.yml run --rm composer install --no-interaction --prefer-dist --no-scripts`
- Install Node dependencies: `docker compose -f compose.dev.yml run --rm node ci`
- Build the default theme: `docker compose -f compose.dev.yml run --rm node run build`
- Build the Citadel theme: `docker compose -f compose.dev.yml run --rm node run build -- citadel`
- Start services: `docker compose -f compose.dev.yml up -d app nginx database redis mailpit`
- Run Artisan: `docker compose -f compose.dev.yml exec app php artisan <command>`
- Run tests: `docker compose -f compose.dev.yml exec app php artisan test`
- Stop services: `docker compose -f compose.dev.yml down`

## Local safety restrictions

- Never use production credentials, databases, customer data, API keys, email transports, or VPS endpoints locally.
- Keep gateways, provisioning extensions, telemetry, scheduled tasks, and queue workers disabled unless their behavior has been reviewed and the user explicitly requests them.
- Composer hooks include `filament:upgrade`; dependency setup must use `--no-scripts`, then run only the reviewed `php artisan package:discover --ansi` hook explicitly.
- Never run `app:upgrade`, production deployment commands, destructive migrations, `migrate:fresh`, volume deletion, or database reset commands without explicit approval.
- Do not expose MariaDB, Redis, PHP-FPM, Nginx, or Mailpit beyond the loopback bindings defined in `compose.dev.yml`.
- Do not change or overwrite custom extensions or themes during environment setup.
