# Changelog

All notable changes to Signalist are recorded here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Versions before 0.5.0 were assigned retroactively to past delivery milestones.

## [Unreleased]

## [0.6.0] - 2026-12-29

Follow almost any site, and get the articles sorted for what you look for.

### Added

- Each person chooses the day and hour of their weekly email, and the
  administrators of a team those of its email (`PUT …/mail-schedule`). Monday
  08:00 in Paris by default, instead of Monday 08:00 UTC for everybody.
  Migration `Version20261229000400`.
- Readers can say whether an article was useful, in the app
  (`PUT /api/v1/digests/{id}/rating`) or from a signed link in the email
  (`POST /api/v1/article-rating`). `app:digest:stats` prints weekly totals of
  articles sent, read and rated.
- Sites that announce no feed can be followed: a feed at a usual address, or
  else the dated pages of their sitemap, or else the new links of the page.
  `robots.txt` and refusals of AI tools are respected. Migrations
  `Version20261229000500` and `Version20261229000600`.
- Dates written in plain words next to the title of a page are understood, in
  English and French.
- [Documentation](docs/README.md) with diagrams: architecture, reading of a
  site, weekly email, teams, data model.
- The page of the sites shows the latest articles found for each of them.
- A person, or the administrators of a team, say in one sentence what they look
  for (`PUT …/reading-goal`). The AI sorts the articles with it, and with the
  "Useful" and "Not for me" answers. The articles left out are listed under
  each email. Migration `Version20261229000800`.
- An account unused for two years is erased, a month after a warning email.
  Migration `Version20261229000700`.

### Changed

- Free accounts and teams follow 10 sites instead of 3.
- Dependabot only opens pull requests for security fixes.
- `AGENTS.md` is shorter and holds all the rules for coding agents. The generic
  skills, commands and patterns are gone, and so is a guardrails hook that
  never ran.

## [0.5.0] - 2026-12-29

The product is refocused on a weekly RSS digest, for one person or a small team.
Other earlier team features stay in the codebase but are disabled by default.

### Added

- Legal notice, and a privacy page that covers grounds, rights, delays and
  recipients. The operator fills them with `PUBLIC_LEGAL_*` variables. Links from
  the sign-up page and the invitations (`SIGNALIST_SITE_URL`).
- Retention is on in production, and also erases accounts never confirmed, old
  invitations, billing links and usage counters. The export covers the account,
  the subscription, invitations and team activity. Consents record the version
  of the text shown. Migration `Version20261229000300`.
- Sites are read every six hours instead of every hour, in their own queue
  (`crawl`): add it to the `messenger` worker. An article read just after the
  Monday email now goes in the next one.
- Read articles are kept on the account instead of the device, opening an
  article marks it as read, and a whole email can be marked at once
  (`PUT /api/v1/digests/{id}/read`). Migration `Version20261229000200`.
- An example email for newcomers, the progress of the first email, a button to
  show the password, add a deleted site again in one click, a link to skip the menu.
- The API returns states and rights ready to display; the app no longer computes
  them. `GET /api/v1/digests`, `/api/v1/sources` and `/api/v1/organizations`
  change shape. Validation errors name the refused fields (`errors`).
- Sessions last 30 days (1 hour before). Changing the password ends them.
- Look of the emails: a layout, a color, a name and a logo, for one person or a
  team, with a preview (`/api/v1/user/mail-theme`). Migration `Version20261229000100`.
- Help page: vote on the open issues of a GitHub repository, open a ticket, or
  write privately to the creator (`/api/v1/tickets`, `/api/v1/contact`).
  Variables `SIGNALIST_GITHUB_REPOSITORY`, `SIGNALIST_GITHUB_TOKEN` and
  `SIGNALIST_CONTACT_EMAIL`.
- Invitations name the person who sent them, in the email and on the page.
- Texts of the app, the emails and the landing page rewritten. Form errors
  show under the field they concern.
- Change the reading screen in your own words, for one person or a team: a
  local AI writes the screen, its author tries it alone, then keeps or drops it.
  The code runs in a sandboxed frame without session or network
  (`/screen.html`). `/api/v1/screen` and `/api/v1/organizations/{id}/screen`,
  variable `SCREEN_AI_MODEL`, worker `messenger-screen`. Migration `Version20261224000600`.
- The emails of a team are listed on its page.
- Agent access: `/mcp/` is open again with personal keys created in the
  settings (`/api/v1/user/agent-keys`). Tools: `list_digests`, `list_sources`,
  `search_articles`, all read-only. Session tokens no longer work on `/mcp/`.
  Migration `Version20261224000500`.
- Teams: shared sources and one common digest, sent to each member who turned
  the email on. Invitations, roles, leaving and a first team digest on demand.
  Free teams have 5 places (`SIGNALIST_FREE_MEMBERS`). Migration
  `Version20261224000400`.
- First digest on demand: `POST /api/v1/digests/first`, once per account, from
  the last 30 days, without waiting for Monday.
- Guided start in three steps on the digests page.
- Sources accept a site address; the feed is found while crawling.
- Forgotten password, one-click unsubscribe (`List-Unsubscribe`) and attempt
  limits on login, registration and account emails.
- Account language (`en` or `fr`) for emails and summaries.
- `messenger-digest` worker and optional `ollama` service (profile `ai`).
- Migrations `Version20261224000100`, `…000200` and `…000300`.
- Weekly digest: every Monday 08:00 UTC, up to 2 articles per source and 8 in
  total from the previous 7 days, each with a short AI summary and its original
  link, sent by email and archived in the app.
- `WeeklyDigest` entity and migrations (`Version20261017000100`, `…000200`,
  `…000300`) with one edition per user and week.
- Personal source API: `GET/POST /api/v1/sources`, `DELETE /api/v1/sources/{id}`,
  `PUT /api/v1/sources/selection`.
- Digest API: `GET /api/v1/digests`, `GET /api/v1/digests/{id}`.
- Personal billing endpoints: `POST /api/v1/billing/checkout` and
  `POST /api/v1/billing/portal`.
- Local Ollama adapter (`OllamaDigestIntelligence`) restricted to loopback and
  `host.containers.internal`, with bounded input, output and attempts.
- 15-minute dispatch lease per digest so slow workers cannot pile up duplicate
  jobs and failed generations retry with spacing.
- Digest statuses `setup_pending`, `selection_required`, `empty`, `uncertain`
  and `skipped`, shown in the app in English and French.
- `MvpScopeListener`: returns 404 for legacy API routes and skips
  legacy background jobs while `SIGNALIST_MVP_ENABLED=true`.
- Frontend pages: Sources, Digests, Digest detail; simplified Billing page.
- Configuration variables `SIGNALIST_MVP_ENABLED`, `SIGNALIST_FREE_SOURCES`,
  `SIGNALIST_PAID_SOURCES`, `DIGEST_*`.
- Documentation: `docs/MVP.md`, rewritten `README.md`, `CHANGELOG.md`,
  `SECURITY.md`, `CONTRIBUTING.md`, `REVIEW.md`.

### Changed

- New interface, with less to read: three links at the top (To read, Sources,
  Settings) and one switch between oneself and each team. The articles of the
  last email come first, and can be marked as read. A source is
  switched on or off at once. The plan moved to the settings.
- The web app uses shadcn/ui and Tailwind CSS instead of MUI.
- Digest slots are shared between sources, least recently featured first,
  instead of always starting with the oldest sources.
- One AI call per article; a summary with a number absent from the article is
  rejected and the article keeps its title and link.
- Changing a password signs out every existing session.
- Email addresses ignore case.
- App, emails and landing page rewritten in plain words.
- PHP and JavaScript dependencies updated. One advisory remains, in the
  Bluesky adapter, which is disabled.
- CI: actions pinned to a commit, PHPUnit run once, monthly Dependabot updates,
  CodeQL. Forms for issues and pull requests.
- Plans: Free 3 active sources, Premium 20 (configurable 1–20); same summary
  quality on both. Daily article intake capped at 100 on every plan.
- Crawling: at most 100 entries per crawl, duplicate GUIDs within one response
  ignored, one crawl per feed at a time, failed fetches still record their time.
- Consent checks can require consent granted before a cutoff (weekly edition).
- Stripe billing reports itself as configured only with `sk_test_` keys unless
  live mode is explicitly enabled.
- Frontend routes reduced to Sources, Digests, Billing and Settings; sidebar
  simplified.
- Landing page: calls to action link to registration instead of the waitlist;
  pricing shows two plans.
- Privacy export and account deletion include weekly digests.
- Scheduler in MVP mode runs digest, billing and retention jobs only.

### Removed

- Notes of past work in `docs/`, unused files.
- Password strength score check at registration (minimum length of 8
  characters remains).

### Fixed

- The production image did not boot: `symfony/translation` was only a
  development dependency and the Doctrine cache pools were not declared. CI now
  boots the image.
- A failed digest generation no longer rethrows, so Messenger retries cannot use
  the whole attempt budget within seconds.
- Unfinished editions from earlier weeks are marked `skipped` instead of being
  emailed late once AI is configured.

## [0.4.0] - 2026-10-13

### Added

- Privacy lifecycle: consent, export, processing restriction, retention,
  password-confirmed deletion, encrypted external credentials.
- Provider-independent AI pipelines: summaries, tags, `vector(1536)` embeddings,
  full-text and semantic search, sourced Q&A.
- Tags, newsletters with scheduling, shared workspaces with roles and
  annotations, Stripe billing with seats and webhooks.
- Raindrop.io bookmark sync; LinkedIn, X and Bluesky drafts and publishing.
- Spotlight command palette and an authenticated read-only MCP server.
- Confirmed, withdrawable waitlist and privacy pages on the landing site.
- Production Docker topology, deployment guide and stricter CI gates.

### Changed

- Dependencies refreshed; abandoned PHP packages replaced; landing upgraded to
  Astro 7.
- Frontend pages and the authenticated layout load on demand.

### Fixed

- Test database constraints reset before schema creation.
- FrankenPHP rebuilt with a patched HTTP/2 dependency.

## [0.3.0] - 2026-04-19

### Added

- Astro + Tailwind landing page in English and French.
- Trivy container and filesystem scans in CI.
- Agent instructions moved to `AGENTS.md` with shared skills.

### Fixed

- Production image builds (`APP_ENV=prod`, Composer scripts, `var/` permissions).
- High-severity npm audit findings.

## [0.2.0] - 2026-03-15

### Added

- English/French translations, article pagination, unread filter, feed
  navigation, category filter on feeds.
- Security audit steps in CI.

### Security

- SSRF protection for feed URLs.
- User enumeration prevented at registration; password strength enforced
  (later relaxed in the weekly digest MVP).
- Article HTML sanitized with DOMPurify.
- Internal errors no longer leak in API responses.

## [0.1.0] - 2026-02-16

### Added

- Feed, Category, Article and Bookmark domains with asynchronous RSS crawling.
- JWT login, registration and email verification.
- All data scoped to the authenticated user.
- React + Vite + MUI frontend with protected routes.
- Initial Symfony + FrankenPHP setup and project documentation.
- Behat API tests, data fixtures, Swagger UI, GrumPHP, Rector.

[unreleased]: https://github.com/thlaure/Signalist/compare/v0.6.0...HEAD
[0.6.0]: https://github.com/thlaure/Signalist/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/thlaure/Signalist/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/thlaure/Signalist/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/thlaure/Signalist/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/thlaure/Signalist/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/thlaure/Signalist/releases/tag/v0.1.0
