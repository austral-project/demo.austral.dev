# Austral Demo

[![Image](https://github.com/austral-project/demo.austral.dev/actions/workflows/image.yml/badge.svg?branch=4.x)](https://github.com/austral-project/demo.austral.dev/actions/workflows/image.yml)
[![Docker](https://img.shields.io/docker/v/australproject/demo-php?label=docker&sort=semver)](https://hub.docker.com/r/australproject/demo-php)
[![PHP](https://img.shields.io/badge/php-%E2%89%A5%208.4-777bb4)](https://www.php.net/releases/8.4/)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/demo.austral.dev)](LICENSE)

"La Table d'Austral", the public demo of Austral 4, online at [demo.austral.dev](https://demo.austral.dev): a cooking
website to try, back office included, reset every hour.

> This project is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.
> To start your own project, use the [skeleton](https://github.com/austral-project/skeleton).

## What it contains

- The website of a cooking school, in French and in English: recipes, articles, workshops with their bookings, chefs, and pages
  made of content blocks (`website-bundle`, `content-block-bundle`). The address without language (`/`) goes to `/fr` when the
  browser prefers French, to `/en` otherwise; it is also the default language of the search engines (`app.site.languages`).
- The back office of these contents, with an account shared by the visitors ([Demo account](#demo-account)), the activity log,
  the trash, the errors, the pictograms and the notifications.
- The same contents in JSON, with `api-bundle` ([API](#api)).
- The entities of the site (`src/Entity/`), their modules in the back office (`src/Admin/`) and their pages
  (`templates/website/`).
- The contents created by `app:install`, in YAML files (`content/`), with the title, the description and the sharing texts and image
  of each page ([SEO](#seo)).
- `app:demo:reset`, which gives the visitors a new copy every hour ([The two copies online](#the-two-copies-online)).
- A Docker setup on the Austral images ([docker-php](https://github.com/austral-project/docker-php),
  [docker-nginx](https://github.com/austral-project/docker-nginx)): `Dockerfile`, `compose.yaml` with MariaDB.

## Requirements

Two ways to work, pick one:

- **With PHP on your machine**: PHP 8.4 or higher with a `memory_limit` of 512M, [Composer](https://getcomposer.org),
  Node.js 22.18 / 24.11 or higher, and MariaDB.
- **With Docker only**: Docker with Compose v2. PHP, Composer, Node.js and MariaDB run in containers.

## Install with PHP

```bash
git clone https://github.com/austral-project/demo.austral.dev.git
cd demo.austral.dev
composer install
npm install && npm run build        # npm run watch while developing
```

1. Write the local settings in `.env.local` (never committed):

   ```dotenv
   DATABASE_URL="mysql://user:password@127.0.0.1:3306/austral_demo?serverVersion=11.4.0-MariaDB&charset=utf8mb4"
   AUSTRAL_HTTP_ENV=local
   # Needed by the root account: openssl rand -base64 32
   AUSTRAL_TWO_FACTOR_KEY=
   ```

   `AUSTRAL_HTTP_ENV` is `prod` by default: the search engines can then index the site, and `app:install` refuses `--host`.

2. Create the tables, the roles, then the site with its contents and the demo account:

   ```bash
   php bin/console doctrine:database:create
   php bin/console doctrine:migrations:migrate --no-interaction
   php bin/console austral:admin:roles
   php bin/console app:install --host=localhost
   php bin/console austral:cache:rebuild
   ```

   `--host` is the host of the site on this environment, without port. An unknown host is redirected to
   https://demo.austral.dev.

3. Start a web server on `public/` (for example `symfony serve`) and open `/fr`, or `/austral-admin` for the back office: the
   login page shows the demo account.

Your own account, with all the rights, is optional. At its first login, it must add an authenticator application or a passkey
([Root account](#root-account)):

```bash
php bin/console austral:security:user --email=you@example.com --root --create
```

## Install with Docker only

```bash
git clone https://github.com/austral-project/demo.austral.dev.git
cd demo.austral.dev
```

1. Write the secrets of `compose.yaml` in `.env.docker.local` (ignored by git and by the Docker build; the defaults
   are in `.env.docker`):

   ```bash
   printf 'APP_SECRET=%s\nDATABASE_PASSWORD=%s\nAUSTRAL_TWO_FACTOR_KEY=%s\nAUSTRAL_HTTP_ENV=local\n' \
     "$(openssl rand -hex 16)" "$(openssl rand -hex 12)" "$(openssl rand -base64 32)" > .env.docker.local
   ```

   Do not `export` these variables: Docker Compose gives the exported variables of the shell priority over the `--env-file`
   files.

2. Build and start the project: the `php` container applies the migrations at every start (`script-auto/run.sh`, run by the
   entrypoint of `australproject/php`). The styles and scripts are built in the image.

   ```bash
   alias dc='docker compose --env-file .env.docker --env-file .env.docker.local'
   dc up -d --build
   ```

3. When the migrations are done (`dc logs php`), create the roles, then the site with its contents and the demo account:

   ```bash
   dc exec -u www-data php php -d memory_limit=512M bin/console austral:admin:roles
   dc exec -u www-data php php -d memory_limit=512M bin/console app:install --host=localhost
   dc exec -u www-data php php -d memory_limit=512M bin/console austral:cache:rebuild
   ```

4. Open http://localhost:8080/fr, or http://localhost:8080/austral-admin for the back office (`HTTP_PORT` in
   `.env.docker.local` if the port is taken).

## Demo account

`php bin/console app:install` creates the site and the account that every visitor of the back office shares, with its group
"Démo". Its login and its password are public, the login page shows them: they are in the parameter `app.demo_account`
(`config/services.yaml`), the only place to change them. Never put a real password there.

- Run the command again at any time, before or after `austral:admin:roles` and the creation of your own account: the rights
  of the group and the password of the demo account are given back, the visitors stay logged in.
- The rights of the group are in `App\Demo\DemoAccountInstaller`. Accounts, groups, roles, domains, configuration, API
  tokens, errors, sending of emails, components of the blocks, protection of the URLs by password and "delete all" are closed.
- In "My account", the visitors change the names, the language and the theme only. The login, the email, the password, the
  avatar, the two-factor authentication, the passkeys and the MCP tokens are refused (`App\EventListener\DemoAccountListener`). The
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

## SEO

- `content/seo.yaml` has the title, the description and what the social networks show of each page, in the two languages. Its images
  (1200 x 630) are in `assets/content/social/`. `app:install` writes them in the URLs (`App\Website\SeoInstaller`), where the back office
  shows them: only the fields that are empty, also on a site already installed.
- A page created in the back office without these values has its summary as description, and its image for the social networks.
- The site is out of the search engines: `noindex, nofollow`, set on its domain (`App\Website\SiteInstaller`), so its sitemap is empty.
  With `AUSTRAL_HTTP_ENV=prod`, `robots.txt` stays open: the robots read this setting, and the social networks show the pages shared.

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

## Audience

The visits are counted by [Plausible](https://plausible.io), without cookie, only with `PLAUSIBLE_KEY`: the key of its script, `pa-...`
in `https://plausible.io/js/pa-....js`. It is empty in the repository, and the pages then have no script. Set it on the production
only, in `.env.local` or `.env.docker.local`.

- On the site (`templates/design/audience.html.twig`), the pages loaded in AJAX by the design system are counted too, as those of
  the back button; an anchor is not another page.
- In the back office (`templates/admin/demo/audience.html.twig`), only the event `Administration ouverte` is sent, once by tab, with the
  demo account: never the pages, the forms nor the links. Create the goal of the same name in Plausible.
- The scripts have the nonce of the Content Security Policy, and `connect-src` allows `https://plausible.io`
  (`config/packages/austral_http.yaml`).

## Booking form and robots

The booking form of a workshop is protected by the antispam protection of austral/form-bundle, without external service: a hidden
field, a minimum delay, and a box to tick, which starts a proof of work in the browser. A booking needs JavaScript.

- The settings are the option `antispam` of `App\Form\BookingRequestType`: `'display' => 'invisible'` removes the box. Those of every
  form are in `config/packages/austral_form.yaml`; the protection is off in the tests.
- The bookings of an address are limited by the limiter `booking` (`config/packages/rate_limiter.yaml`), not by the protection.
- The submissions refused are in the back office (austral/log-bundle), without their content; the demo account does not see them.
- Online, only the workshop has the form: the showcase sends the visitors to the back office first.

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

## Quality

```bash
composer cs        # PHP-CS-Fixer, 2-space indentation; composer cs-fix changes the files
composer phpstan   # phpstan.dist.neon, level 5
composer test
composer check     # the three
```

The configuration is the one of the Austral bundles.

## Documentation

The full documentation is available at https://doc.austral.dev.

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
