# runbook

A Symfony **API** application (minimal skeleton, no webapp) running in Docker.
It is the backend for **Runbook**, a personal learning knowledge base: you ask
an AI for step-by-step instructions and, instead of losing them after a few
days, the AI writes them straight into the app (via the MCP server) so they
persist and can be revised.

- **Symfony:** 8.1 (API/microservice skeleton)
- **PHP:** 8.5 (FPM, Alpine)
- **nginx:** 1.31.2 (Alpine)
- **App URL:** http://localhost:8090
- **DB (host):** postgres on 5434

## Domain

- **Post** — one learning entry (title, summary, body). Belongs to many
  **categories**. A post is either *standalone* (content in the body) or a
  *guide* that groups other posts as an ordered list of **steps**. A `listed`
  flag (default true) controls whether it appears in browse surfaces (feed /
  search / category); unlisted posts are still reachable by URL and inside a
  guide — inline-created step posts default to unlisted.
- **Step** (`PostStep`) — an ordered reference from a guide (parent) to another
  post (child), with an optional guide-specific `note` (a lead-in that lives on
  the link, so a shared post can be annotated differently per guide). A step is
  just another post, so it can be viewed on its own and belong to several
  guides. Adding a step guards against self/duplicate/cycle links.
- **Category** — many-to-many with posts.
- **Comment**, **PostLike** (per-user toggle), **Bookmark** (per-user toggle).

Public reads (posts, steps, categories). Authoring is `ROLE_ADMIN`
(under `/api/admin`) or the AI via MCP. Any authenticated user can comment,
like, and bookmark.

## MCP server

The AI writes and repairs content through an MCP server implemented as a
Symfony console command speaking JSON-RPC over stdio (`bin/console app:mcp`).
It reuses the same domain services/repositories as the HTTP API — no separate
stack, no third-party MCP SDK. It authors content as the user in
`MCP_AUTHOR_EMAIL` (must be an active `ROLE_ADMIN` user).

## Rules

- **Follow the official Symfony documentation** (https://symfony.com/doc) when
  writing or changing any Symfony code. Verify APIs and patterns against the
  docs for the installed version (8.1) instead of relying on memory. See the
  `symfony-development` skill for the workflow and key doc links.
- Run all PHP/Symfony/Composer commands inside the `php` container, e.g.
  `docker compose exec php php bin/console <cmd>` and
  `docker compose exec php composer <cmd>`.
- Add libraries via `composer require` (Symfony Flex recipes) rather than
  hand-wiring configuration.
- Keep the project lean — it is API-only; only add packages a feature needs.
- Never hand-edit generated files: `composer.lock`, `symfony.lock`, `vendor/`,
  `var/`.
- **Keep the API docs in sync.** Whenever you add or change an endpoint
  (path, request/response shape, status codes, auth), update
  `docs/openapi.yaml` in the same change. The interactive docs (Swagger UI)
  are served at http://localhost:8090/docs and read that spec.

## Data access conventions

- Don't inline raw repository queries in controllers/services. Wrap them in
  intention-revealing repository methods (e.g. `findOneActiveById()`).
- Use `count()`/`EXISTS` for existence checks — never `findOneBy()`/`find()`
  just to compare against `null`.
- Encapsulate the soft-delete filter (`deletedAt IS NULL`) inside repository
  methods, not at call sites.

## Layout

- `src/` — application code (PSR-4 `App\` → `src/`); controllers in `src/Controller/`
- `config/` — routes, services, per-package config
- `public/index.php` — single HTTP entry point
- `docs/` — `openapi.yaml` (hand-maintained API spec) + vendored Swagger UI; served at `/docs`
- `compose.yaml`, `docker/` — container environment
