# Signalist

**Your RSS sources, summarized into one weekly email.**

Signalist collects the RSS/Atom feeds you choose, writes a short AI summary of the
best new articles, and sends one digest every Monday morning — with links to
read further. Every edition is archived in the app.

Audience: individual freelancers, consultants and creators who follow a handful
of sources and want a weekly signal instead of a daily inbox.

> **Status:** local MVP, not deployed. The whole journey works locally with real
> summaries; Stripe checkout and real email delivery are not validated yet. See [Project status](#project-status).

---

## Features (MVP edition)

| Area | What the user gets |
|------|--------------------|
| **Account** | Sign up with email verification, JWT login, password of at least 8 characters |
| **Sources** | Add a site or RSS/Atom address (validated, SSRF-protected), remove them, choose which ones are active |
| **Weekly digest** | Every Monday 08:00 UTC: the most useful articles of the previous 7 days, up to 2 per source and 8 in total, each with a short summary and its original link |
| **First digest** | Available right after setup, from the last 30 days, without waiting for Monday |
| **History** | All past editions readable in the app, even after a source is removed |
| **Plans** | Free: 3 active sources. Premium: 20. Same summary quality on both |
| **Teams** | Shared sources and the same Monday email for every member; 3 sources and 5 places for free |
| **Your own screen** | Say what you want to change on the reading screen; an AI writes it, you try it alone, then keep it or drop it. Teams can share one |
| **AI agents** | Claude or another agent reads the digests, sources and articles of its user and their teams over MCP, with a personal key |
| **Billing** | Stripe checkout and customer portal for the individual Premium plan |
| **Privacy** | Explicit consents (AI processing, newsletter), JSON export, processing restriction, account deletion |
| **Languages** | English and French (app and landing page) |

What the MVP intentionally does **not** do: daily editions, full web-page
extraction, shared bookmarks and notes, social publishing, chat/Q&A, search, discovery.

### Legacy features (disabled by default)

The codebase also contains an earlier, broader "team news curation" product:
categorized inboxes, bookmarks and tags, semantic search, newsletters,
shared inboxes and notes, Raindrop sync, social publishing (LinkedIn, X, Bluesky),
and Spotlight.

These are kept but switched off while `SIGNALIST_MVP_ENABLED=true` (the
default): their API routes return 404, their background jobs
are skipped, and the frontend only shows the MVP pages. Set
`SIGNALIST_MVP_ENABLED=false` to restore their API; their pages are no longer routed in
the frontend. Their test suites still run with
MVP mode disabled.

---

## How the weekly digest works

```
User adds source ─► CrawlFeedMessage ─► RSS fetch (hourly refresh, ≤100 entries/crawl)
                                              │
Scheduler (every minute) ─► DispatchWeeklyDigestsMessage
   ├─ creates one WeeklyDigest per eligible user and week (unique owner+period)
   ├─ queues GenerateWeeklyDigestMessage (15-minute lease per digest)
   └─ skips unfinished editions of earlier weeks
                                              │
GenerateWeeklyDigestMessageHandler
   ├─ finds recent articles, cleans and anonymizes text
   ├─ local Ollama compares them, the most useful ones are kept
   ├─ local Ollama summarizes them (max 3 attempts)
   ├─ saves the edition, marks it "sending"
   └─ sends the email (never automatically resent if delivery is uncertain)
```

Key safety rules:

- A user is included only with verified email, unrestricted processing, and
  both `newsletter` and `external_ai` consents granted **before** that week's
  cutoff. Consent is re-checked before the AI call and before sending.
- Links in the email come from stored articles, never from AI output. Article
  text is treated as untrusted input in the prompt; account IDs, emails and
  source URLs are never sent to the model.
- AI runs on a **local** Ollama instance only (localhost / loopback /
  `host.containers.internal`). Without it, digests show "AI setup pending" —
  no fake summaries.
- A week with no usable new articles produces an archived empty edition and no
  email.

Full rules, limits and the API reference: [docs/MVP.md](docs/MVP.md).

---

## Tech stack

| Layer | Technology |
|-------|------------|
| **Backend** | PHP 8.5 · Symfony 7.4 · API Platform 4.x · FrankenPHP |
| **Frontend** | React 19 · TypeScript · Vite 7 · Tailwind CSS 4 · shadcn/ui · React Query · react-i18next |
| **Database** | PostgreSQL 16 · pgvector (legacy search) |
| **Queue** | Symfony Messenger · Scheduler · Redis |
| **AI** | Local Ollama for digests (provider-independent ports elsewhere) |
| **Email** | Symfony Mailer (Mailpit locally) |
| **Payments** | Stripe (test keys only by default) |
| **Landing** | Astro 7 · Tailwind v4 |
| **Auth** | LexikJWT |
| **Testing** | PHPUnit · Behat · Vitest · React Testing Library |

## Architecture

Hexagonal architecture with CQRS-style handlers:

```
Controller ─► Input DTO ─► Handler (business rules) ─► Doctrine / Port
                                 │
                                 └─► Messenger message ─► MessageHandler ─► RSS / AI / Mail / Stripe
```

Slow work (RSS crawling, AI, email, Stripe) always runs asynchronously. Errors
follow RFC 7807 problem details. The digest feature lives in
`src/Domain/Digest/`; its HTTP entry points are `SourceController` and
`DigestController` in `src/UI/Controller/`.

---

## Getting started

### Prerequisites

- Docker & Docker Compose (Podman with `podman compose` also works)
- Make
- Node 22.19+ for the frontend and landing page (Node 24 recommended)

### Install and run

```bash
git clone https://github.com/thlaure/Signalist.git
cd Signalist
make install        # build + start containers, install deps, run migrations
docker compose exec app php bin/console lexik:jwt:generate-keypair   # first time only
make front-dev      # React app on http://localhost:5173
```

`make up` / `make down` start and stop all services (app, messenger worker,
scheduler, Postgres, Redis, Mailpit).

- API: `http://localhost:8000` · Mailpit: `http://localhost:8025`
- After pulling new code, run `make db-migrate`.
- The `messenger` and `scheduler` services must be running for crawls and
  digests to happen.

### Enable real summaries (optional)

Start the bundled Ollama and pull a model:

```bash
docker compose --profile ai up -d ollama
docker compose exec ollama ollama pull qwen3:8b
```

Then set this in `.env.local` and restart the workers:

```bash
DIGEST_AI_URL=http://ollama:11434
DIGEST_AI_MODEL=qwen3:8b
```

To let people change their screen, pull a model for code and add
`SCREEN_AI_MODEL=qwen2.5-coder:7b`. It gets about two requests out of three right
the first time, which is why every change is a trial first.

`qwen3:8b` needs about 6 GB of video memory. `qwen3:4b` needs about 3 GB but
made more mistakes in our French test. The bundled service runs on the CPU
unless you give it access to a GPU, and is then much slower.

An Ollama installed on the machine works too. The adapter only accepts `ollama`,
`localhost`, `127.0.0.1`, `[::1]` and `host.containers.internal`. Inside a container, `localhost` is the container
itself, so with Podman use `host.containers.internal`. Docker Desktop's
`host.docker.internal` is **not** accepted yet: run Ollama in the same network
namespace or extend the allowlist in `OllamaChat`.

### Configuration

| Variable | Default | Purpose |
|----------|---------|---------|
| `SIGNALIST_MVP_ENABLED` | `true` | Weekly digest edition; `false` restores legacy features |
| `SIGNALIST_FREE_SOURCES` / `SIGNALIST_PAID_SOURCES` | `3` / `20` | Active source quotas (1–20) |
| `SIGNALIST_FREE_MEMBERS` | `5` | Places in a free team, pending invitations included |
| `DIGEST_ARTICLES_PER_SOURCE` / `DIGEST_ARTICLES_MAX` | `2` / `8` | Articles per edition |
| `DIGEST_CHARACTERS_MAX` / `DIGEST_ATTEMPTS_MAX` | `2000` / `3` | AI input size and retry budget |
| `DIGEST_AI_URL` / `DIGEST_AI_MODEL` | unset | Local Ollama endpoint and model |
| `SCREEN_AI_MODEL` | unset | Model of the same Ollama that writes the screens people ask for |
| `STRIPE_SECRET_KEY`, `STRIPE_TEAM_PRICE_ID`, `STRIPE_WEBHOOK_SECRET` | unset | Premium billing (test keys only) |
| `MAILER_DSN`, `SIGNALIST_MAIL_SENDER` | Mailpit / `noreply@signalist.app` | Email delivery |

Production variables are listed in [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

---

## Useful commands

| Command | Description |
|---------|-------------|
| `make quality` | PHP CS Fixer + PHPStan (level 9) + Rector |
| `make tests` | All PHPUnit tests (unit + integration) |
| `make tests-api` | Behat API scenarios |
| `make front-lint` / `make front-test` | ESLint / Vitest |
| `make front-build` / `make landing-build` | Production builds |
| `make grumphp` | Full pre-commit suite |
| `make worker-failed` | Inspect failed Messenger jobs |
| `make help` | All commands |

Backend test suites share one disposable database: run them one at a time, not
in parallel.

---

## Project status

**Done locally:** MVP backend, frontend and landing page. On 2026-12-24: 371
PHPUnit tests, 100 Behat scenarios, 127 frontend tests, PHPStan, CS Fixer and
Rector pass. The journey from registration to first email, unsubscribe and
password reset was run in Chromium with three real sites and `qwen3:8b`.

**Not yet validated:**

- Stripe checkout with test credentials
- Real email delivery and production deployment

**Open decisions:**

- Positioning: the earlier plan targeted small curation teams; the MVP targets
  individuals. Pick one and keep the docs aligned.
- Registration no longer enforces password strength (8 characters minimum only).
- Enabling live Stripe keys needs a code/config change (`allowLive` is not wired
  to an environment variable).
- Whether to delete the legacy features once the digest is validated.

---

## Documentation

| Document | Content |
|----------|---------|
| [docs/MVP.md](docs/MVP.md) | Weekly digest scope, API, processing rules, limits, verification |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Local setup details, production topology, external accounts |
| [docs/PRIVACY.md](docs/PRIVACY.md) | Implemented privacy controls and operator checklist |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Feature history, including legacy features |
| [CHANGELOG.md](CHANGELOG.md) | Notable changes by milestone |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Branches, commits, conventions, tests, pull requests |
| [REVIEW.md](REVIEW.md) | Code review priorities and checklist |
| [SECURITY.md](SECURITY.md) | Vulnerability reporting, controls in place, known gaps |
| [AGENTS.md](AGENTS.md) | Rules for coding agents |
| `docs/IMPLEMENTATION-PLAN.md`, `docs/PR-NOTES.md`, `docs/BROWSER-QA.md` | Historical records of the October 2026 roadmap delivery |

---

## Contributing

This project is in active development. Contributions are not open yet; the
working conventions are in [CONTRIBUTING.md](CONTRIBUTING.md). Report security
issues privately as described in [SECURITY.md](SECURITY.md).

## License

Private — all rights reserved.
