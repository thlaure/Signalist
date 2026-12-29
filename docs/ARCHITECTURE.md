# Architecture

Signalist is one Symfony application, run several times with different jobs: answering requests, working in the background, and keeping time. Nothing slow happens during a request.

## The parts

```mermaid
flowchart LR
    P[Person] --> W[React app]
    G[AI agent of a person] -- "/mcp/" --> A
    W -- "/api/v1/" --> A[API]
    A <--> D[(PostgreSQL)]
    A -- jobs --> R[(Redis queues)]
    S[Scheduler] -- jobs --> R
    R --> K[Workers]
    K <--> D
    K --> Web[Followed sites]
    K --> O[Ollama, local AI]
    K --> M[Email server]
    K --> E[Stripe, GitHub]
```

| Part | Role | Compose service |
|---|---|---|
| API | Checks rights, reads and writes, queues jobs. Also serves the app in production | `app` |
| Workers | Read sites, write the emails, talk to other services | `messenger`, `messenger-digest`, `messenger-screen` |
| Scheduler | Wakes up the regular jobs | `scheduler` |
| PostgreSQL | All the data | `postgres` |
| Redis | Queues and cache | `redis` |
| Ollama | Chooses and summarizes articles, on the same machine | `ollama` |
| Public site | Astro pages, without any link to the database | `landing/`, built apart |

## A request that starts a job

Adding a site is a good example: the answer comes at once, the reading follows.

```mermaid
sequenceDiagram
    participant U as App
    participant A as API
    participant D as PostgreSQL
    participant Q as Redis
    participant W as Worker
    U->>A: POST /api/v1/sources
    A->>D: Check the quota, save the site
    A->>Q: CrawlFeedMessage
    A-->>U: 201, state "searching"
    Q->>W: CrawlFeedMessage
    W->>W: Read the site
    W->>D: Save the articles
    U->>A: GET /api/v1/sources
    A-->>U: State "read", latest articles
```

The API decides and the app shows. States and rights such as `canAdd` or `canManage` come ready to display.

## Queues

Each kind of work has its queue, so that a slow one never blocks the others. A worker reads its queues in the order below.

| Worker | Queues | Content |
|---|---|---|
| `messenger` | `oauth_priority`, `async`, `crawl` | Account emails, payments and tickets first, then the sites |
| `messenger-digest` | `digest` | Weekly emails: one can take more than ten minutes |
| `messenger-screen` | `screen` | Screens that people ask to change, while they wait |

A job that keeps failing ends in the `failed` queue: `make worker-failed` lists them.

The scheduler starts these jobs:

| Every | Job |
|---|---|
| Minute | Create the emails that are due, queue the sites not read for six hours, follow up payments |
| 10 minutes | Copy the tickets from and to GitHub |
| Day | Erase old data, clean the cache |

## Running twice without harm

Jobs can be delivered twice, and workers can stop at any time. Three habits make that safe:

- **The database is the reference, not the queue.** An email to write is a row in `weekly_digest`. If its job is lost, the scheduler queues it again.
- **A lease** (`dispatched_at`, `crawl_dispatched_at`) avoids queueing the same work every minute.
- **A lock** (`JobLock`, held by PostgreSQL) keeps two workers off the same site or email.

What cannot be undone is never repeated on a doubt: see the `uncertain` status in [The weekly email](WEEKLY_EMAIL.md#status-of-an-email).

## The code

```mermaid
flowchart LR
    UI["src/UI<br/>src/Infrastructure/ApiPlatform<br/>HTTP entry points"] --> H
    MH[Message handlers] --> H
    H["src/Domain<br/>handlers, rules, ports"]
    I["src/Infrastructure<br/>web, AI, payments, email"] -. implements the ports of .-> H
    H --> En[src/Entity]
```

- `src/Domain/<Subject>/` holds the rules of one subject: `Digest`, `Feed`, `Organization`, `Billing`, `Privacy`…
- A port is an interface of the domain, such as `WebsiteReaderInterface`. Its adapter is in `src/Infrastructure/`, which makes it easy to replace in tests.
- `frontend/src/hooks/` loads and changes data, `pages/` and `components/` display it.

Older features (bookmarks, search, newsletters, social publishing) are still in the code. `MvpScopeListener` closes their endpoints unless `SIGNALIST_MVP_ENABLED=false`.
