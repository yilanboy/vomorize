<div align="center">
  <h1>
    <img src="./public/favicon.svg" alt="Vomorize" width="32" height="32" align="absmiddle" />
    Vomorize
  </h1>
  <p>Memorize everyday English vocabulary and actually retain it — a six-stage spaced repetition (SRS) vocabulary learning platform based on the Ebbinghaus forgetting curve.</p>
  <p>
    <a href="https://vomorize.com"><strong>https://vomorize.com</strong></a>
  </p>
</div>

## Features

- **Six-Stage Spaced Repetition (SRS) Workflow**: Study systematically by level and group with preview and review cycles, supported by a learning dashboard (KPIs, due review queue, and daily check-in streaks).
- **Multiple Quiz Modes**:
    - **Standard Quiz**: Word-to-definition, definition-to-word, and audio-to-definition multiple choice
    - **Sentence Cloze**: Practice vocabulary in real-world sentence context
    - **Spelling**: Reinforce spelling recall
    - **Custom Quiz**: Mix and match multiple groups and quiz types freely
- **Guest Mode & Automatic Progress Sync**: Start practicing immediately without signing up; browser progress automatically merges into your account upon login.
- **AI Audio Generation & CDN Delivery**: Batch-generate word and example sentence audio with Laravel AI SDK, stored on Cloudflare R2 with automatic CDN cache purging.
- **Multi-Locale & Theme Support**: Supports Traditional Chinese (`zh_TW`), Japanese (`ja`), and Simplified Chinese (`zh_CN`), along with light, dark, and system themes.
- **Modern Account Security**: Email verification, two-factor authentication (2FA), and Passkeys (WebAuthn) powered by Laravel Fortify.

## Tech Stack

- **Backend**: PHP 8.3+, Laravel 13, Laravel Octane, Laravel Fortify, Laravel Wayfinder, Laravel AI SDK
- **Frontend**: Svelte 5, Inertia.js v3, Tailwind CSS v4, bits-ui, Vite Plus (`vp`), TypeScript
- **Testing & Quality**: Pest 5 (including Playwright Browser Testing), PHPStan / Larastan, Laravel Pint, `vp check`, `svelte-check`

## Requirements

- PHP >= 8.3
- Composer
- Node.js >= 26
- pnpm >= 12

## Getting Started

```bash
git clone <your-repo-url> vomorize
cd vomorize
composer setup
php artisan db:seed
composer dev
```

- `composer setup` installs PHP and JavaScript dependencies, copies `.env.example` to `.env`, generates `APP_KEY`, runs database migrations, and builds frontend assets.
- `php artisan db:seed` seeds levels, vocabularies, and sentence cloze questions. In the `local` environment, it also creates a demo user (`test@example.com` / `password`).

## Audio Generation & Optional Configuration

If you want to generate TTS audio and serve it via Cloudflare R2 / CDN, configure the following optional variables in `.env`:

| Variable                                                                         | Description                              |
| -------------------------------------------------------------------------------- | ---------------------------------------- |
| `OPENAI_API_KEY`                                                                 | API key for AI audio generation          |
| `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_ENDPOINT`, `R2_URL`, `R2_BUCKET` | Cloudflare R2 storage configuration      |
| `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_KEY`, `CLOUDFLARE_ZONE_ID`                  | Cloudflare CDN cache purge configuration |

Generate audio files for specific vocabulary IDs (single ID, comma-separated list, or range):

```bash
php artisan generate:audio --id=1-100
```

## Testing & Code Quality

Install Playwright Chromium before running browser tests:

```bash
pnpm exec playwright install chromium
```

Common verification and formatting commands:

```bash
# Full CI check (vp check, svelte-check, vp test run, Pint, PHPStan, Pest)
composer ci:check

# Backend lint, static analysis, and test suite
composer test

# Auto-format PHP files with Pint
composer lint

# Check and auto-fix frontend / Markdown formatting
pnpm run check:fix

# Run Svelte / TypeScript type checking
pnpm run types:check
```

## License

This project is open-sourced software licensed under the [MIT License](https://opensource.org/licenses/MIT).
