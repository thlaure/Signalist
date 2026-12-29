# Signalist weekly digest MVP

Promise: the sites you follow, one weekly email with links to explore further.
Audience: individual freelancers, consultants and creators, alone or in a small team.

## Delivered surface

- Verified signup/login, personal sources (RSS/Atom feeds, or sites that list their pages), weekly digest history, subscription, privacy/settings.
- Free: 10 active sources. Premium: 20. The summary model and quality are identical.
- One edition a week, on the day and hour chosen by the reader, or by the administrators of the team (Monday 08:00 in Paris by default). It covers the articles collected and, when supplied, published since the previous edition, 7 to 10 days back. No usable new articles means an archived empty edition and no email.
- No daily editions, shared inboxes, chat, discovery or social integrations.
- Legacy data/code is preserved. In default MVP mode the server rejects excluded endpoints and skips excluded queued jobs. The frontend exposes only the MVP pages. Existing legacy regression tests run with server MVP mode disabled; dedicated MVP tests enable the real request guard.

## API

Existing `/api/v1/auth/*` and `/api/v1/user/*` retain account and privacy behavior.

| Method | Path | Behavior |
| --- | --- | --- |
| GET, POST | `/api/v1/sources` | List sources with their state, quota and what the user may do; add a site or feed address; finding and reading the feed is asynchronous |
| DELETE | `/api/v1/sources/{id}` | Delete owned source/articles, retain archived digests |
| PUT | `/api/v1/sources/selection` | Select active owned source IDs within quota |
| GET | `/api/v1/digests` | Own emails, those of teams one has left, next delivery, and the missing steps before the first email (`setup`) |
| PUT | `/api/v1/digests/{id}/read` | Mark one article (`url`) or all of them as read or unread |
| PUT | `/api/v1/digests/{id}/rating` | Say whether one article was useful (`isUseful`: true, false, or null to take it back) |
| POST | `/api/v1/article-rating` | Same, from the signed links of the email, no login |
| PUT | `/api/v1/user/mail-schedule`, `/api/v1/organizations/{id}/mail-schedule` | Day (1 is Monday), hour and timezone of the email; administrators only for a team |
| POST | `/api/v1/digests/first` | Request the first edition (202), or 403/409 with the reason |
| POST | `/api/v1/auth/forgot-password`, `/api/v1/auth/reset-password` | Signed link, valid one hour, single use |
| POST | `/api/v1/unsubscribe` | Signed one-click unsubscribe, no login |
| GET | `/api/v1/digests/{id}` | Owned immutable edition and citations |
| GET, POST | `/api/v1/organizations` | Teams of the user, create one (3 managed at most) |
| GET | `/api/v1/organizations/{id}` | Members, places; addresses and invitations for administrators only |
| POST, DELETE | `/api/v1/organizations/{id}/invitations[/{invitationId}]` | Invite by email (20 a day per person), cancel |
| GET, POST, DELETE | `/api/v1/organizations/invitations[/{id}[/accept]]` | Invitations sent to the verified address of the user |
| PATCH, DELETE | `/api/v1/organizations/{id}/members/{memberId}` | Change a role, remove someone |
| POST | `/api/v1/organizations/{id}/leave` | Leave; the last member closes the team |
| GET, POST, PUT, DELETE | `/api/v1/organizations/{id}/sources[/…]` | Same contract as personal sources |
| GET | `/api/v1/organizations/{id}/digests` | The user's copies of the team emails, next delivery |
| GET, POST | `/api/v1/organizations/{id}/digests/first` | Whether the first team edition can leave, request it |
| GET, POST, DELETE | `/api/v1/user/agent-keys[/{id}]` | Agent keys; the secret is only in the creation answer |
| GET, DELETE | `/api/v1/screen`, `/api/v1/organizations/{id}/screen` | Changed screen and trial of the user; go back to the original |
| PUT, DELETE | `…/screen/trial` | Ask for a change (202), drop it |
| POST | `…/screen/trial/keep`, `…/screen/trial/failure` | Keep the trial; report code that does not run |
| POST | `/mcp/` | MCP server for agents, authenticated by an agent key |
| GET | `/api/v1/billing` | Current plan, quota, setup state and offers |
| POST | `/api/v1/billing/checkout` | Queue individual subscription checkout |
| POST | `/api/v1/billing/portal` | Queue subscription portal |
| GET | `/api/v1/billing/links/{id}` | Poll the queued Stripe link |
| POST | `/api/v1/billing/webhook` | Verify signature and queue reconciliation |

The API decides, the app shows: states (`state`, `setup.blocker`) and rights (`canAdd`, `canInvite`, `canManage`…) come ready to display. Do not compute them again in React.

## First digest

A user with a verified email, both consents and at least one active source, each already read or in error, can request one edition right away. It covers the last 30 days. An empty or failed first edition can be requested again. The next weekly edition is created as usual.

## Teams

A team shares sources and gets one digest. Each member owns a copy of every edition (`weekly_digest.organization_id`): the first copy to be generated calls the AI, the others reuse its items, so everybody reads the same text and one edition costs one generation. Summaries use the language of the team, set from its creator; the rest of the email uses the language of the reader.

- Consents stay personal. A member without them gets nothing, and joining a team turns nothing on. Unsubscribing stops personal and team emails.
- A member receives the editions that leave after they joined. After they leave, unsent copies are cancelled and received ones stay in their history until the team closes. Closing a team deletes its sources and all its editions.
- Administrators manage people, members edit sources, readers only read. A team always keeps an administrator. Sources stay when the person who added them leaves.
- Personal sources are never visible to the team.
- A free team has 10 sources and 5 places. Paid team plans exist in the code but cannot be bought in this edition.

## Screens people change

The list of emails (personal page and team page) can be changed by the person who uses it. They say what they miss, a local AI writes the screen, they try it on their own articles, then keep it or drop it.

- A trial is only visible to its author. In a team, administrators and members can try; keeping applies to everybody, and any of them can go back to the original.
- A new request changes what is on screen: the trial, else the kept screen, else the original. That trial stays until the new one is kept, so a failed request loses nothing.
- The code runs in a worker without access to any page: it describes elements, and `screen.js` checks and draws them. A screen that does not answer within 4 seconds is stopped.
- The code is the body of one function that receives the articles and returns elements. The contract is in `OllamaScreenWriter` for the AI and in `frontend/public/screen.js` for the browser; change both together.
- The browser runs the code first. When it does not run, never ends or shows no article at all, its error goes back to the AI once. After that the trial has failed and the words stay in the field.
- Checks that do not depend on the AI: the app counts the articles missing from the screen and names them, and the original is always one click away. Anyone, readers included, can look at the original of a kept screen. A screen that breaks later falls back to it.
- What people type in a screen (notes, stars, filters) stays in their browser. It does not follow them to another device. A trial works on a copy, so dropping it leaves the notes as they were.
- Limits: 40 requests an hour per person, 300 characters per request, 8,000 characters of code, one answer of at most 120 seconds. Screens have their own queue and worker.
- Only this list can be changed. The page of one email, the sources and the settings keep their original screen.

With `qwen2.5-coder:7b`, about 10 of 15 requests it had never seen did what was asked the first time (December 2026, checked by eye).

## Look of the emails

Each person chooses the look of their own email, and the administrators of a team the one of the team email: a layout (simple, banner, cards), a color, a name and a logo. The team look always applies to the team email. There is no "company" in the app: someone who manages several teams can give them all the same look in one go.

`MailColors` keeps any color readable (4.5:1): it darkens the links and picks black or white for the text on the color. The preview is drawn by the server with the real template. Invitations and account emails keep the look of Signalist, because they reach people who do not know the team yet.

## Problems and ideas

`/help` lists the open issues of a GitHub repository, most wanted first. People vote ("Me too"), or open a ticket after seeing the ones that share words with their title. Votes stay in the app: GitHub does not know them.

- `SyncTicketsMessage` runs every 10 minutes and after each new ticket. It creates the missing issues, copies the open ones and hides the closed ones. Running it twice changes nothing, even when an answer of GitHub was lost.
- GitHub is the reference: closing, renaming or labelling an issue there shows here. The label `bug` means a problem, anything else an idea.
- The list holds the 100 newest open issues. Past that, closed issues are no longer hidden.
- Limit: 10 tickets and messages a day per person.
- Setup: a fine-grained token limited to that one repository, with "Issues: read and write" only. All issues appear under the account of that token.

## AI agents

The same content reaches the inbox, the app and the agent of the reader. A user creates a key in the settings and pastes the displayed command:

```
claude mcp add --transport http signalist https://<api host>/mcp/ --header "Authorization: Bearer <key>"
```

The agent gets `list_digests`, `list_sources` and `search_articles`, limited to what its user can read, teams included. It changes nothing. Leaving a team closes its sources to the agent at once; past editions stay readable, as in the app. Calls are limited to 120 a minute per person.

Text from websites can carry orders aimed at an agent. The server tells agents to treat it as content, but the agent decides: do not let it act on its own with other tools on the basis of these articles. What an agent reads leaves Signalist for its provider, which the settings page says.

## Selection, summaries and limits

- The edition keeps the most useful articles, up to 2 per source, most useful first. The local AI compares the 10 newest articles of each source (60 at most) in groups of 10, three times in different groups, and names the 3 best of each group. It sees the title, the first 500 characters and the titles of the followed sources, which hint at the reader's field.
- Between equally useful articles, each source gets one before any gets a second, and sources featured least recently go first. Without an answer from the AI, all articles count as equal.
- The AI reads the beginning of the article when the feed supplies it in full, not the one-line summary next to it.
- Entries older than 30 days are ignored before the daily limit of 100 articles is counted.
- One AI call per article, in the language of the account. Failed calls lose only their own article; the edition fails only if every call fails. No summary starts after 540 seconds and the comparisons take at most 240, which keeps an edition under the 15-minute lease.
- A summary with a number absent from the article is rejected. This does not detect every error of meaning, so the app and the email say that an AI wrote the summaries.
- Digests run in their own `digest` queue and worker, so account emails never wait behind them.
- Sources stored per account, paused ones included, are capped at 20.

## Attempt limits behind a proxy

Limits use the client address. Behind a proxy or CDN, set `SYMFONY_TRUSTED_PROXIES` to that proxy only; otherwise all visitors share one address and one limit. Counters are stored on the server disk: move them to Redis before running several servers.

## Processing and failure handling

`SourceController -> SourceHandler -> Feed -> CrawlFeedMessage` reuses the existing RSS parser and SSRF protections. Collection is refreshed every six hours through Scheduler/Messenger. A crawl processes at most 100 entries; per-user daily ingestion is capped at 100 articles. A PostgreSQL advisory lock serializes crawls and repeated digest deliveries. Duplicate GUIDs within one RSS response are ignored too.

`DispatchWeeklyDigestsMessage -> WeeklyDigest -> GenerateWeeklyDigestMessage` creates a durable outbox. A unique owner/period constraint prevents duplicate editions. The default selects up to 2 usable articles per source and 8 total. Cleaned input is at most 2,000 characters per article, with a validated 20,000-character total ceiling. At most 3 inference attempts per edition, spaced by a 15-minute dispatch lease (`dispatched_at`) so each digest is queued at most once per window and Messenger retries never consume attempts; the provider output is capped at 300 tokens per call and each summary at 600 characters. These are hard workload bounds, not a currency spending guarantee for arbitrary future providers.

A site that announces no feed is searched in this order (`WebsiteCrawler`): a feed at a usual address (`/feed`, `/rss.xml`…), then its sitemap. From a sitemap, only the pages with a date are considered, in the section of the address given (`/blog` keeps `/blog/…`) and in one language. Each new page is read once, 10 per crawl at most, and kept only when it says when it was published. A site where no page looks like an article gets the `no_feed` error. Not covered yet: sitemaps without dates, pages built by JavaScript, pages behind a login.

These pages are read under the name `Signalist`, which a `robots.txt` can use. A refusal gives the `refused` error: `robots.txt` rules, `Content-Signal: ai-input=no`, a rights reservation for text and data mining (`tdmrep.json`, `tdm-reservation` header or tag), or `noai`. A `robots.txt` that answers with a server error counts as a refusal until the next crawl.

URLs are deduplicated within an edition and against the latest 100 earlier editions. Citation URLs come from stored articles, never model output. Archived items survive source removal. Snapshot contents are escaped in email and rendered as text in React.

Only consents granted before the cutoff of an edition qualify for it; later ones start with the next edition. Explicit AI and newsletter consents, verified email and unrestricted processing are checked before inference and before email. Empty weeks skip inference and SMTP. Missing inference configuration is visible as `setup_pending`; no fake production summaries. Interrupted inference retries within the stored attempt budget. An edition still unfinished when its time is over becomes `skipped` and is never delivered late. Persisted summaries are reused after a crash. SMTP starts only after persisting `sending`; a crash/failure becomes `uncertain`, with no automatic resend. The archive remains readable.

### Digest status lifecycle

Normal path: `queued` → `generating` → `ready` → `sending` → `sent`.

| Status | Meaning | Next step |
| --- | --- | --- |
| `queued` | Created for the week, or waiting to retry after a failed generation | Picked up when its 15-minute dispatch lease is free |
| `generating` | AI call in progress (one attempt used) | `ready`, back to `queued`, or `failed` |
| `ready` | Summaries saved, email not started | `sending` |
| `sending` | Email being sent | `sent`, or `uncertain` after a failure or a crash older than 10 minutes |
| `sent` | Delivered to the mail transport | Final |
| `empty` | No usable new articles this week; no AI call, no email | Final |
| `setup_pending` | Local AI not configured | Resumes in the same week once configured |
| `selection_required` | More active sources than the plan allows | Resumes in the same week once the user selects sources |
| `cancelled` | Consent withdrawn, email unverified or processing restricted | Final |
| `failed` | 3 inference attempts used | Final |
| `uncertain` | Email may or may not have been delivered; never resent automatically | Final; the edition stays readable in the app |
| `skipped` | Week ended before the edition could be finished | Final; old editions are never sent late |

After subscription cancellation or entitlement expiry, all sources and digests remain. If selected sources exceed the free limit, collection and generation stop until the user chooses active sources. No automatic deletion or arbitrary source selection.

## Local setup and external services

Apply the additive migrations with `make db-migrate` (`Version20261017000100`, `…000200` and `…000300`, which adds the `dispatched_at` lease column). Keep the existing app, Messenger and `scheduler_signalist` consumer running. No container rebuild is needed for mounted source changes.

Defaults are configurable in `config/services.yaml` or through runtime environment:

| Variable | Default |
| --- | --- |
| `SIGNALIST_MVP_ENABLED` | true |
| `SIGNALIST_FREE_SOURCES` | 10 |
| `SIGNALIST_PAID_SOURCES` | 20 |
| `SIGNALIST_FREE_MEMBERS` | 5 |
| `DIGEST_ARTICLES_PER_SOURCE` | 2 |
| `DIGEST_ARTICLES_MAX` | 8 |
| `DIGEST_CHARACTERS_MAX` | 2000 |
| `DIGEST_ATTEMPTS_MAX` | 3 |
| `DIGEST_AI_URL`, `DIGEST_AI_MODEL` | unset: visible setup-pending state |
| `SIGNALIST_GITHUB_REPOSITORY`, `SIGNALIST_GITHUB_TOKEN` | unset: tickets cannot be opened |
| `SIGNALIST_CONTACT_EMAIL` | unset: the private message form is hidden |
| `SCREEN_AI_MODEL` | unset: the button to change the screen is hidden |
| `FRONTEND_URL` | existing application URL, used for email preferences |
| `PUBLIC_APP_URL` | landing build: http://localhost:5173 |

Source quotas accept 1–20. Inference limits reject unsupported budgets instead of silently increasing costs.

The supplied inference adapter uses a **local Ollama** `/api/generate` endpoint, with a configured installed model, JSON output and streaming disabled. It accepts only `ollama`, localhost, loopback or `host.containers.internal`; sending feed text to cloud AI is not enabled. No model is downloaded and no paid inference runs during verification. Account IDs, emails and source URLs are excluded from prompts; existing cleaning/anonymization is reused. OpenAI setup remains deferred as requested. See [Ollama generation contract](https://docs.ollama.com/api/generate).

### Local AI

- `qwen3:8b` needs about 6 GB of video memory. `qwen3:4b` needs about 3 GB but made more mistakes in our French test.
- To let people change their screen, pull `qwen2.5-coder:7b` and set `SCREEN_AI_MODEL=qwen2.5-coder:7b`.
- To use an Ollama installed on the machine with Podman, set `DIGEST_AI_URL=http://host.containers.internal:11434`: inside a container, `localhost` is the container itself. Docker Desktop's `host.docker.internal` is not accepted.
- Restart the containers after a change in `.env.local`.

### Payments and email

Stripe uses the existing `STRIPE_SECRET_KEY`, `STRIPE_TEAM_PRICE_ID` (the single individual Premium price), and `STRIPE_WEBHOOK_SECRET`. By default the gateway accepts **test keys only**. Live activation requires an explicit operational configuration change; no live payment is performed. The real price/interval is defined in Stripe and shown before checkout confirmation. Unknown pricing is not advertised as a fixed offer.

Mailer uses existing `MAILER_DSN`; local verification uses Mailpit or mocked/null transports. A real provider/model, Stripe test setup and validated email delivery must be configured before live onboarding. Production deployment and paid activation are separate from this local implementation.

## Verification

Run `make quality`, `make tests`, `make tests-api`, `make front-lint`, `make front-test`, frontend `npm run typecheck`, `make front-build`, and `make landing-build`. Dedicated tests cover quotas, downgrade selection, owner isolation, excluded endpoints/jobs, weekly boundaries, citations, consent withdrawal, empty weeks, inference retries and uncertain delivery.

### Verified in this implementation

Last full backend run on 2026-11-21 (after the dispatch lease and stale-week fixes):

- PHP CS Fixer, PHPStan level 9 and Rector: passed.
- `make tests`: 224 tests, 932 assertions passed.
- `make tests-api`: 86 scenarios, 647 steps passed.

Earlier run for the initial MVP delivery:

- Frontend: 46 tests, ESLint, TypeScript and production build passed.
- Landing production build passed.
- Full `doctrine:schema:validate` still reports pre-existing category/feed partial-index normalization and the unmanaged pgvector cosine index. No generated drop/recreate SQL was applied to those indexes.

Not yet verified:

- Visual browser QA of the Billing page.
- Stripe test checkout and real email delivery. No paid inference, live charge or external email has been performed.

## Known limitations and open decisions

- The Ollama adapter accepts `ollama`, `localhost`, `127.0.0.1`, `[::1]` and `host.containers.internal` only. Docker Desktop's `host.docker.internal` is rejected, so Docker users must adjust the network setup or the allowlist.
- Registration requires 8 characters but no longer checks password strength. Confirm this is an accepted trade-off.
- `StripeBillingGateway::$allowLive` is not wired to an environment variable; enabling live keys needs a configuration change in `services.yaml`.
- The weekly window uses article collection time, so an article published last week but first crawled after the edition was created goes in the next one.
- Legacy features stay in the codebase and keep their tests. Decide whether to delete them once the digest is validated.
