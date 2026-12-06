# Nullin

**An open-source, self-hostable Telegram bot written in PHP.**
AI assistant, media downloader, inline tools, and multiplayer games in one bot, with native Persian (Farsi) and Jalali calendar support.

---

## Features

### AI
- Conversational AI assistant with per-chat memory
- Streaming replies with a stop button
- Voice message transcription (speech-to-text)
- Image generation
- Web search and Wikipedia lookups
- Automatic fallback across multiple API keys and models

### Downloader
- Download media from links on many sites (powered by yt-dlp, gallery-dl, and cobalt)
- Configurable size limit and optional proxy

### Inline mode and tools
- Weather, currency rates, unit converter, calculator
- Link checker and URL shortener
- Website screenshots
- Fancy text fonts, GIF search, quote stickers
- Jalali (Persian) calendar and date tools
- Price cards, music/Spotify lookup, Telegram story tools

### Multiplayer games
Chess (with a built-in engine), Tic-Tac-Toe, Connect Four, Gomoku, Dots and Boxes, Memory, Rock-Paper-Scissors, and Math Duel. Games work in groups and through inline mode.

### Administration
- Broadcast messages to users
- Giveaways
- Required-channel membership check
- User banning
- Automatic data backup to a GitHub branch

---

## Tech stack

| Part | Technology |
|------|------------|
| Core bot | PHP 8.3 (CLI, long polling with worker processes) |
| Database | SQLite (default) or PostgreSQL (`DATABASE_URL`) |
| Helpers | Python 3 (yt-dlp, gallery-dl, Telethon, Pillow), Node.js (cobalt, quote API), FFmpeg |
| Deployment | Docker, Railway |

---

## Project structure

```
bot.php            Entry point (long-polling daemon)
config.php         Configuration, read from environment variables
src/
  Core/            Telegram API, database, AI, users, UI helpers
  Handlers/        Message, callback, and inline handlers
  Features/        AI panel, downloader, weather, currency, tools, ...
  Games/           Chess, Connect Four, Gomoku, and more
  Sites/           Downloader integrations (cobalt, gallery-dl, scrapers)
bin/               Python helper scripts
public/            Optional web entry point
Dockerfile         Full production image
railway.json       Railway deployment config
```

---

## Getting started

### 1. Create a bot
Talk to [@BotFather](https://t.me/BotFather), create a bot, and copy the token.

### 2. Set environment variables

| Variable | Description |
|----------|-------------|
| `BOT_TOKEN` | Telegram bot token (**required**) |
| `BOT_USERNAME` | Bot username |
| `ADMIN_IDS` / `OWNER_ID` | Telegram user IDs with admin rights |
| `GEMINI_KEYS` | Comma-separated Gemini API keys for the AI assistant |
| `GROQ_KEYS` | Optional Groq keys (free-tier AI and speech-to-text) |
| `DATABASE_URL` | PostgreSQL URL (optional; SQLite is used if empty) |
| `REQUIRED_CHATS` | Channels users must join, or `-` to disable |
| `CF_ACCOUNT_ID`, `CF_API_TOKEN` | Cloudflare keys for image generation (optional) |
| `GIPHY_API_KEYS` | GIF search (optional) |
| `MICROLINK_API_KEYS` | Screenshots (optional) |
| `GITHUB_TOKEN`, `GITHUB_REPO`, `DATA_BRANCH` | Automatic data backup (optional) |
| `DL_MAX_MB`, `DL_PROXY` | Downloader limits and proxy (optional) |

All optional variables can be left empty. The related feature is simply unavailable.

### 3. Run with Docker (recommended)

```bash
docker build -t nullin .
docker run -d --name nullin \
  -e BOT_TOKEN=123456:ABC... \
  -e ADMIN_IDS=your_telegram_id \
  -e GEMINI_KEYS=your_key \
  -v nullin-data:/app/data \
  nullin
```

### 4. Run on Railway
This repo includes a `railway.json`. Create a new Railway project from the repo, add the environment variables above, and deploy. Add a PostgreSQL plugin and set `DATABASE_URL` if you want persistent storage across deploys.

### 5. Run without Docker
Requires PHP 8.3 with `pdo_sqlite` (or `pdo_pgsql`), `pcntl`, and `intl`, plus Python 3, FFmpeg, and yt-dlp for the downloader.

```bash
export BOT_TOKEN=123456:ABC...
php bot.php
```

---

## Contributing

Contributions are welcome.

1. Fork the repository
2. Create a branch: `git checkout -b my-feature`
3. Make your changes and check syntax: `find . -name '*.php' -print0 | xargs -0 -n1 php -l`
4. Open a pull request describing what you changed and why

Bug reports and feature requests are welcome in Issues.

---

## License

Add your license here (for example MIT) and include a `LICENSE` file in the repository root.

---

## Author

Created and maintained by **Arown** ([@nxqyz](https://t.me/nxqyz)).
