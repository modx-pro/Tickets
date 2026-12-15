# Tickets — blogging and comments for MODX Revolution 2

[![CI tests](https://github.com/modx-pro/Tickets/actions/workflows/tests.yml/badge.svg)](https://github.com/modx-pro/Tickets/actions/workflows/tests.yml)
[![Code coverage](https://img.shields.io/codecov/c/github/modx-pro/Tickets)](https://codecov.io/github/modx-pro/Tickets)
[![PHP versions](https://img.shields.io/badge/php-8.0%20%7C%208.1%20%7C%208.2-777BB4)](https://github.com/modx-pro/Tickets/actions/workflows/tests.yml)
[![Latest release](https://img.shields.io/github/v/release/modx-pro/Tickets)](https://github.com/modx-pro/Tickets/releases)
[![MODX](https://img.shields.io/badge/MODX-2.x-10243E)](https://modx.com/)
[![License: GPL-2.0](https://img.shields.io/badge/license-GPL%202.0-green)](LICENSE)

Tickets is a blogging system with threaded comments for [MODX Revolution](https://modx.com/) 2. It publishes user pages (tickets) in dedicated sections and adds front-end ticket forms, tree or flat comment threads, voting, favorites (stars), author subscriptions, file uploads with image descriptions, email notifications and author ratings. Chunks, permission policies and mail notifications are configurable in the manager and the `tickets.*` system settings.

**Documentation:** [docs.modx.pro/components/tickets](https://docs.modx.pro/components/tickets/) · **Package:** [modstore.pro](https://modstore.pro/packages/users/tickets)

Current release: **1.15.0-pl** (2026-12-15) — feature release: the front-end is rewritten in vanilla JS without jQuery (custom editor replacing markItUp, aria-live toasts, draft autosave, fetch), listings and the new-comments feed are batched, new indexes plus a `maxComments` bound for `TicketComments`, and a hardened mail queue (atomic claim, render-once). Upgrade through the package manager only — the resolver adds indexes and the queue `attempts` field; the bundled jQuery is removed, sites relying on it must load their own copy. This line targets MODX 2.x only; a MODX 3 port is planned separately (see issue tracker).

## Contents

- [Features](#features)
- [Snippets](#snippets)
- [Requirements](#requirements)
- [Installation](#installation)
- [Quick start](#quick-start)
- [Repository structure](#repository-structure)
- [Development and tests](#development-and-tests)
- [Contributing](#contributing)
- [License](#license)

## Features

- Ticket sections and tickets as resource classes with a manager UI: custom forms, tabs, comment counters, trash cleanup.
- Front-end ticket create/edit via `TicketForm`, with permissions (`section_add_children` and others), preview and JS events `tickets_before_ticket_*`.
- Comments via `TicketComments`: threaded tree or flat list (`&tree=0` with `limit`/`offset` pagination), several comment threads on one page (`.comments-thread` wrapper), guest comments where enabled.
- Comment text is sanitized through the Jevix snippet; without Jevix the save is refused (fail-closed since 1.14.2). The original text is stored in `raw` and cannot be overridden by the client.
- Voting and stars (favorites), author subscriptions (`subscribeAuthor`), author rating with configurable weights.
- File and image uploads on tickets and comments, image description editing, file delete/sort permissions enforced on the front-end.
- Email notifications to authors, reply targets and subscribers, BCC for administrators, optional mail queue with cron (`core/components/tickets/cron/mail_queue.php`).
- Cache-friendly listings through pdoTools; `TicketLatest` feed optimized for comment mode (index `comment_time` on `tickets_threads`).
- Automatic introtext (`<cut/>` handling, `tickets.autocut_text_length`) and a `<cut/>` editor button.
- Lexicons: en, ru, uk, de.

## Snippets

| Snippet | Purpose | Docs |
|---|---|---|
| `TicketForm` | Create/edit a ticket on the front-end | [docs](https://docs.modx.pro/components/tickets/snippets/ticketform) |
| `TicketComments` | Threaded or flat comments for a ticket/resource | [docs](https://docs.modx.pro/components/tickets/snippets/ticketcomments) |
| `TicketLatest` | Latest tickets or comments feed | [docs](https://docs.modx.pro/components/tickets/snippets/ticketlatest) |
| `TicketMeta` | Ticket meta block (files, stars, counters) | [docs](https://docs.modx.pro/components/tickets/snippets/ticketmeta) |
| `getTickets` | Ticket list, usually via `pdoPage` | [docs](https://docs.modx.pro/components/tickets/snippets/gettickets) |
| `getTicketsSections` | Ticket sections list | [docs](https://docs.modx.pro/components/tickets/snippets/getticketssections) |
| `getComments` | Comments list | [docs](https://docs.modx.pro/components/tickets/snippets/getcomments) |
| `getStars` | Favorite (starred) tickets | [docs](https://docs.modx.pro/components/tickets/snippets/getstars) |
| `subscribeAuthor` | Subscribe/unsubscribe to an author | [docs](https://docs.modx.pro/components/tickets/snippets/subscribeauthor) |

Snippet properties are editable in the manager (snippet properties window) and documented per snippet above.

## Requirements

- **MODX Revolution 2.x** (CI installs 2.8.8-pl)
- **PHP 8.0+** (CI matrix: 8.0, 8.1, 8.2)
- [pdoTools](https://github.com/modx-pro/pdoTools) for MODX 2 — used by the list snippets
- [Jevix](https://modstore.pro/packages/users/jevix) snippet — required to save comments since 1.14.2 (fail-closed)
- Optional: FormIt for `TicketFormit` validation

## Installation

1. Install the transport package from [modstore.pro](https://modstore.pro/packages/users/tickets) or download `tickets-*.transport.zip` from [GitHub Releases](https://github.com/modx-pro/Tickets/releases). In the manager: **Extras → Installer**, upload and install.
2. Clear the MODX cache.
3. Create a Tickets section in the tree, set up permissions, then place the snippets on templates/resources — see [Quick start](https://docs.modx.pro/components/tickets/quick-start) in the documentation.

## Quick start

Front-end ticket form and comment thread on a ticket page:

```modx
[[!TicketForm]]
[[!TicketComments]]
```

Latest tickets feed:

```modx
[[!TicketLatest? &limit=`5` &fastMode=`1` &action=`tickets` &tpl=`tpl.Tickets.ticket.latest`]]
```

Ticket list with pagination (pdoTools `pdoPage` wrapper):

```modx
[[!pdoPage? &element=`getTickets`]]
[[!+page.nav]]
```

## Repository structure

```text
_build/                          transport build scripts, properties, resolvers
assets/components/tickets/       web and manager JS/CSS
core/components/tickets/
  controllers/                   manager controllers
  cron/                          mail queue, rating rebuild, vote cleanup
  elements/                      chunks, plugin, snippets, templates
  lexicon/                       en, ru, uk, de
  model/                         xPDO classes and schema
  processors/                    mgr and web processors
  tests/                         PHPUnit unit/integration/smoke tests
```

## Development and tests

Build a transport package against a local MODX 2 core:

```bash
php -r '$_SERVER["MODX_BASE_PATH"] = "/path/to/modx/"; require "_build/build.transport.php";'
```

Tests follow the pdoTools3 layout (`composer.json` + `phpunit.xml.dist` inside the component, suites Unit/Integration, coverage via pcov + Codecov):

```bash
cd core/components/tickets
composer install
composer test              # unit tests (no MODX/DB needed)
composer test:coverage     # unit tests with coverage report
MODX_TEST_BASE=/path/to/modx/ composer test:integration   # integration + smoke, needs installed MODX with Tickets
```

CI (`.github/workflows/tests.yml`) runs PHP lint, unit tests, integration install (MODX 2.8.8 + MySQL 8, with pdoTools and Jevix), smoke and regression-flow tests for all snippets, an HTTP smoke of `action.php` CSRF protection, and a coverage job (PHP 8.2) on PHP 8.0–8.2. Release builds are produced by `.github/workflows/release.yml` on version tags.

## Contributing

Open pull requests against [modx-pro/Tickets](https://github.com/modx-pro/Tickets). Use conventional commits. Prefer one issue → one PR. Security fixes are backported to this MODX 2 line; new features targeting MODX 3 belong to the port effort.

## Links

- Repository: https://github.com/modx-pro/Tickets
- Documentation: https://docs.modx.pro/components/tickets/
- Package: https://modstore.pro/packages/users/tickets
- Issues: https://github.com/modx-pro/Tickets/issues
- Latest release: https://github.com/modx-pro/Tickets/releases/latest
- Changelog: [`core/components/tickets/docs/changelog.txt`](core/components/tickets/docs/changelog.txt)
- Community note (RU): https://modx.pro/components/25646

## License

GPL-2.0. See [`LICENSE`](LICENSE) (also [`core/components/tickets/docs/license.txt`](core/components/tickets/docs/license.txt)).

Original author: Vasiliy Naumkin. Maintained under [modx-pro](https://github.com/modx-pro).
