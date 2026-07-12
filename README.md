# Runbook — API + MCP server

Backend for **Runbook**, a personal learning knowledge base. You ask an AI for
step-by-step instructions; instead of losing them after a few days, the AI
writes them into the app (via the MCP server) so they persist and can be
revised. Symfony 8.1 API, PostgreSQL, Docker. Same lean, no-third-party-libs
philosophy as the rest of the stack. The SvelteKit frontend lives in
`../runbook_ui`.

## Quick start

```bash
./bin/setup-dev.sh
```

This builds the containers, installs dependencies, creates the schema, and
seeds an admin user (`admin@runbook.local` / `runbook123` — change it). Then:

- API: <http://localhost:8090>
- Interactive API docs (Swagger UI): <http://localhost:8090/docs>

To run the steps yourself instead of the script:

```bash
docker compose up -d --build
docker compose exec php composer install
docker compose exec php php bin/console make:migration
docker compose exec php php bin/console doctrine:migrations:migrate
docker compose exec php php bin/console app:user:create admin@runbook.local 'runbook123' --name 'Admin' --admin
```

## Roles

- **Anyone** can read posts, guides and categories.
- **Signed-in users** can comment, like and bookmark.
- **Admins** (`ROLE_ADMIN`) author content under `/api/admin/*`. Grant/revoke:
  `docker compose exec php php bin/console app:user:grant-admin <email>`.

## MCP server (how the AI writes into the app)

The MCP server is a Symfony console command that speaks the Model Context
Protocol over stdio (JSON-RPC). It reuses the same domain services as the HTTP
API, and authors content as the user in `MCP_AUTHOR_EMAIL` (must be an active
admin — the seeded admin by default).

Tools: `list_posts`, `get_post`, `create_post`, `update_post`, `delete_post`,
`add_step`, `update_step`, `delete_step`, `reorder_steps`, `list_categories`,
`create_category`, `assign_categories`. Because the AI can both read
(`get_post`) and update, when it later realises it made a mistake it fixes the
actual post/step in place.

Run it manually (for a smoke test, type an initialize request and press enter):

```bash
docker compose exec -T php php bin/console app:mcp
```

### Wire it into an MCP client

**Claude Code:**

```bash
claude mcp add runbook -- docker exec -i runbook_php php bin/console app:mcp
```

**Claude Desktop** (`claude_desktop_config.json`) / **Cursor** (`~/.cursor/mcp.json`):

```json
{
  "mcpServers": {
    "runbook": {
      "command": "docker",
      "args": ["exec", "-i", "runbook_php", "php", "bin/console", "app:mcp"]
    }
  }
}
```

The `runbook_php` container must be running (`docker compose up -d`). Ask the AI
to "save this as a Runbook guide" and it will call `create_post` / `add_step`.

### Remote (app on a VPS, AI on your laptop)

The MCP server talks to the database in-process, so it runs **on the VPS**. Have
the MCP client launch it over SSH — the JSON-RPC just rides the SSH pipe, so no
code changes and it's encrypted/authenticated by SSH:

```json
{
  "mcpServers": {
    "runbook": {
      "command": "ssh",
      "args": ["you@your-vps.com", "docker exec -i runbook_php php bin/console app:mcp"]
    }
  }
}
```

Requirements: SSH **key** auth (so there's no password prompt), the container
running on the VPS, and `MCP_AUTHOR_EMAIL` set (in the server's `.env.local`) to
an admin that exists in the server's database. Create one on the VPS with
`app:user:create <email> <password> --admin`.

## Layout

- `src/Entity` — Post, Step, Category, Comment, PostLike, Bookmark, User, AccessToken
- `src/Repository` — intention-revealing queries (soft-delete filter encapsulated)
- `src/Service/ContentManager` — the single authoring service (HTTP + MCP share it)
- `src/Controller` — public reads + interactions; `Controller/Admin` — authoring
- `src/Mcp` — MCP tool registry; `src/Command/McpServerCommand` — the stdio loop
- `docs/openapi.yaml` — hand-maintained API spec (kept in sync with endpoints)
