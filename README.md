# Signalist

Pick the sites you follow. Every week, get one email with their most useful
articles, each summarized in a few lines with its link.

<img src="docs/images/weekly-email.png" alt="A Signalist email: two articles, each with its source, title and short summary" width="600">

- Works alone or as a team, with shared sites and one common email.
- Summaries are written by an AI running on your own machine (Ollama).
- Past emails stay readable in the app.
- Everything exists in English and French, summaries included.
- AI agents such as Claude can read your articles over MCP.

**Status:** runs locally, not deployed. Stripe payments and real email delivery
have not been tested yet.

## Run it

You need Docker with Compose (or Podman), Make and Node 22.19+.

```bash
git clone https://github.com/thlaure/Signalist.git
cd Signalist
make install
docker compose exec app php bin/console lexik:jwt:generate-keypair
make front-dev
```

1. Open <http://localhost:5173> and create an account.
2. Confirm it from the email in Mailpit, <http://localhost:8025>. No email
   leaves your machine.
3. Add a site, then ask for your first email. It needs the AI below.

Next time, `make up` and `make front-dev` are enough. After a `git pull`, also
run `make db-migrate`.

### Turn on the summaries

```bash
docker compose --profile ai up -d ollama
docker compose exec ollama ollama pull qwen3:8b
```

Add this to `.env.local`, then run `docker compose restart`:

```bash
DIGEST_AI_URL=http://ollama:11434
DIGEST_AI_MODEL=qwen3:8b
```

Without a GPU, summaries are much slower. To use an Ollama you already have, or a
smaller model, see [the AI setup](docs/MVP.md#local-ai).

## Work on it

| Command | What it does |
|---------|--------------|
| `make tests` | PHPUnit |
| `make tests-api` | Behat, run after `make tests`: they share a database |
| `make quality` | CS Fixer and Rector (both edit files), PHPStan |
| `make front-test`, `make front-lint` | Vitest, ESLint |
| `make worker-failed` | Background jobs that failed, with the error |
| `docker compose logs -f messenger-digest` | Follow the writing of the emails |
| `make help` | Everything else |

| Folder | Content |
|--------|---------|
| `src/` | Symfony API: `UI` receives requests, `Domain` holds the rules, `Infrastructure` talks to the outside |
| `frontend/` | React app |
| `landing/` | Public site (Astro) |

Reading sites, calling the AI and sending emails happen in background workers,
never during a request.

The code also holds older features (bookmarks, search, social publishing). They
are off unless `SIGNALIST_MVP_ENABLED=false`.

## Go further

- [How it works](docs/README.md): architecture, reading sites, weekly email, teams, data, with diagrams
- [Reference](docs/MVP.md): API, settings, limits
- [Deployment](docs/DEPLOYMENT.md): production, Stripe, email
- [Personal data](docs/PRIVACY.md)
- [Contributing](CONTRIBUTING.md): not open to outside contributions yet
- [Report a security problem](SECURITY.md)

Proprietary code, all rights reserved: you can read it, not reuse it.
