# Privacy operations and supplier agreement draft

This is implementation documentation and an operator completion template. It does not establish that a deployment complies with applicable law or that any supplier agreement has been executed.

## Implemented controls

Authenticated Settings and `/api/v1/user/*` endpoints support display-name correction, JSON export, purpose-specific consent, consent withdrawal, processing restriction and password-confirmed account deletion. Each consent records the version of the text that was shown (`UserConsent::TEXT_VERSION`). Exports include account dates, subscription, invitations, team activity, owned reading data, tags, newsletters, search/answer history, social drafts/publications, consent history and access metadata; they exclude passwords, signing material, authorization codes, OAuth/session tokens and other users' private records.

Deleting an account erases personal feeds/articles/bookmarks, private annotations, searches, drafts, external credentials, SDK sessions and consent/audit records. A restricted anonymized tombstone prevents stale JWT access until physical deletion. Shared content with remaining members stays in its workspace; attribution is anonymized and administration must be transferred when needed. Subscriptions that can still be charged, late ones included, must be cancelled first. Seat updates are queued after membership changes. Remote public posts, payment records and third-party copies require separate operator/provider handling.

AI, RSS, newsletters, synchronization and publishing recheck active ownership, processing restriction or applicable consent at their processing boundaries. External AI ports receive minimized source text and known names/common identifiers are removed. This does not detect every person name or every sensitive datum. Private bookmark notes never enter AI prompts. Raindrop notes leave the application only when the user selects note sync. Social publishing requires approval of the actual text and a currently matching connected account identity.

PHP authorization values use sodium secretbox. Bluesky SDK stores use AES-GCM with authenticated owner/kind/record context. Encryption keys are operator-provisioned; no key is generated or stored in this repository. HTTPS verification remains enabled. Logs and access audit records use metadata rather than raw provider tokens or AI inputs.

Optional retention: 90-day unbookmarked articles (both personal and shared bookmarks protect them), expired OAuth attempts/sessions, seven-day unconfirmed waitlist entries, 30-day access events, deleted-account tombstones, accounts whose address was never confirmed, billing links and invitations (30 days after they expire), and 60-day usage counters. An account unused for two years is erased, 30 days or more after a warning email; one with an open subscription, or whose team would lose its last administrator, is kept. Use means the app, an agent or a rating link of an email, recorded to the day (`last_active_at`). All this is on in the production image and off elsewhere. Failed jobs stay in Redis (`signalist_failed`) until the operator retries or removes them; infrastructure logs, backups and remote services need additional retention and deletion procedures.

## Weekly digest (MVP edition)

Digest generation requires a verified email, unrestricted processing and both `newsletter` and `external_ai` consents granted before the cutoff of the edition (the day and hour chosen by the reader, or by the team). Consent is checked again immediately before inference and before sending; withdrawal cancels the edition. Inference uses a local Ollama endpoint only, so article text does not leave the deployment. Prompts contain cleaned, anonymized article titles and text, the anonymized titles of the followed sources, the anonymized reading goal, and the anonymized titles of the articles rated in the last six months; account IDs, email addresses and source URLs are excluded. Stored editions keep titles, links, source names and summaries, and the titles and links of the articles left out; they are included in the JSON export and erased with the account. So are the articles read and the opinions given ("useful" or "not for me"), and the day, hour and timezone of the email. The email contains no tracking pixel and no redirected link: an opinion is recorded only by the page its link opens. `app:digest:stats` prints totals only, without any account or article. Sites without a feed are read page by page, without any account data in the requests. Removing a source deletes its articles but keeps already archived editions.

## Teams

A team keeps its members, their role and join date, its invitations (address, role, inviter) and its editions. Members see each other's display name; only administrators see addresses. The invited person sees the name of the team and the display name of the inviter, in the email and in the app. Personal sources and digests stay private. Leaving removes the membership and the invitations that person sent; editions already received stay until the team closes. Team editions are part of the personal export.

## AI agents

A user can create keys that let an AI agent read their digests, sources and articles, teams included. Keys are stored hashed, with a name, an expiry and the last use; the export lists them without the secret, and deleting the account or resetting the password deletes them. A paused account refuses its agents. Email addresses, phone numbers, IP addresses and the names of the author and of the user are masked in what an agent reads, and a source is given by its title and website: its full address can hold a password. What an agent reads leaves the deployment for the provider the user chose: the settings page and the public privacy page say so.

## Look of the emails

A person, or the administrators of a team, choose a color, a layout, a name and a logo for the emails. The logo is stored in the database and travels inside the email, so opening it calls no server. The personal look is exported and erased with the account; the look of a team belongs to the team.

## Tickets and messages to the creator

A ticket becomes an issue of the GitHub repository set by the operator. When that repository is public, anyone can read it: the form says so. The account name and email address are never sent, and addresses, phone numbers and the display name of the author are masked in the text, which does not detect every personal detail. The app keeps the title, the link and the votes; the text is erased here once GitHub has it. Deleting an account erases its votes and unsent tickets and detaches the others from it, but what is on GitHub stays there and must be removed by the operator on request. A private message goes to the contact address by email with the address of its author, and is not stored in the database.

## Screens people change

A request sends the words of the user and the code of the current screen to the local AI, never an article. It needs the `external_ai` consent. The last five requests and the code are stored, exported and erased with the account. A screen kept by a team belongs to the team: it no longer refers to its author, but members read the request. What people type or tick in a screen (notes, stars, filters) stays in the storage of their browser and never reaches the server, so it is neither exported nor erased with the account.

## Operator and supplier register to complete before public launch

| Field | Required deployment decision |
| --- | --- |
| Controller/operator | Legal identity, address, privacy contact, representative/DPO where applicable |
| Purposes/legal bases | Authentication, reading, collaboration, optional processing and billing |
| Hosting/backup | Provider, locations, access controls, backup lifetime and restore/deletion policy |
| Email supplier | Provider, sender identity, delivery logs, retention and deletion process |
| AI supplier | Weekly digest: local Ollama, no external supplier. Other AI features deferred; record exact provider/model, input categories, purposes, training use, retention, locations and agreement before enabling |
| Stripe | Contract/account configuration, payment roles, statutory retention and request handling |
| Raindrop/LinkedIn/X/Bluesky | User-authorized functions, scopes, retained data, revocation and remote deletion process |
| Analytics | Off by default; record configured Plausible deployment and public-page data collection if enabled |
| Security incidents | Responsible contacts, detection, containment, notification and evidence retention procedure |

For each processor agreement, document subject matter/duration, nature and purpose, data categories, data subjects, documented instructions, confidentiality, security, subprocessors, assistance with rights/incidents, return/deletion and audit arrangements. Assess any international transfer mechanism for the actual deployment. These entries require actual contracts and operator decisions. The official [GDPR text](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX%3A32016R0679) and [EU controller/processor standard clauses](https://commission.europa.eu/publications/standard-contractual-clauses-controllers-and-processors-eueea_en) provide the primary reference framework.

Complete the public English/French privacy and terms drafts with these deployment details before accepting production registrations or waitlist requests. Exercise deletion/export/restriction and provider revocation in staging using non-sensitive test data; verify backup handling separately.
