# Arena

Arena runs round-robin leagues and knockout tournaments. Captains register teams, report scores and confirm results. Organizers manage entries, resolve disputes and track standings.

Vue 3 · Laravel 13 · SQLite · Docker Compose · English and Polish

[Figma](https://www.figma.com/design/E1Wnlt7UzRPz4ULVivRCxm/Strona-do-turniej%C3%B3w-esportowych?node-id=0-1&t=zuhjLlgZ2YevpWdQ-1) · Piotr Pezdan, Igor Harmala, Michał Zmuda

## Local development

Run from the repository root with Docker Compose installed.

```sh
docker compose up -d --build --wait
```

[Open Arena](http://localhost:8787) · [API reference](http://localhost:8787/docs/api) · [OpenAPI JSON](http://localhost:8787/docs/api.json)

The local stack binds to the loopback interface. Keep it private. Use `docker compose down` to stop it. The `arena-data` volume retains accounts, competitions and uploads.

To try a match, create two accounts in separate browser profiles. Each captain creates a team for the same game. One organizer creates a competition, both captains register their teams, and the organizer starts the competition after registration closes.

To grant local admin access, replace the example address with a registered account and refresh the page.

```sh
docker compose exec backend php artisan arena:admin player@example.com
```

## Public deployment

The public stack uses a separate database and exposes no host ports. Demo data, admin routes and API documentation are disabled. Email registration does not verify address ownership.

Run these commands in PowerShell with Docker Desktop running. Keep the host awake while the preview is online.

| Command | Purpose |
| --- | --- |
| `.\public.ps1 preview` | Start a temporary HTTPS preview |
| `.\public.ps1 status` | Display the active URL and service status |
| `.\public.ps1 stop` | Stop the stack and close the tunnel |

A [Quick Tunnel](https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/) gets a new URL each time it starts. Results refresh every 10 seconds in active tabs.

For a stable URL, configure a [named tunnel](https://developers.cloudflare.com/tunnel/) to forward to `http://web:8080` and preserve the original Host header. Store the connector token in `.secrets/tunnel_token`, stop any running preview and run `.\public.ps1 named -Hostname arena.example.com` with your hostname. Named tunnels and local deployments use Server-Sent Events.

The `arena-public_public-data` volume stores the database, application key and uploads. Protect its backups. Manage public accounts from the host using IDs from the activity log or catalog.

```powershell
docker exec arena-public-backend-1 php artisan arena:activity
docker exec arena-public-backend-1 php artisan arena:block user 42
docker exec arena-public-backend-1 php artisan arena:block team 7 --restore
```

## Discord sign-in

Create a [Discord application](https://discord.com/developers/applications) and register the exact redirect URL for each environment.

- **Local** — Add `http://localhost:8787/auth/discord/callback`. Set `DISCORD_CLIENT_ID` and `DISCORD_CLIENT_SECRET` in `.env`, then run `docker compose up -d`.
- **Public** — Save the client secret in `.secrets/discord-<client-id>.secret` as UTF-8 without a BOM. Start the preview or named tunnel with `-DiscordId <client-id>`. Register the HTTPS callback printed by the script and remove expired preview URLs.

Keep credentials out of version control. Rotate exposed secrets in Discord and update each deployment that uses them.

## Tests

Run the Laravel suite in a disposable container after building the local stack.

```sh
docker run --rm arena-backend php artisan test --compact
```

The HTTP smoke test requires Node.js 22+, PowerShell and an unused `arena-check` Compose project on port 8799. The cleanup command removes the test database.

```powershell
$previousPort = $env:APP_PORT
$env:APP_PORT = '8799'
docker compose --env-file .env.example -p arena-check up -d --build --wait
node qa/smoke.mjs
docker compose --env-file .env.example -p arena-check down -v
$env:APP_PORT = $previousPort
```

## Artwork

[Counter-Strike 2](https://store.steampowered.com/app/730/CounterStrike_2/) · [VALORANT](https://playvalorant.com/en-us/media/) · [League of Legends – Ashe](https://www.leagueoflegends.com/pl-pl/champions/ashe/)

Arena is an independent fan project.
