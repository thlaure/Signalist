# How Signalist reads a site

A person pastes the address of a site. Signalist finds its articles, with or without an RSS feed, and stores them in the same way. The rest of the product does not know where an article comes from.

No AI is involved here. Fixed rules read the pages, so the same page always gives the same result and reading costs no token. AI only comes later, to choose and summarize the stored articles.

## Finding the articles

The first crawl tries four ways, from the most to the least reliable, and stops at the first one that works.

```mermaid
flowchart TD
    A[Address of a site] --> B{Is it a feed, or does<br/>the page announce one?}
    B -- yes --> F[Read the feed]
    B -- no --> R{Does the site refuse<br/>AI tools?}
    R -- yes --> X[Error: refused]
    R -- no --> C{Is there a feed at<br/>a usual address?}
    C -- yes --> F
    C -- no --> D{Does the sitemap list<br/>dated pages here?}
    D -- yes --> P[Open the recent pages]
    D -- no --> E{Does the page link<br/>to articles?}
    E -- yes --> L[Open the links]
    E -- no --> N[Error: no_feed]
    F --> S[(Table: article)]
    P --> S
    L --> S
```

1. **Announced feed.** The page names its feed in a `<link rel="alternate">` tag.
2. **Hidden feed.** The feed exists but no page mentions it: `/feed`, `/rss.xml`, `/atom.xml`, `/feed.xml`, `/index.xml`, in the section of the address and at the root.
3. **Sitemap.** The file a site writes for search engines. Only pages with a date count, in the section asked for (`/blog` keeps `/blog/…`) and in one language.
4. **Links of the page.** Used when nothing else works. See below.

When a feed is found, its address replaces the one of the site. Otherwise the way that worked is remembered (`is_read_from_pages`, `is_read_from_links`) and used directly next time.

## Comparing the links with the last visit

A list of links has no dates. A link is news when it was not there last time.

```mermaid
sequenceDiagram
    participant W as Worker
    participant S as Site
    participant D as Database
    Note over W,D: First visit: the starting point
    W->>S: Read /blog
    S-->>W: Links A, B, C
    W->>S: Open the first pages
    W->>D: Store those with a recent date
    W->>D: Remember A, B, C
    Note over W,D: Six hours later
    W->>S: Read /blog
    S-->>W: Links D, A, B, C
    W->>D: Which ones are known?
    D-->>W: A, B, C
    W->>S: Open D only
    W->>D: Store D
```

- Links in menus and footers, files, tags, categories and account pages are left out.
- In a section such as `/blog`, the links of that section are kept. Elsewhere, only addresses that look like titles or hold a number are.
- An article without a date found on the first visit is not stored: it may be years old. Found later, it gets the date of its discovery.
- When no link is known any more, the site has probably been redesigned. That visit becomes a new starting point.
- A site is accepted when one of its pages has a publication date. Without any date, at least three pages must look like articles, and the address must not be a home page.

## Reading an article

`ArticlePageParser` uses the tags that sites write for search engines and social networks. It has no rule for a given site.

| Field | Where it is read, in order |
|---|---|
| Title | `og:title`, JSON-LD `headline`, `<title>` |
| Date | JSON-LD `datePublished`, date `<meta>` tags, `<time>`, then a date in plain words next to the main title, in English or French |
| Text | Paragraphs of `<article>`, of `<main>`, then of the page; without paragraphs, any long text below the title |

"Updated on…" is not a publication date. `04/12/2026` is ignored on an English page, because it can be in April or in December.

## Repeating

```mermaid
stateDiagram-v2
    [*] --> Pending: address added
    Pending --> Active: articles found
    Pending --> Error: nothing found, refused, no answer
    Active --> Active: every six hours
    Active --> Error: no list any more, refused, no answer
    Error --> Active: next crawl succeeds
```

After a `no_feed` error, the next crawl tries all the ways again.

## Limits

| Limit | Value | Why |
|---|---|---|
| Pages opened per crawl | 10 | Do not overload the site |
| Articles kept per crawl | 5 | Keep the daily quota for the other sites |
| Links compared | 200 | Longer lists are archives |
| Pages remembered per site | 500 | Enough for every link still listed |
| Age of an article | 30 days | Older ones never enter a digest |
| Page, sitemap | 4 MB, 10 MB | Hostile files |

Every request goes through `WebClient`: public addresses only, short timeouts, at most three redirects.

## What a site can refuse

Requests are sent under the name `Signalist`, which a `robots.txt` can use. A refusal is final until the next crawl, and shown to the person:

- a `robots.txt` rule, or `Content-Signal: ai-input=no`;
- a rights reservation for text and data mining: `tdmrep.json`, or a `tdm-reservation` header or tag;
- `noai` in a robots tag or header.

A `robots.txt` that answers with a server error allows nothing until it works again.

## What does not work

- Pages that JavaScript builds in the browser: their HTML holds no link.
- Pages behind a login or a paywall.
- Sites that block robots.
- Articles that say nothing about themselves and are shorter than 600 characters.

## Where the code is

| Class | Role |
|---|---|
| `CrawlFeedMessageHandler` | Reads one site, stores its articles, records the error |
| `WebsiteCrawler` | Tries the ways in order, compares with the last visit |
| `HttpWebsiteReader` | Rules, usual feeds, sitemap and links of a site |
| `ArticlePageParser` | Title, date, text and links of a page |
| `WebClient` | The only way out to the web |
