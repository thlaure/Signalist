# The weekly email

From the articles stored during the week to the email in the inbox. Finding these articles is explained in [How a site is read](READING_SITES.md).

In the code, an email is a *digest* or an *edition* (`WeeklyDigest`).

## Overview

```mermaid
flowchart TD
    T[The day and hour of a person or team] --> C{Verified address<br/>and both agreements?}
    C -- no --> Z[No email]
    C -- yes --> N{New articles<br/>this week?}
    N -- no --> Em[Kept as empty, no email]
    N -- yes --> L[Up to 10 per site,<br/>60 in all]
    L --> V[The AI compares them<br/>in groups of 10]
    V --> K[The 8 best,<br/>2 per site at most]
    K --> S[The AI summarizes each one]
    S --> F{Numbers of the summary<br/>found in the article?}
    F -- no --> B[Title and link only]
    F -- yes --> E[Email]
    B --> E
```

The two agreements are the summaries by an AI and the weekly email. They are checked when the email is created, before the AI and before sending.

## Which articles

- A week goes from the previous email to this one: 7 to 10 days. Articles older than that, or already sent, are left out.
- The AI sees the title, the first 500 characters and the names of the followed sites, which hint at the field of the reader. It names the 3 best of each group, three times in different groups.
- Between equally useful articles, each site gets one before any gets a second, and the sites quoted least recently go first.
- When the AI gives no usable comparison, all articles count as equal.

## Summaries

- One call per article, in the language of the account or of the team, from the first 2,000 characters.
- A summary with a number absent from the article is dropped. The article keeps its title and its link. This does not catch every mistake, so the email says that an AI wrote the summaries.
- Links always come from the stored articles, never from the AI.
- The AI runs locally with Ollama. Names, addresses and other personal data are removed from the text first.

## Status of an email

```mermaid
stateDiagram-v2
    [*] --> queued
    queued --> generating
    generating --> ready: summaries saved
    generating --> queued: failed
    generating --> failed: third failure
    ready --> sending
    sending --> sent
    sending --> uncertain: error or crash
    queued --> empty: nothing new
    queued --> setup_pending: no AI set up
    queued --> selection_required: too many sites
    queued --> cancelled: agreement withdrawn
    queued --> skipped: too late
```

| Status | Meaning | Next step |
|---|---|---|
| `queued` | Waiting for a worker, or for another try | Queued again every 15 minutes at most |
| `generating` | The AI is working; one of the 3 tries is used | `ready`, `queued` or `failed` |
| `ready` | Summaries saved, email not sent yet | `sending` |
| `sending` | Being sent | `sent`, or `uncertain` after an error, or after 10 minutes |
| `sent` | Given to the email server | Final |
| `empty` | No new article: no AI, no email | Final |
| `setup_pending` | The local AI is not set up | Resumes the same week once it is |
| `selection_required` | More active sites than the plan allows | Resumes the same week once sites are chosen |
| `cancelled` | Agreement withdrawn, address not verified or account paused | Final |
| `failed` | The 3 tries are used | Final |
| `uncertain` | Maybe sent, maybe not. Never sent again automatically: a missing email is better than two | Final; readable in the app |
| `skipped` | The next email is already due | Final |

## The first email

A new person does not have to wait for the next week. Once every active site has been read or is in error, they can ask for a first email, over the last 30 days. If it is empty or fails, they can ask again. The weekly one comes as usual.

## The email of a team

Each member has their own copy, sent to their address. The first copy to be written calls the AI and the others reuse its articles. See [Teams](TEAMS.md).

## After sending

- The email holds no tracking pixel and no redirected link.
- "Useful" and "Not for me" are signed links that need no login. The opinion and the articles read are stored with the email.
- `app:digest:stats` prints weekly totals: sent, read, useful. No account and no article appear in them.

## Limits

| Limit | Default | Setting |
|---|---|---|
| Articles per site | 2 | `DIGEST_ARTICLES_PER_SOURCE` |
| Articles per email | 8 | `DIGEST_ARTICLES_MAX` |
| Characters read per article | 2,000 | `DIGEST_CHARACTERS_MAX` |
| Tries | 3 | `DIGEST_ATTEMPTS_MAX` |
| Time to compare | 240 seconds | |
| Start of the last summary | 540 seconds | |
