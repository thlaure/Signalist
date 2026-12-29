# Data model

The tables behind the weekly email, in PostgreSQL. The entities in `src/Entity/` are the reference: this page only shows how they fit together.

```mermaid
erDiagram
    USER ||--o{ FEED : follows
    ORGANIZATION |o--o{ FEED : shares
    FEED ||--o{ ARTICLE : contains
    USER ||--o{ WEEKLY_DIGEST : receives
    ORGANIZATION |o--o{ WEEKLY_DIGEST : "is about"
    ORGANIZATION ||--o{ ORGANIZATION_MEMBER : has
    USER ||--o{ ORGANIZATION_MEMBER : is
    ORGANIZATION ||--o{ ORGANIZATION_INVITATION : sends
    USER ||--o{ USER_CONSENT : gives

    FEED {
        string url
        string status
        bool is_read_from_pages
        bool is_read_from_links
        json ignored_pages
    }
    ARTICLE {
        string guid
        string title
        string url
        text content
        datetime published_at
    }
    WEEKLY_DIGEST {
        string period
        string status
        json items
        json read_urls
        json useful_urls
        json discarded
    }
    USER_CONSENT {
        string purpose
        bool granted
        string text_version
    }
    ORGANIZATION_MEMBER {
        string role
    }
```

## What to know

- **A site belongs to a person or to a team.** When `feed.organization_id` is set, the site is shared, and its owner is only the person who added it.
- **Nothing is shared between accounts.** Two people who follow the same site have two feeds and two sets of articles. Deleting one never touches the other.
- **An article is identified by its `guid`** within its feed. For a site read page by page, it is the address of the page.
- **An email is a photograph.** `weekly_digest.items` holds a copy of the titles, links and summaries, and `discarded` the titles and links of the articles left out. It stays readable after its site or its articles are gone.
- **An agreement is never changed.** Each choice adds a row to `user_consent`, with the version of the text shown. The latest one counts.
- **Unique keys carry the rules.** A person cannot get the same edition twice, even when a job runs twice.

## Other tables

| Table | Content |
|---|---|
| `mail_theme` | Look of the emails of a person or team |
| `screen` | Changed screens, on trial or kept |
| `ticket`, `ticket_vote` | Problems and ideas, copied from GitHub, and the votes |
| `agent_key` | Keys for AI agents, hashed |
| `subscription`, `billing_link`, `billing_event` | Payments |
| `usage_counter` | Daily and hourly limits |

The other tables belong to the older features, off by default.

## How long

| Data | Kept |
|---|---|
| Articles | 90 days, unless bookmarked |
| Emails | Until the account or the team is deleted |
| Accounts nobody uses | 2 years, with a warning email a month before |
| Invitations | 30 days after they expire |
| Usage counters | 60 days |

This cleaning is on in production and off elsewhere. [Personal data](PRIVACY.md) has the full list.

## Changing the schema

Change the entity, run `make db-diff`, review the generated SQL, then `make db-migrate`. Keep migrations additive: they run while the previous version may still be working.
