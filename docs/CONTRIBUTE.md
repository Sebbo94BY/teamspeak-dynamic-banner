# CONTRIBUTE

This documentation describes, how you can change and test things and contribute to this project.


## Requirements

* [Docker](https://www.docker.com/get-started/) (or you setup a web server with PHP by your own)
* Your favourite text editor for writing code


## Getting started

Build the application:

```shell
docker compose build
```

Start the application:

```shell
docker compose up -d
```

Install the dependencies and adjust the DotEnv file for the Docker setup:

```shell
cd laravel/ && npm ci && npm run build && cd -
```

```shell
docker compose exec -it backend bash
```

```shell
/tmp/prepare-docker-setup.sh
```

```shell
exit
```

The application should be now accessible via http://localhost/.

The Nginx frontend resolves the Docker `backend` service dynamically. Rebuilding
or recreating the backend container therefore does not require a frontend
restart; the service address is refreshed automatically.

You should be also able to connect to the local TeamSpeak server test instance: [ts3server://localhost](ts3server://localhost)

Get your Server Admin token using `docker compose logs teamspeak | grep "|token="`.

The default Docker queue service starts one `queue:work` process per configured worker slot so that CPU-heavy background jobs can run in parallel. `QUEUE_WORKERS=auto` (the default) uses one worker per CPU core available to the container. Restart the worker after changing PHP code or `QUEUE_WORKERS`:

```shell
docker compose restart queue
```

If the optional Matomo worker is running, restart it as well:

```shell
docker compose --profile matomo restart queue-matomo
```

The **Administration** > **System Status** page shows the configured worker
target, active workers and available CPU cores. Queue workers are separate PHP
processes, not threads. Set an explicit `QUEUE_WORKERS` value in
`laravel/.env` when other services should retain CPU capacity; the optional
Matomo queue can be adjusted with `MATOMO_QUEUE_WORKERS` and defaults to one
worker.

After changing these values in a cached installation, refresh the Laravel
configuration before restarting the workers:

```shell
docker compose exec backend php artisan config:clear
docker compose restart queue
```


## Testing

This project uses PHPUnit for testing the application. You will find the PHPUnit tests in `laravel/tests/`.

You can run all tests by running a composer script command:

```shell
composer run phpunit-tests
```


## Code-Style

This project uses PHP-CS-Fixer for the code-style.

You can automatically fix your code-style by running a composer script command:

```shell
composer run code-style
```


## Contribute

1. Fork this repository
2. Create a new feature branch for your changes
3. Change the code and test it
4. Commit your changes to the feature branch
5. Create a pull request

If you need to run any `artisan` command, run it for example on the `backend` container:

```shell
docker compose exec backend php artisan <command>
```
