# WandaStudio

**WandaStudio** is a MediaWiki companion extension to [Extension:Wanda](https://www.mediawiki.org/wiki/Extension:Wanda) that provides a dedicated, privacy-first multi-source research and synthesis workspace at `Special:WandaStudio`.

Built with **Wikimedia Codex** and Vue 3, WandaStudio lets wiki readers and editors select up to 15 wiki pages (or a Category) and transform live page revisions into grounded, interactive deliverables — without sending private wiki content to external third-party notebooks.

## Features

- **Curated Multi-Source Grounding:** Select specific pages or a Category (up to 15 pages / 60,000-character dynamic water-filling budget). Automatically resolves `#REDIRECT`s (with permission re-checks), compacts `{{Infobox ...}}` templates, strips noisy `<ref>` / `{{Navbox}}` / `<gallery>` markup, and preserves lead + middle + tail sections on very long articles.
- **Multi-Turn Research Dialogue:** Source-grounded Q&A with 6-turn conversational follow-up memory, clickable inline wiki citations, and hoverable prose excerpts.
- **Synthesis Studio (5 Interactive Codex Views):**
  - **Briefing Doc:** Executive Summary, Key Facts & Takeaways, Cross-Source Connections, and Source Breakdown cards.
  - **FAQ & Study Guide:** Tabbed `CdxTabs` + `CdxAccordion` FAQ, Glossary grid, and collapsible Self-Check Quiz.
  - **Chronological Timeline:** Vertical spine timeline with `CdxInfoChip` date badges.
  - **Interactive Mind Map:** Expandable thematic branches with click-to-ask subtopics.
  - **Audio Overview Podcasts:** Three formats (`Deep Dive` 2 hosts, `Debate` 2 hosts, `Brief` 1 host) with Cloud Neural WAV synthesis (Gemini Multi-Speaker TTS & OpenAI `/v1/audio/speech`), speed controls (`0.75x–2x`), WAV download, and a built-in Browser Multi-Voice Web Speech Player fallback.
- **All 5 Wanda LLM Providers:** Works seamlessly with `gemini`, `openai`, `anthropic`, `azure`, and local `ollama`.

## Requirements

- MediaWiki `>= 1.43.0` (1.43 LTS and newer)
- [Extension:Wanda](https://www.mediawiki.org/wiki/Extension:Wanda) installed and configured

## Installation

1. Clone or place this extension in `extensions/WandaStudio`.
2. Add the following to `LocalSettings.php` (after loading `Wanda`):

```php
wfLoadExtension( 'WandaStudio' );
```

3. Visit `Special:WandaStudio`.

## Configuration

WandaStudio automatically inherits your existing `Wanda` settings (`$wgWandaLLMProvider`, `$wgWandaLLMModel`, `$wgWandaLLMApiKey`, `$wgWandaLLMApiEndpoint`, `$wgWandaAllowedNamespaces`).

Optional dedicated cloud TTS overrides (for example, when using `anthropic`, `azure`, or `ollama` for text generation):

```php
$wgWandaStudioTTSProvider = 'openai'; // 'gemini' or 'openai'
$wgWandaStudioTTSApiKey = 'sk-...';
$wgWandaStudioTTSModel = 'tts-1';
```

## Development & Testing

```bash
# PHP linting (parallel-lint, phpcs, minus-x)
composer install
composer test

# JS / CSS / i18n linting and Jest unit tests
npm install
npm test
```

## License

GPL-2.0-or-later
