# UPDATE

This documentation describes, how you can update an existing installation of this project.


## Read release notes

First of all, you should read the release notes and understand them. You can find those here: https://github.com/Sebbo94BY/teamspeak-dynamic-banner/releases

There might be some breaking changes, which will affect your installation. Please check the release notes and do the necessary changes, if required.

> **Laravel 13 upgrade:** Session data is serialized as JSON. Existing sessions from earlier releases are invalidated, so all users, including administrators, must sign in again after the update.

## Queue worker parallelism

The queue worker setup now supports configurable parallel processing through
`QUEUE_WORKERS`. The default `QUEUE_WORKERS=auto` starts one worker per CPU
core available to the application. Queue workers are separate PHP processes,
not threads, so review memory usage before enabling a high worker count. The
default `QUEUE_RETRY_AFTER=75` leaves enough time for the 55-second image
processing deadline to finish before another worker may retry it, while
keeping failed work from remaining reserved for several minutes.

There is no database migration for this change. Existing worker commands keep
working with one worker, but they do not use the new `QUEUE_WORKERS` setting.
To enable the configured parallelism, update the process manager as follows.

### Docker Compose

Rebuild the application image and recreate the queue service so that the new
worker manager script and Compose command are loaded:

```shell
docker compose up -d --build --force-recreate queue
```

When Matomo tracking is enabled, recreate its optional queue as well:

```shell
docker compose --profile matomo up -d --build --force-recreate queue-matomo
```

Set `QUEUE_WORKERS`, `QUEUE_RETRY_AFTER` or `MATOMO_QUEUE_WORKERS` in
`laravel/.env`, then refresh the cached Laravel configuration before
recreating the services:

```shell
docker compose exec backend php artisan config:cache
```

### Supervisor

Replace a direct `php artisan queue:work ...` command with
`docker/scripts/run-queue-workers.sh default ...` and set Supervisor's
`numprocs=1`. The script is the single Supervisor-managed process and starts
the configured number of queue workers itself. Apply the same change to the
Matomo worker with the `matomo` argument when applicable. Then run:

```shell
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl restart teamspeak-dynamic-banner-worker:*
```

### systemd or another process manager

If the installation starts `php artisan queue:work` directly, change its
`ExecStart` or equivalent command to
`docker/scripts/run-queue-workers.sh default ...`. Configure the service to
stop the complete process group so that all child workers are stopped during
an update, then reload the service definition and restart the worker manager.


## Actual Update

Switch into the projects installation directory:

```shell
cd /var/www/teamspeak-dynamic-banner/laravel/
```

Fetch the latest Git tags:

```shell
git fetch --tags
```

Check on which version you are currently at (marked with a star in front of the line):

```shell
git branch
```

Checkout the latest version:

```shell
git checkout $(git describe --tags "$(git rev-list --tags --max-count=1)")
```

Confirm, that you are on the respective new version (marked with a star in front of the line):

```shell
git branch
```

If necessary, apply the necessary changes for the breaking changes from the release notes.

Ensure, you have installed the required dependencies:

```shell
npm ci --omit=dev
```

```shell
npm run build
```

```shell
composer install --optimize-autoloader --no-dev
```

Cache and optimize the application:

```shell
php artisan optimize
```

```shell
php artisan view:cache
```

Ensure, you have installed the required database schemas:

```shell
php artisan migrate
```

Seed the database with the updated defaults:

```shell
php artisan db:seed
```

Grant the web server user (e.g. `www-data`) the necessary permissions:

```shell
chown www-data:www-data -R teamspeak-dynamic-banner/
```

Next, restart all your queue workers, so that they pick up the new code:

```shell
sudo supervisorctl restart teamspeak-dynamic-banner-worker:*
```

As last step, you should also restart all your currently running instances, so that they can pick up the latest code.

It is recommended to open the **Administration** > **System Status** page in order to check, if everything is operational or needs attention.

Afterwards, your application has been successfully updated. 
