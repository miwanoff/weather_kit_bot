
# weather_kit_bot

Educational PHP Telegram WeatherBot.

Stack: PHP 8.x, XAMPP, Cloudflare Quick Tunnel,
Telegram Bot API, OpenWeatherMap.

No frameworks, Composer or database.
Public document root: `public/`.

## Entry points

- `public/webhook.php` — Telegram webhook endpoint (POST only,
  validates webhook secret).
- `webhook-control.php` — CLI tool for managing webhook:
  `set <https-url>`, `info`, `delete`.
- `functions.php` — shared bot functions.
- `config.php` — configuration loader.
- `.env.example` — configuration template without secrets.

## Configuration

- Required: `BOT_TOKEN`, `WEBHOOK_SECRET`, `WEATHER_API_KEY`.
- Optional: `AI_PROVIDER` (default `mock`), `AI_API_KEY`,
  `AI_MODEL`, `CF_ACCOUNT_ID`, `ALLOWED_CHAT_IDS`.
- `ALLOWED_CHAT_IDS` is a comma-separated list.
- `.env` is gitignored.
- Use `.env.example` to understand configuration.

## Development rules

- Preserve existing functionality.
- Prefer simple PHP functions and reuse existing code.
- Do not introduce new dependencies without approval.
- Before significant changes, propose a short plan.
- Make minor implementation decisions independently.
- Ask for clarification only when a decision significantly
  affects requirements, architecture or security.

## Security

- Never read, modify or expose `.env` or other secret files.
- Never hardcode API keys or tokens.
- Keep secrets out of Git, logs and documentation.
- Preserve webhook secret validation.
- Keep secret and service files outside the public document root.
- Do not execute real API requests or start the live bot
  without explicit approval.
- Do not execute Git push without approval.

## Behavior

- Process private Telegram chats only.
- Handle geolocation messages before text commands.
- Preserve existing commands, menus and city buttons.
- Use `getAnswer()` for unrecognized text messages.
- Use OpenWeatherMap as the source of weather data.
- Preserve weather icon fallback behavior.
- Keep user-facing messages in Ukrainian.

## Testing and verification

- Use mock data for local automated tests.
- Verify PHP syntax with `php -l`.
- Check existing functionality after changes.
- Run relevant tests and report results.
- Report known limitations and unresolved issues.
- Live Telegram testing is performed by the developer.

## Known limitations

- `ALLOWED_CHAT_IDS` is defined but not enforced yet.
- City coordinates are hardcoded in `public/webhook.php`.
- No automated test suite exists yet.
- No CI pipeline.
