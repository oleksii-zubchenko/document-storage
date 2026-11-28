# Document Storage

A Laravel application for temporary PDF and DOCX storage. It provides AJAX uploads with progress and validation feedback, a paginated document list, and manual deletion with confirmation. Documents become eligible for automatic deletion 24 hours after upload. The upload limit is 10 MiB (10,485,760 bytes).

## Stack and architecture

- Laravel 12, PHP 8.2, Apache, and MySQL 8.4 with InnoDB
- Blade, Bootstrap 5, jQuery, and Vite production assets
- RabbitMQ 4.2 via php-amqplib and a separate Laravel scheduler process

Uploads are validated by content-derived MIME type, filename extension, and size. Files use server-generated names on the private local disk under `storage/app/private`. MySQL holds the document metadata and expiration timestamps. The web and scheduler containers share the same document volume.

Manual and scheduled deletions use the same service. A row lock coordinates competing deletions, and the document metadata change and `document.deleted` outbox insert share a database transaction. A filesystem deletion error rolls back the database changes.

## Project structure

- `app/Http/`, `resources/` and `routes/web.php` contain the upload and document management UI, endpoints, and validation.
- `app/Models/`, `app/Services/` and `database/migrations/` contain the document storage, outbox, and RabbitMQ implementation.
- `app/Console/Commands/` and `routes/console.php` define the background commands and schedule.
- `compose.yaml`, `Dockerfile` and `docker/` define the container setup. `tests/` contains the PHPUnit suite and fixtures.

See [AI_PROMPTS.md](AI_PROMPTS.md) for the project’s AI prompt history and development decisions.

## Docker setup (recommended)

Install Docker Desktop or Docker Engine with Compose. Run either setup from the repository root. Both generate a Laravel key and three independent passwords, preserve an existing `.env.docker`, and keep the generated values out of terminal output.

### Windows PowerShell

```powershell
if (-not (Test-Path -LiteralPath '.env.docker')) {
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        function New-DocumentStorageRandomBytes {
            $bytes = New-Object byte[] 32
            $rng.GetBytes($bytes)
            return ,$bytes
        }

        $appKey = 'base64:' + [Convert]::ToBase64String((New-DocumentStorageRandomBytes))
        $dbPassword = [BitConverter]::ToString((New-DocumentStorageRandomBytes)).Replace('-', '').ToLowerInvariant()
        $rootPassword = [BitConverter]::ToString((New-DocumentStorageRandomBytes)).Replace('-', '').ToLowerInvariant()
        $rabbitPassword = [BitConverter]::ToString((New-DocumentStorageRandomBytes)).Replace('-', '').ToLowerInvariant()

        $settings = Get-Content -LiteralPath '.env.docker.example' |
            ForEach-Object {
                switch ($_) {
                    'APP_KEY=' { "APP_KEY=$appKey" }
                    'DB_PASSWORD=' { "DB_PASSWORD=$dbPassword" }
                    'MYSQL_ROOT_PASSWORD=' { "MYSQL_ROOT_PASSWORD=$rootPassword" }
                    'RABBITMQ_PASSWORD=' { "RABBITMQ_PASSWORD=$rabbitPassword" }
                    default { $_ }
                }
            }

        $file = [IO.File]::Open(
            (Join-Path (Get-Location).Path '.env.docker'),
            [IO.FileMode]::CreateNew,
            [IO.FileAccess]::Write
        )
        try {
            $writer = [IO.StreamWriter]::new($file)
            try { $settings | ForEach-Object { $writer.WriteLine($_) } }
            finally { $writer.Dispose() }
        }
        finally { $file.Dispose() }
    }
    finally {
        $rng.Dispose()
        Remove-Item Function:New-DocumentStorageRandomBytes -ErrorAction SilentlyContinue
        Remove-Variable appKey,dbPassword,rootPassword,rabbitPassword,settings -ErrorAction SilentlyContinue
    }
}

docker compose --env-file .env.docker config --quiet
if ($LASTEXITCODE -ne 0) { throw 'Compose configuration validation failed.' }

docker compose --env-file .env.docker build web
if ($LASTEXITCODE -ne 0) { throw 'The web image build failed.' }

docker compose --env-file .env.docker up -d
if ($LASTEXITCODE -ne 0) { throw 'Compose startup failed. Check the service logs.' }

docker compose --env-file .env.docker ps -a
```

### Linux and macOS (Bash)

This setup requires the `openssl` command.

```bash
(
  set -euo pipefail
  if [ ! -e .env.docker ]; then
    umask 077
    app_key="base64:$(openssl rand -base64 32)"
    db_password="$(openssl rand -hex 32)"
    root_password="$(openssl rand -hex 32)"
    rabbit_password="$(openssl rand -hex 32)"

    set -C
    tr -d '\r' < .env.docker.example | sed \
      -e "s|^APP_KEY=$|APP_KEY=$app_key|" \
      -e "s|^DB_PASSWORD=$|DB_PASSWORD=$db_password|" \
      -e "s|^MYSQL_ROOT_PASSWORD=$|MYSQL_ROOT_PASSWORD=$root_password|" \
      -e "s|^RABBITMQ_PASSWORD=$|RABBITMQ_PASSWORD=$rabbit_password|" \
      > .env.docker
  fi

  docker compose --env-file .env.docker config --quiet
  docker compose --env-file .env.docker build web
  docker compose --env-file .env.docker up -d
  docker compose --env-file .env.docker ps -a
)
```

Open [http://127.0.0.1:8080](http://127.0.0.1:8080). If the port is occupied, change both `APP_PORT` and `APP_URL` in `.env.docker`. Set `NOTIFICATION_EMAIL` if an external consumer uses the recipient carried by the event.

Compose builds the Vite bundle into the web image. MySQL must pass an application-account TCP health check before the one-shot `migrate` service runs. An exit code of zero from `migrate` is expected. The web app and scheduler start after migrations succeed. First-time MySQL initialization can take several minutes.

```powershell
docker compose --env-file .env.docker logs --tail 100 mysql migrate rabbitmq scheduler
docker compose --env-file .env.docker exec scheduler php artisan schedule:list
```

To stop the stack and keep its named document, MySQL, and RabbitMQ volumes, run the following command.

```powershell
docker compose --env-file .env.docker down
```

Database and broker credentials provisioned on first startup persist in those volumes. Changing the environment file alone does not rotate those credentials. Keep `.env.docker` private and retain its app key across restarts. Docker uses its own environment file and volumes, so the existing OpenServer `.env` and local storage can be used independently.

## Manual installation

Use PHP 8.2 with Laravel’s required extensions, including Fileinfo, sockets, and PDO MySQL, plus Composer 2, Node.js 24 with npm, MySQL 8.4, and RabbitMQ. Create an InnoDB-backed application database and a dedicated MySQL account with access to it. Create a dedicated RabbitMQ account and vhost with permission to declare the queue and publish to it. [RabbitMQ access control](https://www.rabbitmq.com/docs/access-control)

For a fresh local setup, copy the template and install dependencies. Keep your existing `.env` and app key if OpenServer is already configured.

```powershell
if (-not (Test-Path -LiteralPath '.env')) { Copy-Item .env.example .env }
composer install
npm ci
npm run build
```

Set the following in the local `.env`.

| Setting | Local configuration |
| --- | --- |
| `APP_URL` | The URL served by OpenServer or Laravel’s local server |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT` | `mysql`, the MySQL host, and its port |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The application database and dedicated account |
| `RABBITMQ_HOST`, `RABBITMQ_PORT`, `RABBITMQ_USER`, `RABBITMQ_PASSWORD`, `RABBITMQ_VHOST` | The broker address and dedicated account settings |
| `RABBITMQ_QUEUE`, `NOTIFICATION_EMAIL` | Queue name, normally `document.deleted`, and the event recipient |

Generate the app key on a fresh installation, run migrations, and start the local web server if you are using it instead of OpenServer.

```powershell
# Run key:generate only when APP_KEY is empty.
php artisan key:generate
php artisan migrate
php artisan serve
```

For OpenServer, point the site’s document root at `public/`. Ensure PHP can write to `storage/` and `bootstrap/cache/`. Set `upload_max_filesize=12M` and `post_max_size=16M` in the web PHP runtime and allow the full multipart body through any proxy.

## Scheduler, RabbitMQ, and retries

For a manual install, run `php artisan schedule:work` in a separate terminal or invoke `php artisan schedule:run` every minute through the host scheduler. Docker runs `schedule:work` in the scheduler service. Both tasks run every minute with overlap protection.

- `documents:delete-expired` removes eligible files and their metadata and records the deletion event.
- `outbox:publish` selects up to 50 due events per run and rechecks each row under a lock. It sends persistent JSON messages with mandatory routing and waits for RabbitMQ publisher confirms before setting `published_at`. Failed attempts become eligible again after 1, 2, 4, 8, 16, 32, then 60 minutes, with later retries capped at 60 minutes.

Delivery is at least once. Consumers should deduplicate by the stable `event_id`, since a publish can succeed before the outbox update commits. The repository publishes deletion events and leaves notification delivery to an external consumer.

## Testing

With development dependencies installed, build assets and run PHPUnit. The test suite uses in-memory SQLite and mocks RabbitMQ in the publisher tests. Enable `pdo_sqlite` and GD in the test CLI runtime.

```powershell
npm run build
php artisan test
```

- **Automated suite:** The reported run passed 17 tests with 84 assertions.
- **Live Docker HTTP:** Valid PDF and DOCX uploads returned `201`. Unsupported types, extension mismatches, a file one byte above the limit, and a missing file returned `422` with the expected messages.
- **Live deletion lifecycle:** Manual deletion and automatic expiration both removed the database rows and files. Each produced one outbox record and one observed delivery to RabbitMQ.
- **Browser automation:** Desktop Chrome and Edge were tested against the Docker app at 320–1440 CSS pixels, using mobile and tablet viewport and touch emulation. Checks included the file chooser trigger, AJAX validation, responsive table overflow and its hint, and delete modal focus restoration. Native Android and iOS devices, Safari, Firefox, and Samsung Internet were outside this test coverage.

## Known limitations

- Document management routes are shared and have no user-level access control. Keep the app on loopback or behind a trusted access boundary.
- Cleanup depends on the scheduler. A crash or failed compensation between filesystem and database operations can leave an orphaned file, and scheduled cleanup scans database rows.
- Fileinfo can classify some genuine DOCX packages differently across runtimes. The application rejects files whose detected type and extension do not match its allowlist.
- The SQLite suite does not verify MySQL’s row locking or concurrent worker behavior. Live broker checks covered successful delivery. Broker outages and consumer-side deduplication were outside those checks.
