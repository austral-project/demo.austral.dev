# Austral Skeleton

[![Version](https://img.shields.io/packagist/v/austral/skeleton?label=version)](https://packagist.org/packages/austral/skeleton)
[![CI](https://github.com/austral-project/skeleton/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/skeleton/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/skeleton/php?version=4.x-dev)](https://packagist.org/packages/austral/skeleton)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/skeleton)](LICENSE)

Starter project for a new Austral application: back office, website and Docker setup, ready to run.

> **Work in progress.** This skeleton is being built for Austral 4.0 and has not been released yet: it installs the
> `4.x-dev` branches of the bundles. It replaces the former [sandbox](https://github.com/austral-project/sandbox)
> project.

> This project is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

## What it provides

- A Symfony 7.4 application with the Austral back office: `admin-bundle`, `security-bundle`, `design-bundle`, and
  `log-bundle`, `email-bundle`, `cache-bundle`, `domain-bundle`. Their configuration, entities, `package.json` and
  `webpack.config.mjs` are written by the [Austral recipes](https://github.com/austral-project/recipes) (Symfony
  Flex) when the project is created.
- The firewall of the back office (`config/packages/security.yaml`): login form with CSRF, login throttling,
  "remember me" and logout.
- A Docker setup on the Austral images ([docker-php](https://github.com/austral-project/docker-php),
  [docker-nginx](https://github.com/austral-project/docker-nginx)): `Dockerfile`, `compose.yaml` with MariaDB. It
  also lets you work without PHP installed on your machine.

The website is not installed at the start: `composer require austral/website-bundle` adds it, with `seo-bundle` and
`content-block-bundle` (see [Optional bundles](#optional-bundles)).

## Requirements

Two ways to work, pick one:

- **With PHP on your machine**: PHP 8.4 or higher, [Composer](https://getcomposer.org), Node.js 22.18 / 24.11 or
  higher, and a database supported by Doctrine (MariaDB / MySQL or PostgreSQL).
- **With Docker only**: Docker with Compose v2. PHP, Composer, Node.js and MariaDB run in containers
  ([australproject/php](https://github.com/austral-project/docker-php) has Composer).

## Install with PHP

```bash
composer create-project austral/skeleton my-project 4.x-dev
cd my-project
```

Symfony Flex runs the [Austral recipes](https://github.com/austral-project/recipes): configuration in `config/`,
entities in `src/Entity/`, `package.json` and `webpack.config.mjs`. Each recipe lists its next steps at the end of
the installation. The firewall of the back office is already written, and `config/routes/scheb_2fa.yaml`, created by the
recipe of scheb/2fa-bundle, is not needed: delete it.

1. Set the database and the environment of the site in `.env.local` (never committed):

   ```dotenv
   DATABASE_URL="mysql://user:password@127.0.0.1:3306/my_project?serverVersion=11.4.0-MariaDB&charset=utf8mb4"
   AUSTRAL_HTTP_ENV=local
   ```

   - SQLite is enough for a quick try: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/data.db"`.
   - `AUSTRAL_HTTP_ENV` is `prod` by default: the search engines can then index the site. Set another value on every site
     that is not the production.

2. Create the tables, with a first migration of the project (commit it):

   ```bash
   php bin/console doctrine:database:create       # not with SQLite
   php bin/console doctrine:migrations:diff
   php bin/console doctrine:migrations:migrate
   ```

3. Build the styles and scripts of the back office:

   ```bash
   npm install
   npm run build        # npm run watch while developing
   ```

4. Create the first administrator, then the roles that he gives to the others:

   ```bash
   php bin/console austral:security:user --email=you@example.com --root --create
   php bin/console austral:admin:roles
   ```

5. Start a web server on `public/` (for example `symfony serve`) and open `/austral-admin`.

## Install with Docker only

The commands below run PHP and Node.js in containers, on the project folder: the files they write (`vendor/`,
`migrations/`...) belong to your user.

```bash
# PHP and Composer of the Austral image, on the current folder
alias austral-php='docker run --rm -it -u "$(id -u):$(id -g)" -v "$PWD":/work -w /work australproject/php:8.4'

austral-php composer create-project austral/skeleton my-project 4.x-dev
cd my-project
```

1. Write the secrets of `compose.yaml` in `.env.docker.local` (ignored by git and by the Docker build; the defaults
   are in `.env.docker`):

   ```bash
   printf 'APP_SECRET=%s\nDATABASE_PASSWORD=%s\nAUSTRAL_HTTP_ENV=local\n' "$(openssl rand -hex 16)" "$(openssl rand -hex 12)" > .env.docker.local
   ```

2. Start the database, and point the console of the project to it in `.env.local` (used by the commands run on the
   folder, never by the images):

   ```bash
   alias dc='docker compose --env-file .env.docker --env-file .env.docker.local'
   dc up -d database

   . ./.env.docker.local
   echo "DATABASE_URL=\"mysql://austral:$DATABASE_PASSWORD@database:3306/austral?serverVersion=11.4.0-MariaDB&charset=utf8mb4\"" >> .env.local
   ```

   Do not `export` these variables (nor `set -a`): Docker Compose gives the exported variables of the shell priority
   over the `--env-file` files.

3. Generate the first migration of the project (commit it), with the console on the network of the database
   (`<COMPOSE_PROJECT_NAME>_default`, `austral_default` by default):

   ```bash
   docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/work -w /work --network austral_default \
     australproject/php:8.4 php bin/console doctrine:migrations:diff --no-interaction
   ```

4. Build and start the project: the `php` container applies the migrations at every start
   (`script-auto/run.sh`, run by the entrypoint of `australproject/php`).

   ```bash
   dc up -d --build
   dc exec -u www-data php php bin/console austral:security:user --email=you@example.com --root --create
   dc exec -u www-data php php bin/console austral:admin:roles
   ```

5. Open http://localhost:8080/austral-admin (`HTTP_PORT` in `.env.docker.local` if the port is taken).

The styles and scripts of the back office are built in the image: `npm` is only needed on the folder to develop them
(`docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/work -w /work node:24-alpine sh -c "npm install && npm run watch"`).

## Demo account

`php bin/console app:install` creates the site and the account that every visitor of the back office shares, with its group
"Démo". Its login and its password are public, the login page shows them: they are in the parameter `app.demo_account`
(`config/services.yaml`), the only place to change them. Never put a real password there.

- Run the command again at any time, before or after `austral:admin:roles` and the creation of your own account: the rights
  of the group and the password of the demo account are given back, the visitors stay logged in.
- The rights of the group are in `App\Demo\DemoAccountInstaller`. Accounts, groups, roles, domains, configuration, API
  tokens, errors, sending of emails, components of the blocks, protection of the URLs by password and "delete all" are closed.
- In "My account", the visitors change the names, the language and the theme only. The login, the email, the password, the
  two-factor authentication, the passkeys and the MCP tokens are refused (`App\EventListener\DemoAccountListener`). The
  other accounts keep everything.
- Create your own root account with `austral:security:user` ([Root account](#root-account)), with another login than the one of the demo. The visitors do
  not see it: the activity and the trash show them the actions of the demo account only.
- 5 wrong passwords in 15 minutes block the demo account for the address that sent them only. Behind a reverse proxy,
  `SYMFONY_TRUSTED_PROXIES` is needed (see below): without it, every visitor has the same address.

## API

The contents of the site are given in JSON by austral/api-bundle, read only, under `/api/v1`:

| Resource | Content |
|----------|---------|
| `recipes`, `recipes/{id}` | filters `category` (id), `level` (`easy`, `hard`) and `search`; one: ingredients, preparation, tags |
| `articles`, `articles/{id}` | one: its blocks |
| `workshops`, `workshops/{id}` | one: its recipes and its sessions to come, with the seats left; never the bookings |
| `chefs`, `chefs/{id}` | one: the biography |
| `categories` | those with published recipes |
| `pages`, `tree`, `config`, `redirections`, `domains` | resources of api-bundle |

`?language=fr` or `en`. Every request needs a token (`php bin/console austral:api:token:create "Name"`, or the module "API tokens"
of the back office). The drafts need a token with `--preview`. The module "Explore the API" of the back office tries them without token; the visitors have
it too, on the published content only.

A resource is a class of `App\Api`; `App\Api\ContentNormalizer` has the data that the lists and the blocks share. A new component
is in the API when its template of the channel `api` is `true` (`App\Website\ComponentInstaller`).

## The two copies online

Online, the same images run twice. Without `APP_DEMO_COPY` (development), there is one copy, which does everything.

| `APP_DEMO_COPY` | Seen by | Database and files |
|-----------------|---------|--------------------|
| `showcase` | everyone | created by `app:install`; the pages only read them, MariaDB refuses their writes |
| `workshop` | the visitors who entered the back office | replaced by those of the showcase every hour |

- One address: the reverse proxy sends to the workshop the path of the back office and the requests with the cookie
  `austral_demo`, given at the login and removed at the logout (`App\EventListener\DemoCopyListener`). It gives no right.
- `php bin/console app:demo:reset`, every hour in the workshop, closes this copy, copies the tables and the files of the
  showcase, removes the sessions, moves the dates to the current day, opens the copy and checks two pages. When it fails, the
  copy stays closed until the next run, which starts again from the beginning.
- The reset needs both databases on the same MariaDB server, with a user who can read the first one, and:

| Variable | Value |
|----------|-------|
| `APP_DEMO_REFERENCE_DATABASE` | database of the showcase |
| `APP_DEMO_REFERENCE_DIR` | folder with the `uploads`, `thumbnail`, `storage` and `share` of the showcase |
| `APP_DEMO_CHECK_URL` | web server of the workshop, e.g. `http://nginx-workshop` (optional) |

- `app:install --reset-dates`, every night in the showcase: the workshops are always to come.
- Your root account is created in the showcase, the only copy that is not replaced, then protected in the workshop, where the
  back office is: see below.

### Root account

A root account must protect its login (`austral_security.two_factor.required_roles`): at its first login, the back office asks
for an authenticator application or a passkey, and opens nothing else before. The computer can then log in with the passkey of a
phone (button "My phone"). The login page shows these buttons to everyone, the demo account has no access to these settings.

1. Set `AUSTRAL_TWO_FACTOR_KEY` (`openssl rand -base64 32`), and keep it.
2. In the showcase: `php bin/console austral:security:user --email=you@example.com --root --create`.
3. In the workshop: `php bin/console app:demo:reset`, which copies the account.
4. Log in and add the application or the passkey **at once**: until then, the password alone is enough.

The reset keeps the names, the login, the password, the two-factor authentication and the passkeys that the root accounts have in
the workshop (`App\Demo\RootAccountKeeper`). The right to be root, the account being active and its avatar come from the
showcase: a root account made in the workshop disappears, and one removed from the showcase is removed everywhere.

Access lost: `austral:security:two-factor --email=... --reset`, `austral:security:passkey ... --remove` or
`austral:security:user --email=... --password` **in the workshop**. In the showcase they change nothing for an account that is
already in the workshop.

## Docker images and deployment

The `Dockerfile` builds two images from the same build of the project, without the dev packages:

| Target | Image | Content |
|--------|-------|---------|
| `php`   | `australproject/php:8.4`   | PHP-FPM, the code, `vendor/`, the built assets |
| `nginx` | `australproject/nginx:1.28` | the `public/` folder only, PHP requests sent to `php:9900` |

```bash
docker build --target php   -t my-project-php   .
docker build --target nginx -t my-project-nginx .
```

`compose.yaml` runs them with MariaDB; the database, `public/uploads`, `public/thumbnail` and `storage` (private files)
are volumes. On a server:

- copy the project (git) and create `.env.docker.local` there, with its own secrets;
- `docker compose --env-file .env.docker --env-file .env.docker.local up -d --build`;
- set `DEFAULT_URI` to the public URL of the site;
- set `AUSTRAL_HTTP_ENV` to another value than `prod` (the default) on a site that is not the production: the search
  engines can index the site otherwise;
- set `AUSTRAL_TWO_FACTOR_KEY` (`openssl rand -base64 32`) with the two-factor authentication, and keep it: another key
  resets the two-factor authentication of the users;
- behind a reverse proxy that terminates TLS (Traefik, Caddy...), set `HTTPS=auto` and `SYMFONY_TRUSTED_PROXIES` to the
  network of the proxy as the `nginx` container sees it (`docker network inspect <network>`, e.g. `172.20.0.0/16`), never to
  every address (`0.0.0.0/0`): a visitor could then choose his own address. The back office needs them, and so do the
  bookings of the site: without `HTTPS=auto`, the CSRF protection refuses the forms sent in HTTPS; without the network,
  every visitor has the address of the proxy, and they share the 10 bookings by 15 minutes of the limiter. `compose.yaml`
  gives the network to Symfony, and to Nginx (`REAL_IP_FROM`), which gives the address of the visitor to PHP;
- `TZ` (`Europe/Paris` by default) is the time zone of the dates of the site too (`APP_TIMEZONE`, in `.env` without Docker):
  a session cannot be booked any more once it has started at this time. The dates are saved without time zone: do not
  change it on a site that has sessions;
- set `SCRIPT_AUTO=0` on any other service built from the `php` image (worker, cron): replicas would each run the
  migrations.

Each service accepts the variables of its image (PHP and FPM limits, OPcache, Nginx...): see the README of
[docker-php](https://github.com/austral-project/docker-php) and
[docker-nginx](https://github.com/austral-project/docker-nginx).

## Optional bundles

| Bundle | Install |
|--------|---------|
| Website: pages, SEO, content blocks | `composer require austral/website-bundle` |
| Notifications and real time (Mercure) | `composer require austral/notify-bundle` |
| Pictograms and graphic library | `composer require austral/graphic-items-bundle` |
| MCP server of the back office | `composer require austral/mcp-bundle` |
| Elasticsearch | `composer require austral/elastic-search-bundle` |

Each recipe writes its configuration and lists its next steps.

## Quality

```bash
composer cs        # PHP-CS-Fixer, 2-space indentation; composer cs-fix changes the files
composer phpstan   # phpstan.dist.neon, level 5
composer test
composer check     # the three
```

The configuration is the one of the Austral bundles. The files created by the recipes of Symfony use 4 spaces: run
`composer cs-fix` once on a new project.

## Documentation

The full documentation will be available at https://austral.dev.

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
