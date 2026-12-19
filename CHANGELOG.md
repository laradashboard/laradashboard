# Changelog

All notable changes to **Lara Dashboard** are documented in this file. This project follows [Semantic Versioning](https://semver.org/).

> **Latest release:** [v1.6.1](https://github.com/laradashboard/laradashboard/releases/tag/v1.6.1) • [View all releases](https://github.com/laradashboard/laradashboard/releases)

---

## [v1.6.1] — 2026-12-19

### Fixed

- **Fix:** Inline (static) date pickers no longer spill out of their card on phones. Below the `sm` breakpoint the calendar matches the field's width (never wider than its normal size) and the day grid shrinks to fit. The month dropdown and year use a smaller font so they stay on one line.
- **Fix:** Module ZIPs built on Windows with `php artisan module:zip` now install on Linux servers. The archive stored paths with backslashes (`Crm/app\Models\Contact.php`), which Linux unpacks as single files with backslashes in their names instead of folders, so the module could not load. Paths now always use forward slashes. **Rebuild any module ZIP that was packaged on Windows.**
- **Fix:** `php artisan core:zip` run on Windows has the same fix. On Windows it also put things in the package that it should leave out, because several excludes only matched forward-slash paths: installed modules, `bootstrap/cache` (a cached `config.php` there can hold the app key and database password), nested `node_modules` folders and `public/hot`. **Don't share a core ZIP you built yourself on Windows.** The official release package is built on Linux and was not affected.
- **Fix:** Meta descriptions built from a post's excerpt or content are now plain text cut at a whole word, with an ellipsis. Before, they could end mid-word, glue paragraphs together ("fix.Next") or show HTML entities such as `&amp;`.
- **Fix:** When AI is unavailable, the fallback SEO meta (`generate-seo-meta` with `allow_fallback=true`, and the SEO drawer) now uses the post's excerpt for the description and social description. It only uses the first sentences of the body when there is no excerpt.
- **Fix:** `/robots.txt` is now served by Laravel, and `public/robots.txt` is removed. The static file used a relative `Sitemap: /sitemap.xml` line, which crawlers ignore. The route keeps the same rules and adds an absolute `Sitemap:` URL from `APP_URL` when a module serves `/sitemap.xml`. **If you customised `public/robots.txt`, move those rules into `App\Http\Controllers\RobotsTxtController`.**

### Chore

- **Chore:** CI keeps Playwright below 1.66. CI installs npm packages fresh, so it picked up Playwright 1.66.0, which the Pest browser plugin cannot connect to, and the browser login test failed on every pull request.

## [v1.6.0] — 2026-12-06

### Added

- **Feature:** AI Models screen (**Settings → AI Models**, `settings.edit`). Admins choose which models each provider (OpenAI, Claude, Gemini, Ollama) offers in the Model pickers on Settings → Integrations: add a model ID as soon as a provider releases it (with an optional label and max output tokens), hide models they don't use, make one the default, mark models as retired, and reset a provider back to the built-in list. Changes are stored as settings, so they survive deploys. Built-in models come from the new `models` / `retired` lists in `config/ai.php`, read by `App\Services\Ai\AiModelCatalog`.
- **Feature:** Retired models are replaced automatically. If a saved model is marked retired, the provider default is used instead, so AI keeps working after a provider retires a model. Settings → Integrations flags a retired saved model, and the auto-replace can be turned off on the AI Models screen.
- **Feature:** **Test connection** button on Settings → Integrations. It sends a short request with the saved key and model and shows the provider's reply, model and latency, or the provider's own reason when it refuses the key.
- **Feature:** `php artisan ai:check [provider] [--all] [--offline]` shows the AI configuration (configured providers, model in use, saved model, default) and the last AI error, then sends a test request. It exits non-zero when a call fails.
- **Feature:** The MCP `get-site-health` tool now includes AI provider and model status and the last AI error.
- **Feature:** Sidebar "Upgrade to Pro" card linking to the Pro modules in the marketplace (`/marketplace?type=pro`). It only shows to users with `module.view`, and only when no premium module (CRM, Dashboard Pro) is enabled. Configure or turn it off with `config('laradashboard.upgrade_prompt')` (`UPGRADE_PROMPT_ENABLED`, `UPGRADE_PROMPT_URL`).

### Changed

- **Change:** AI failures are no longer hidden. Unknown models, refused keys, unreachable providers and replies that aren't valid JSON now raise a clear error (`App\Exceptions\Ai\AiProviderException`, `AiNotConfiguredException`) that names the provider and model, and the error is recorded for site health. Before, these silently produced generic output.
- **Change:** AI SEO generation saves nothing when AI fails. The LaraBuilder SEO drawer still fills the fields from the title and content when AI is unavailable, but now shows an "AI Unavailable" warning with the reason instead of a success message. The MCP `generate-seo-meta` tool returns an error and saves nothing when AI is unavailable, unless you pass `allow_fallback=true`. Its result says which provider and model were used and whether the meta came from AI or the fallback. It keeps existing canonical and robots settings. MCP clients that relied on the silent fallback must now pass `allow_fallback=true`.
- **Change:** Claude defaults to `claude-opus-5-5` (Sonnet 5.5 and Haiku 5.5 are also offered, up to 128K output tokens), and Gemini defaults to `gemini-3.6-flash`. Claude 3.x and Gemini 1.5 model IDs, as well as the GPT-4o, GPT-4 and GPT-3.5 IDs, are listed as retired. Claude requests no longer send `temperature`, and they read the text block that follows extended thinking.
- **Change:** If the default AI provider has no API key, a configured provider is used instead of failing.

## [v1.5.4] — 2026-11-16

### Added

- **Feature:** Scheduled posts and pages now publish themselves. The new `posts:publish-scheduled` command runs every minute from the scheduler and publishes anything whose publish date has arrived. Posts are saved one by one, so observers and hooks run as if an editor had published them. Your server needs the Laravel scheduler cron (`php artisan schedule:run`) running.
- **Feature:** The LaraBuilder columns block stacks on phones ("stack on mobile", on by default). The editor's tablet and mobile previews now stack the same way the published page does.
- **Feature:** Large pixel headings (32px and up) shrink on small screens, down to 60% of the chosen size at most, so a big hero headline no longer wraps one word per line on a phone. Desktop sizes stay the same, and the editor preview matches.
- **Feature:** `Post::plainExcerpt()` returns readable listing text: the saved excerpt, or plain text taken from the rendered content.

### Security

- **Fix:** Remote code execution through the Settings and Theme image uploads (GHSA-r9ch-j892-qrh2). Any user with `settings.edit` (including the default Admin role) could upload a `.php` file as a logo or favicon. It was saved in `public/uploads/settings/` under its own extension, where the web server would run it. Image uploads now only accept jpg, jpeg, png, gif, webp, avif, bmp, ico and svg; the file type is detected on the server and must match the extension, raster images must decode, and SVGs are sanitized before they are saved. Replacing an image only deletes old files inside `uploads/`. The Apache `.htaccess` also refuses to run PHP under `uploads/` and `images/uploads/`. **On Nginx, add a similar rule, and check `public/uploads/` for unexpected `.php`, `.phtml`, `.phar` or `.pht` files** on sites where other users have `settings.edit`.
- **Fix:** Media file names are escaped everywhere the media library and media picker show them (thumbnails, previews, the view, play and copy buttons, the audio info panel). A file name with HTML or quotes in it could run script in the admin.
- **Fix:** Post titles, statuses and category names are escaped in the posts and pages list.

### Fixed

- **Fix:** Post excerpts made from LaraBuilder content are no longer empty, and no longer show CSS or script code. The blocks are rendered before the text is taken out.
- **Fix:** Email template previews (the template's own page, the notification page and the notification form) fill `{variables}` with sample data. The template preview now loads in an isolated frame, so admin styles no longer change how the email looks. Editors still get the raw `{variables}` when they reuse a template's content.
- **Fix:** The Editor role's default permissions now match the Posts and Pages screens and menu: `post.create`, `post.view`, `post.edit`, `post.publish`, plus `media.view` and `media.create` for featured images. New installs and the role seeder use the same list.
- **Fix:** Counting post views works on MySQL and MariaDB again. `CAST(... AS INTEGER)` only works on SQLite and PostgreSQL, so MySQL and MariaDB now get `UNSIGNED`.
- **Fix:** LaraBuilder blocks with empty margin or padding fields no longer output broken CSS such as `margin-top: ;`.
- **Fix:** Choosing a block from the slash menu with Enter no longer adds an extra empty block, and the `/heading` command text is no longer carried into the new block.
- **Fix:** Uploading several modules that already exist no longer mixes up the replace dialogs. The upload queue now waits for your decision on each module before it goes on to the next.
- **Fix:** On pages with a side form (for example tags or stages), the sticky table header no longer sits hundreds of pixels below the table.
- **Fix:** Image thumbnails in the media library and media picker now show the whole image instead of cropping it.
- **Fix:** Created and updated dates in data tables stay on one line, and dates from the current year leave out the year (the full timestamp is shown on hover). A scheduled post's date in the posts list is shorter too.
- **Fix:** The LaraBuilder footer block's default copyright shows the current year instead of 2024.
- **Change:** The datetime picker has a new `defaultToNow` prop. It is on by default; turn it off so optional dates such as a date of birth start empty instead of today's date.
- **Fix:** In the builder, empty columns and sections have a clearer drop area, and it can be seen on dark backgrounds.

## [v1.5.3] — 2026-11-15

### Security

- **Fix:** Stored XSS through a custom menu item's link (GHSA-883p-xm36-3p99). A `javascript:` target was rendered straight into the public navigation's `href`. Menu item targets now only accept `http`, `https`, `mailto`, `tel` and `sms` links (or relative ones), checked when saving and again when rendering, so existing items are protected too. Invisible control characters in front of the scheme (e.g. `\x0Cjavascript:`) are stripped before the check, the same way browsers read the link.
- **Fix:** Social login sign-ups now get the same protections as the registration form (GHSA-w29c-wmgq-hfrc). New accounts created through Google, GitHub and the other providers count toward the per-IP daily registration limit and go through the spam-name and email checks; returning social users are not affected. Before, social sign-up skipped all of these.
- **Fix:** The Ollama base URL check now recognises cloud metadata addresses written as IPv6 in any notation (GHSA-7447-x4w9-pc4p). `::ffff:a9fe:a9fe`, `0:0:0:0:0:ffff:a9fe:a9fe`, `::a9fe:a9fe` and `64:ff9b::a9fe:a9fe` all mean `169.254.169.254` and are now blocked like the dotted form already was.

### Fixed

- **Fix:** Core upgrades and module installs no longer fail on hosts whose default command-line PHP is older than the site's PHP (common on Hostinger and cPanel/CloudLinux). The background `artisan` and `composer dump-autoload` steps now use a PHP binary that matches the web PHP version instead of `PHP_BINARY`. Set `PHP_CLI_BINARY` (for example `/opt/alt/php84/usr/bin/php`) to choose it yourself.

### Chore

- **Chore:** Laravel 13.40.0.

## [v1.5.2] — 2026-11-08

### Security

- **Fix:** SSRF through the Ollama base URL (GHSA-47pj-m4xp-74g5). The `ai_ollama_base_url` setting was used for server-side requests without any checks, and `generate-seo` (any `post.create` user) could reflect the target's reply. The URL must now be a bare `http(s)` server address (no path, query or credentials) that doesn't resolve to cloud metadata or other link-local addresses; only a Superadmin can change it (web and API settings); Ollama requests no longer follow redirects; and `generate-seo` only accepts providers that are configured. Loopback and private addresses stay allowed for local Ollama; set `OLLAMA_ALLOW_PRIVATE_NETWORK=false` to block them.
- **Fix:** Secret settings no longer leak into the action log (GHSA-29v7-6x3j-r97q). Every setting change was logged with its raw value, so `actionlog.view` alone exposed API keys, the SMTP password and OAuth client secrets. Values of sensitive settings (`*_key`, `*_secret`, `*_password`, `*_token`) are now masked in new log entries, and a migration masks them in existing entries. **Rotate any API keys, passwords and client secrets saved before this release** if other users can view the action log.
- **Fix:** The dashboard Quick Draft widget now checks `post.create` when it saves (GHSA-p4mj-68rh-c24q). Before, any logged-in user, including a self-registered Subscriber, could create draft posts through it.
- **Hardening:** The setup wizard's module download now uses the same folder-name check as uploads and marketplace installs (the module upload path traversal itself, GHSA-75q6-qrv2-96rx, was fixed in v1.5.0), with new tests covering the marketplace path.

### Fixed

- **Fix:** AI image generation works again. OpenAI retired DALL-E 3 on 2026-05-12, so every request failed with `The model 'dall-e-3' does not exist`. Images now use `gpt-image-2.5-flare` by default (change it with `OPENAI_IMAGE_MODEL` or the `ai_openai_image_model` setting). GPT Image returns base64 rather than a temporary URL, so the new `AiContentGeneratorService::storeGeneratedImage()` saves either form; old DALL-E sizes such as `1792x1024` are mapped to the closest supported size.
- **Fix:** Datatables whose `render()` was written before column visibility (v1.4.5) no longer throw `Undefined variable $visibleHeaders` (seen on CustomForm submissions). The view falls back to `$headers`, and subclasses can call the new `datatableViewData(['data' => $data])` to keep column visibility.
- **Fix:** The LaraBuilder video block embeds YouTube, Vimeo and Dailymotion links as a player on published pages and posts instead of showing a link.

## [v1.5.1] — 2026-11-05

### Security

- **Fix:** Passwords now have a maximum length. Bcrypt only reads the first 72 bytes, so very long passwords added no security and let anyone make the server spend time hashing megabytes of input. Registration, password reset, profile updates, admin user create/edit and the install wizard reject passwords longer than 72 characters (`User::PASSWORD_MAX_LENGTH`). Login and the API login request accept up to 255 characters (`User::PASSWORD_INPUT_MAX_LENGTH`), so accounts created before this limit can still sign in.

### Fixed

- **Fix:** Deploy migrations no longer fail with `Relation::withConstraintsForNestedRelation does not exist` when an installed module loads its own `vendor/autoload.php` from its service provider. `bootstrap/modules.php` now pre-includes each module's autoloader after the core one, so the module's later `require_once` does nothing and its bundled `illuminate/*` copies can't shadow core classes.
- **Tests:** The core test suite no longer boots installed modules or rewrites the real `modules_statuses.json`. The statuses file path is now configurable (`MODULES_STATUSES_FILE`, used by `config('modules.activators.file.statuses-file')` and `ModuleService::statusesFilePath()`), and `phpunit.xml` points tests at a throwaway file that's reset for every test app.

## [v1.5.0] — 2026-11-04

### Added

- **Feature:** OAuth 2.1 for the MCP server. Remote clients that only speak OAuth, such as Claude.ai custom connectors, can now connect with just the `/mcp` URL: they discover the endpoints, register themselves, and the user approves the connection in the browser. Uses PKCE (S256), single-use authorization codes and rotating refresh tokens. Issued access tokens are regular MCP agent tokens, so abilities, permissions and revocation work exactly as before. See `docs/mcp.md`.

### Security

- **Fix:** Module installs can no longer write outside `modules/`. The install folder name comes from untrusted module metadata (`module.json` providers, `composer.json` PSR-4 keys, or the module name), and a crafted value like `../public/x` could place a module's files in the web root. Every direct-upload, replace and marketplace install now goes through one check that only allows a plain namespace segment, and `temp_path` from the replace/cancel requests is resolved with `realpath` before it's trusted (GHSA-75q6-qrv2-96rx).

### Fixed

- **Fix:** Module `vendor/` autoloaders no longer override core packages. A module that bundled an older `illuminate/*` copy could mix two framework versions in one process. Migrations then failed with `Relation::withConstraintsForNestedRelation does not exist`. Module loaders now load after the core autoloader, so core classes always win.

### Changed

- **Change:** OpenAI's retired chat models are replaced by `gpt-6-luna` (new default) and `gpt-6-sol`. GPT-4o, GPT-4 Turbo and GPT-3.5 Turbo are no longer listed in AI settings.

## [v1.4.9] — 2026-11-02

### Security

- **Fix:** Social login only links to an existing account when the provider has verified the email address (Google and LinkedIn `email_verified`; GitHub and X return verified emails only). Accounts created from an unverified email are no longer marked verified, and the OAuth callback is rate-limited (GHSA-c5x3-wvxj-7cgr).
- **Fix:** LaraBuilder content is sanitized before it is stored and whenever it is loaded, so script, event handlers, Alpine/Livewire directives, and `javascript:` links can no longer run in the builder, the admin post view, email template previews, or rendered pages. This covers every block type, including module and `make:block` blocks; the code block keeps its escaped source (GHSA-rf5h-55h2-jmf8, GHSA-9gg9-jh9p-fw37).
- **Fix:** Block renderers escape colors, sizes, gaps, and CSS before they reach `style` attributes or inline scripts; the countdown expired message is inserted as text.
- **Fix:** The MCP `send-email` tool requires `email_template.edit`. `email_template.view` can still list and read templates (GHSA-gjfv-h634-pxpv).

### Dependencies

- **Chore:** `livewire/livewire` 4.4.8, `laravel/framework` 13.39, `league/commonmark` 2.10.4, `enshrined/svg-sanitize` 1.0.0, `vite` 7.3.7, `follow-redirects` 1.16.1, and `source-map-js` 1.2.2 (resolves all open Dependabot alerts).

## [v1.4.8] — 2026-10-03
-   **Fix (Security):** Fixed some security improvements.
-   **Fix:** Fixed some mobile responsive issues.

## [v1.4.7] — 2026-10-02

### Security

- **Fix:** Settings API no longer returns secret values to callers who only have `settings.view`.
- **Fix:** Password recovery uses the same public-form DNS email checks as registration.
- **Fix:** The registration IP limit can no longer be skipped by concurrent signups.
- **Fix:** The Superadmin role can no longer be renamed, reassigned, or minted outside the intended path.
- **Fix:** Publishing a post requires the publish permission. A client-supplied status can no longer approve a post.
- **Fix:** Email builder redirect URLs are limited to safe same-application targets.
- **Fix:** MCP base64 `upload-media` is size-capped before the payload is decoded.
- **Fix:** `GET /api/translations/{lang}` only reads a locale file inside `resources/lang`. Locale names are restricted to letters, numbers, underscores, and hyphens, which closes the Windows backslash traversal reported in GHSA-43jp-66c9-7cgh.

### Datatable

- **Fix:** Wide tables scroll horizontally again.
- **Fix:** Page scroll no longer shakes when off-screen icons are measured.
- **Fix:** Toolbar, pager, and filter dropdowns stay usable on small screens.
- **Fix:** Sticky header and pagination stack above the table instead of covering the page title.

### Other

- **Chore:** `phpseclib/phpseclib` 3.0.57 and `js-yaml` 5.4.2.

## [v1.4.5] — 2026-09-23

### Datatable

- **New:** Column visibility on every datatable by default — a Columns dropdown that remembers the choice in the browser, including generated module tables.
- **New:** Unified page scroll is the default — sticky headers and sticky pagination on every list table.
- **Fix:** List-page title row and breadcrumbs stay aligned with the table; unified-scroll padding no longer shrinks the page action button.

### Posts and pages

- **New:** View counts on Posts and Pages admin lists. Public visits are stored in `post_meta` (`views`) and shown as a sortable Views column.

### MCP

- **New:** Multipart hero upload with `serve_ok` verification so featured images fail when the file is not publicly serveable (#327).
- **Improve:** Base64 `upload-media` is limited to about 100KB; larger images use the multipart route.
- **Fix:** Corrupted raster uploads are rejected, and public media URLs are probed before `serve_ok` is reported.
- **Fix:** Signed multipart uploads no longer require a bearer token.
- **Docs:** Admin MCP connection guide includes multipart hero upload steps and a curl example.

### Security

- **Fix:** Core upgrade restore, download, and replace actions are Superadmin-only. An admin with `settings.edit` could previously replace application files.
- **Fix:** Installed-modules Livewire actions (enable, disable, delete, update) now go through `ModulePolicy`, matching the HTTP controller.

### Editor and AI

- **Fix:** Text editor autoresize after content changes and when embedded images, iframes, or video finish loading.
- **New:** `AiContentGeneratorService::chatCompletion()` for multi-turn chat across OpenAI, Claude, Gemini, and Ollama.

### Other

- **Fix:** Media security tests delete only files created during the test, so they no longer wipe the local media library.

## [v1.4.2] — 2026-09-14

### Public form spam protection

- **New:** Shared public-form guard layer — honeypot, reCAPTCHA v3, disposable/typo/domain email validation via `PublicFormGuardService` and `ValidatesPublicFormSubmissions`.
- **New:** Reusable Blade components — `<x-public-form.honeypot>`, `<x-public-form.livewire-recaptcha>`, `<x-public-form.submit-button>`.
- **New:** `EmailDomainCheckService`, `EmailSubmissionValidator`, and `EmailVerificationService` for registration and public form email quality checks.
- **Improve:** Auth settings UI for email domain checks, reCAPTCHA page targeting, and blocked domains.
- **Improve:** Registration, forgot-password, and reset-password flows use dedicated Form Request classes and spam guards.

### MCP

- **New:** `UploadMediaTool` — MCP agents can upload media and attach featured images.
- **Fix:** MCP media URLs for standalone uploads use `resolveMediaUrl()` instead of signed conversion URLs.
- **Improve:** MCP token service, token storage validation, and Settings → MCP management UI.

### Datatable

- **New:** Shift-click range selection for bulk checkboxes (current page).
- **New:** Sticky table headers when scrolling long lists.
- **Fix:** Bulk actions dropdown not opening — `@click.outside` moved to the wrapper that includes the trigger button.
- **Fix:** Selection sync deferred until bulk actions run (prevents Livewire re-render from breaking shift-click anchor).

### Module management

- **Improve:** Module replace auto-activates and reports `already_activated` in the JSON response.
- **Improve:** Upload queue shows **Replaced & active** badge instead of a stale **Activate** button after replace.
- **Improve:** Conflict modal copy clarifies that replace auto-activates the uploaded version.

### Other

- **Fix:** Pulse database storage compatibility on fresh installs.
- **Improve:** `ModuleZipCommand` packaging reliability.
- **Chore:** 200+ new translation strings synced across 31 locales.

## [v1.4.0] — 2026-09-07
- **New:** LaraDashboard MCP server — connect Cursor, Claude, and other MCP agents to manage content, CRM, forms, email, cache, logs, and daily briefings from **Settings → MCP**.
- **New:** MCP agent tokens with ability-scoped permissions (`McpFilterHook` registry for core and module tools).
- **New:** Core MCP tools — posts, SEO meta, email templates, daily briefing, cache clear, and storage log listing.
- **Improve:** Module vendor autoload guard on Laravel 13+ (prevents stale Illuminate copies from breaking Eloquent).

## [v1.3.2] — 2026-09-06
- **New:** Dashboard widget customization — per-user show/hide for stat cards and dashboard sections via the new widget customizer panel.
- **Improve:** Lara Builder drag preview, pending-save flush, clearer save-error handling, and list block styling/reliability.
- **Fix:** `ModuleStyles` component — tighter asset scoping, broader manifest coverage, and safer module CSS loading when builds are missing.
- **Fix:** Module replace/install activation edge cases during marketplace and upload flows.
- **Fix (Security):** Marketplace Livewire install now requires Superadmin (`ModulePolicy::create`), closing unauthorized module install and auto-activation.
- **Fix (Security):** Post builder image/video uploads require `post.create` or `post.edit`; stored extensions derive from detected MIME type (blocks `.pht` and similar bypasses).
- **Fix (Security):** Manual core upgrade ZIP upload restricted to Superadmin (marketplace-driven upgrades unchanged for `settings.edit`).
- **Fix (Security):** Builder markdown fetch hardened against SSRF — git-host allowlist, private/reserved IP blocking, no redirect following, and builder permission gate on API routes.
- **Chore:** Dependency updates — `livewire/livewire` 4.3.4, `league/commonmark` 2.10.0, `browserslist` 4.28.8, `fast-uri` 3.1.7.

## [v1.3.1] — 2026-08-31
- **Fix:** Password visibility toggle — dynamic `aria-label`, `aria-pressed`, and separate hide tooltip for screen readers (#296).
- **Fix:** Mobile sidebar toggle — correct open/close icon on small screens plus `aria-label` and `aria-expanded` (#295).
- **Fix:** Fresh install migration failure when `posts.design_json` is missing — new guard migration runs before canvas padding data fix.
- **Fix:** Page canvas content-padding migration skips safely when `design_json` column is absent.
- **Improve:** Core upgrade accepts `UPGRADE_ZIP_PATH` for CI/demo upgrades from a pre-staged release ZIP.
- **Improve:** Release workflow upgrade-demo job uses the built artifact ZIP instead of downloading from marketplace.
- **Chore:** PHPStan fix in `CoreUpgradeService`; ignore `config.bat` in `.gitignore`.
- **Chore:** Synced 3 new accessibility strings (`Hide password`, `Open sidebar`, `Close sidebar`) across 31 locales.

## [v1.3.0] — 2026-08-30
- **Fix:** Hardened media uploads — SVG sanitization, server-detected MIME validation, filename sanitization, and `.htaccess` rules blocking script execution on public storage.
- **Fix:** License API now requires authentication and `module.activate` permission; low-privileged users can no longer read stored license keys.
- **Fix:** Backup restore rejects path traversal and symlink escapes in backup filenames.
- **Fix:** Media library upload modal Alpine.js `x-data` attribute quoting; restored header upload button.
- **New:** GitHub Actions release pipeline — demo deploy, auto-release on `version.json` bump, marketplace publish, and `/api/health` smoke tests.
- **New:** Headless upgrade commands (`core:upgrade`, `core:verify`, `core:snapshot`, `core:rollback`), Hostinger deploy scripts, and `module:publish-images` on deploy/upgrade.
- **Fix:** CRM and Custom Forms menu logos republish after deploy — fixes broken module icons when `public/images/modules` is gitignored.
- **Change:** Demo database refresh moved from every 15 minutes to hourly; updated popover copy across 21 locales.
- **Fix:** README star-history chart URL; demo deploy PHP 8.3 detection on Hostinger.
- **Chore:** Dependency updates (`league/commonmark`, `guzzlehttp/guzzle`, `axios`, `js-yaml`, `nanoid`, `fast-uri`, `ip-address`).

## [v1.2.2] — 2026-07-17
- **Fix:** Core upgrade no longer deletes `vendor/` in-place during the same HTTP request — new vendor is staged, validated, and swapped atomically.
- **Fix:** Post-upgrade migrations and cache clearing run in a fresh PHP CLI subprocess, preventing stale Composer autoloader failures on shared hosting (e.g. missing Livewire `ExtendedCompilerEngine.php`).
- **Improve:** Pre-upgrade backups now include the `vendor/` folder so restore fully rolls back a failed upgrade.
- **Fix:** `protect-local-files` Composer script runs via PHP for cross-platform compatibility (Windows).


## [v1.2.1] — 2026-07-15

### Lara Builder

- **Fix:** Text Editor block lifecycle stabilized — cleaner mount/unmount, reliable content persistence, and restored list markers in the canvas.
- **Fix:** List blocks preserve content when changing list type (ordered ↔ unordered).
- **New:** Native Ctrl+Z / Cmd+Z undo support in the builder via history integration.

### Modules & scaffolding

- **Fix:** `module:make-crud` command and related stubs (controller, Vite, master view).
- **New:** `ModuleStyles` Blade component safely renders module Vite CSS without crashing when the build/manifest is missing.

### Dependencies

- **Chore:** Bumped `spatie/laravel-medialibrary` from 11.21.0 to 11.23.0.

### Tests

- Added/updated: `TextEditorBlockBuilderTest`, `TextEditorBlockTest`, `ModuleMakeCrudCommandTest`, `ModuleStylesComponentTest`, `BlockServiceTest`.

## [v1.2.0] — 2026-06-21

### Lara Builder — SEO & content editing

- **New:** SEO drawer in the post/page builder with live score, checklist, SERP preview, and per-field guidance (`SeoDrawer`, `seoAnalyzer.js`).
- **New:** AI “Generate SEO” action for meta title, description, keywords, Open Graph fields, and schema type.
- **New:** Advanced SEO meta persisted on posts (canonical, noindex/nofollow, schema type, OG title/description).
- **New:** Debounced auto-save for draft/pending posts once a title exists.
- **New:** Text ↔ heading block conversion in the properties sidebar (`BlockConvertSection`).
- **New:** Unified content typography tokens with CSS variables — consistent near-black defaults, inherit-by-default text/heading/list blocks, section-level text color override, and variable-based dark mode (`ContentTokens`, `content-tokens.css`).
- **Improve:** Builder header redesign — Publish / Save draft / Update actions, SEO score badge, AI content button, save status indicator.
- **Improve:** Auto-focus title field when creating a new post/page (no longer steals focus via auto-selected first block).
- **Improve:** AI Content modal — “Generate Content” moved to footer for clearer primary action.
- **Improve:** Excerpt auto-regenerates from content when cleared on save.
- **Improve:** Canvas/page settings in post properties panel (width, padding, layout styles).

### Media library & featured images

- **Fix:** Featured images no longer duplicate media files when reusing library items or sharing across posts.
- **Fix:** Posts reference library media via `featured_media_id` meta instead of copying files; legacy Spatie attachments still supported.
- **Fix:** Broken featured image URLs/thumbnails after save (legacy path + missing thumb conversion fallback).
- **Fix:** Replacing a featured image no longer deletes the previous file from the library.
- **Fix:** Post list admin thumbnails use resolved URLs with thumb → original fallback.
- **Improve:** Media picker auto-selects uploaded files (single = that file; multiple = last uploaded + all checked in multi-select).
- **Improve:** Media library index auto-selects uploaded items after reload; upload API returns normalized file payloads with URLs.
- **Fix:** Media modal broken thumbnails/truncated URLs in Select Media dialog.

### Save / publish UX

- **Fix:** Publish no longer leaves form in false “Unsaved” state or triggers leave-page reload warnings (status baseline + in-place URL update for new posts).

### Frontend SEO

- **Improve:** `seo-head` component and `SeoHelper` support builder meta, featured images, and structured data defaults.

### Tests

- Added/updated: `PostBuilderImprovementsTest`, `MediaLibraryServiceTest`, `PostBuilderServiceTest`, `MediaUploadTest`, `ContentTokensTest`, `SeoHelperTest`.

## [v1.1.5] — 2026-05-18

- **Fix:** Migration is now idempotent — safe to re-run on databases that half-applied the v1.1.4 release.

## [v1.1.4] — 2026-05-18

- **New:** Daily error digest email notifications for admins with error details.
- **Improve:** Improved module generator command to support custom stub templates and better error handling.
- **Fix:** Fixed switch toggle component styling.

## [v1.1.3] — 2026-05-04

- **Improve:** Improved file upload component with close button and better error handling.
- **Fix:** Fixed minor upgrade issue for demo mode.

## [v1.1.2] — 2026-04-19

- **Fix:** Fixed Module generator command improvement for Windows OS.
- **Improve:** Added more extendibility support for email templates.
- **Improve:** Added more extendibility support for authentication pages.

## [v1.1.1] — 2026-04-10

- **Feat:** Scheduled queue worker — runs every minute via `schedule:run` to process queued jobs (workflow actions, emails) without requiring a long-running worker.
- **Improve:** Sidebar submenu supports deeper (3rd and 4th level) nesting with proper indentation.
- **Improve:** Sidebar submenu expands without an inner scrollbar; the sidebar wrapper handles overflow when nav is long.
- **Fix:** Cleaned up user dropdown styling in the admin header — removed stray borders and uneven top margins for consistent spacing.

## [v1.1.0] — 2026-04-05

- **Feat:** Account created notification — admin-created users receive an email with login link and password-set URL.
- **Feat:** Quick-add dropdown in admin header with hook support (`filter.quick_add_dropdown`).
- **Feat:** Admin menu badge support (`setBadge()` / `setBadgeClass()` on `AdminMenuItem`).
- **Feat:** Email connection toggle (activate/deactivate) with inline action button.
- **Feat:** Email connection status filter (active, disabled, connected, failed).
- **Feat:** Setting image removal endpoint for site logos/icons via AJAX.
- **Feat:** Send login link action on user edit page.
- **Improve:** Demo mode restrictions on core upgrade, backup, and restore operations.
- **Improve:** Seeder defaults for authentication, site tagline, copyright, and contact settings.
- **Fix:** Renamed "Inactive" to "Disabled" for email connection status labels (consistency).
- **Fix:** Removed duplicate demo-mode check in module update flow.

## [v1.0.3] — 2026-03-29

- **Fix:** Fixed marketplace module images not loading (JSON-encoded icon/banner URLs from API were not decoded properly).

## [v1.0.2] — 2026-03-29

- **Feat:** Marketplace module browser — browse, search, and install modules from the marketplace.
- **Feat:** Module packaging and distribution commands (`module:zip`, `module:package`, `module:compile-css`).
- **Feat:** Claude Code agents and commands for faster module development workflow.
- **Docs:** Added developer documentation for Tailwind CSS prefixing, AI architecture, theme development, permissions, and module packaging.
- **Fix:** Fixed CRUD generator base controller replacement test for updated nwidart stubs.
- **Fix:** Assign menu permissions to superadmin migration.

## [v1.0.1] — 2026-03-28

- **Fix:** Fixed automatic module and core upgrade issue on some servers.
- **Fix:** Fixed module stubs and CRUD command to generate files properly.

## [v1.0.0] — 2026-03-27

- **Feat:** Upgraded to Laravel 13 and Livewire 4.
- **Feat:** Base setup for Starter 26 theme.
- **Feat:** CRUD Generator (`module:make-crud`) with Model, Datatable, Views, Routes, Menu scaffolding.
- **Feat:** Inbound/Outbound email connection management.
- **Feat:** Manual core upgrade system with backup/restore functionality.
- **Feat:** Social authentication with Laravel Socialite.
- **Feat:** Cache/performance management section in settings page.
- **Feat:** Menu architecture for frontend with filter hooks support.
- **Feat:** Compact file uploader component.
- **Feat:** Clean all action logs button.
- **Feat:** AI filter hooks for extensible AI integrations.
- **Enhancement:** Module CRUD command improved — generates Blade views instead of Livewire components.
- **Enhancement:** Translation system refactored with chunked data saving.
- **Enhancement:** Quick links dropdown at navbar.
- **Enhancement:** Post list updated with Updated column and activity log timestamps.
- **Enhancement:** Media selector modal responsive improvement.
- **Refactor:** Unified server-side block rendering for email and page contexts.
- **Refactor:** Blocks refactored to remove unnecessary padding and standalone page improvement.
- **Refactor:** Better structure for module installations.
- **Fix:** Security fixes with sanitization in content rendering.
- **Fix:** Email verification link, template preview, and campaign tracking fixes.
- **Fix:** Fixed missing authorization checks.
- **Fix:** Module installation, upload, and delete bug fixes.
- **Fix:** Fixed cached permission issues.
- **Fix:** Numerous test fixes and CI improvements.

## [v0.9.14] — 2026-03-16

- **Refactor:** Unified server-side block rendering for email and page contexts via `render.php`.
- **New:** `EmailStyleHelper` PHP utility for email-safe inline CSS from `layoutStyles`.
- **New:** Server-side `render.php` for 13 blocks (divider, spacer, footer, social, preformatted, accordion, countdown, table, video, text-editor, html, columns, section).
- **Improvement:** Email blocks now use server-side placeholders for consistent rendering with `layoutStyles` support.
- **Fix:** Email campaign preview, send, and tracking now process dynamic blocks correctly.

## [v0.9.13] — 2026-03-16

- **Refactor:** Block improvements for emails.
- **Fix:** Module approval now syncs updated version assets and metadata.

## [v0.9.12] — 2026-03-14

- **Fix:** Fixed security issue with sanitization in content rendering.
- **Improvement:** Refactored code and `<pre>` block for better code snippet support.
- **Fix:** Fixed email verification link to show valid link.

## [v0.9.11] — 2026-03-09

- **Fix:** Fixed missing authorization checks.
- **Fix:** Module CRUD with migration and some other registration logics.
- **Improvement:** Translation system chunks data saving.

## [v0.9.10] — 2026-02-26

- **Fix:** Block editor text block, heading block line break and some other issues.
- **Fix:** Module list page module icon was not consistent.

## [v0.9.9.4] — 2026-02-24

- **Fix:** Fixed cached permission.

## [v0.9.9.1] — 2026-02-24

- **Fix:** Upgrade core issue on some servers.
- **Enhancement:** Added mailer class column to email logs table.

## [v0.9.9] — 2026-02-22

- **Feat:** Menu management for frontend.
- **Enhancement:** Module command, module CRUD command improvements.
- **Enhancement:** Several pages more filter hook supported.
- **Fix:** Improved several test cases.

## [v0.9.8] — 2026-02-17

- **Feat:** Social authentication with Laravel Socialite.
- **Feat:** Cache / performance management section in settings page with cache clear, config cache, route cache, view cache and so on.
- **Enhancement:** Improved core download and update system with better UI/UX.

## [v0.9.7] — 2026-02-14

- **Fix:** Demo was not loading the faker.
- **Enhancement:** Post list updated with Updated column.
- **Enhancement:** Created date in activity log list page.
- **Enhancement:** Media library modal responsive improvement.
- **Fix:** Fixed `module:make-crud` command to generate menus properly.
- **Feat:** Added clean all logs button in activity log list page.

## [v0.9.6] — 2026-02-13

- **Feat:** Compact attachment component.
- **Fix:** Fixed module replace modal scroll issue.
- **Fix:** Demo app refresh issue.

## [v0.9.5] — 2026-02-12

- **Fix:** Fixed module installation issue on some servers.

## [v0.9.3] — 2026-02-08

- **Feat:** Inbound/Outbound email connection management.
- **Feat:** CRUD Generator (`module:make-crud`) — rapid scaffolding for modules with Model, Datatable, Views, Routes, Menu.
- **Enhancement:** Fallback queue handling management.
- **Enhancement:** Quick links dropdown at navbar.
- **Enhancement:** Updated some stubs for easy module generation following Lara Dashboard.

## [v0.9.2] — 2026-01-11

- **Feat:** Manual core upgrade system with backup/restore functionality.
- **Feat:** Production-ready zip distribution with vendor folder support.
- **Feat:** cPanel/shared hosting support without document root changes.
- **Enhancement:** Storage directory structure auto-creation during upgrades.

## [v0.9.1] — 2026-01-04

- **Feat:** AI Agent — agentic CMS assistant to help you create, manage, and optimize content using AI.
- **Feat:** Beautiful onboarding experience for initial installation.
- **Enhancement:** Improved AI content generation and fine-tuning options in post/page editor.
- **Enhancement:** Module improvement stability, upgrade notices.

## [v0.9.0] — 2025-12-19

- **Chore:** Revamping the versions to v0.9.x.

## [v2.4.0-beta] — 2025-12-19

- **Feat:** Post / Page Builder — manage posts/pages with visual drag-and-drop builder.
- **Feat:** Email Management System — email connections, email templates with visual builder.
- **Feat:** Notifications Management — centralized notification settings and management.
- **Feat:** Detail Pages — User, Role, Permission, Module detail views with comprehensive information.
- **Enhancement:** Improved module detail page with better UI/UX.
- **Enhancement:** Improved role detail page with better UI/UX.
- **Enhancement:** Module installation process improved with better UI/UX.

## [v2.3.0-beta] — 2025-09-07

- **Feat:** Datatable integration for Users, Roles, Permissions, Posts, Categories, Tags.
- **Feat:** Several new components.
- **Feat:** Observer added for models.
- **Feat:** Introduce hooks with more managed/documented way.
- **Enhancement:** Updated code structure, new components, improved code quality.
- **Fix:** Several small UI bugs.

## [v2.2.0-beta] — 2025-08-17

- **Feat:** Media library manager.
- **Feat:** Improved user / profile UI/UX with lots of options.
- **Feat:** Implement reCAPTCHA and custom admin login integration with configurable page settings.
- **Enhancement:** Update menu structure.
- **Fix:** Several small UI bugs.

## [v2.0.1-beta] — 2025-07-27

- **Feat:** Refactor Lara Dashboard whole Admin UI — icons, accessibility, components, pages, layouts and so on.
- **Enhancement:** Keep search form design consistent as `form-control` height.
- **Enhancement:** Global variable for editor script to handle from any module.
- **Enhancement:** Cleanup many codes to separate service to keep business logics separated.
- **Enhancement:** Fixed several unit tests.
- **Fix:** User chart data with SQLite supported.
- **Fix:** Remove some unnecessary console logs.
- **Doc:** Added Coding Standard docs.

## [v2.0-beta] — 2025-07-20

- **Feat:** Refactor Lara Dashboard whole Admin UI — icons, accessibility, components, pages, layouts and so on.
- **Enhancement:** Improve components, reusability, and code quality.
- **Fix:** Some random UI fixes.

## [v1.7.0-beta] — 2025-07-13

- **Feat:** REST API for Lara Dashboard, Scramble API documentation.
- **Enhancement:** Cleanup class names to use more standard class names.
- **Fix:** Some random UI fixes.

## [v1.6.0-beta] — 2025-06-21

- **Enhancement:** Write/Update standard unit tests, Pint, Rector, PHPStan for the project.
- **Fix:** Potential fix for code scanning alert no. 1: Workflow does not contain permissions.
- **Fix:** Language switcher if no icon is selected.
- **Fix:** Non-translated keys keep empty instead of the placeholder.

## [v1.5.0-beta] — 2025-06-01

- **Feature:** Content Management System (CMS) with Content (Post/Page), Content Category, Content Tag management.
- **Feature:** Post/Page activity chart in Dashboard.
- **Feature:** Bulk delete for Users, Roles, Posts, Categories, Tags.
- **Enhancement:** Sorting features for Users, Roles, Permissions, Posts, Categories, Tags.
- **Enhancement:** Components — Confirm delete, Success/Error messages, Toast, Text Editor, Breadcrumbs, Action dropdown.
- **Fix:** System dark mode issues.
- **Fix:** Modules refactoring in demo mode.

## [v1.3.0-beta] — 2025-05-18

- **Feature:** Admin Menu architecture with more extendible way.
- **Feature:** Permission List and detail page.
- **Enhancement:** Improved module compatibility.

## [v1.2.0-beta] — 2025-05-12

- **Feature — Translation Management:** Added translation management system supporting 21 languages by default and possibility to add any in seconds.
- **Enhancement — Dashboard Redesign:** Dashboard redesigned with new cards, user history chart, several more design improvements.
- **Enhancement:** Role list page, user list page to add links of users list sorting by role and role edit page linkings.
- **Enhancement:** Cleanup codebase to use services, requests more, use SOLID whenever needed.
- **Fix:** Fixed #109 Submenu dropdown icon doesn't change on open/close submenu of a menu item.
- **Fix:** Fixed #105 Sidebar icon not working good if collapsed.
- **Fix:** Fixed #93 Theme primary color, secondary color was not working.
- **Fix:** Fixed #99 Superadmin role shouldn't be edited.
- **Fix:** Fixed mobile responsive has some issues.
- **Fix:** Fixed sidebar toggle was not persistent issue.
- **Fix:** Fixed role create — selecting permission group can't check the permissions in that group checkboxes automatically.

## [v1.0.0-beta] — 2025-04-21

- **Feature — Forget Password Management:** Enhanced the forget password functionality for better reliability and user experience.
- **Feature — Settings Management:** Added comprehensive settings management features, including API support.
- **Enhancement — Role-Based Access Control (RBAC) Improvements:** Improved authorization mechanisms and role-based access control.
- **Feature — Admin Impersonation:** Administrators can now log in as other users and switch back to their original accounts seamlessly.
- **Enhancement — UI/UX Enhancements:** Updated the role create/edit form for a more intuitive and user-friendly experience.
- **Enhancement — User Profile and Management Enhancements:** Refactored user-related operations to utilize `UserService` and `RolesService` for better separation of concerns and maintainability.
- **Docs — Documentation and Configuration Updates:**
    - Updated `.env.example` to include a `GITHUB_LINK` variable for improved project visibility.

---

## Previous Laravel-version releases

<details>
<summary>View older Laravel-version tags</summary>

- **Laravel 7.x & PHP 7.x**
    - Tag — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/Laravel7.x
    - Branch — https://github.com/ManiruzzamanAkash/laravel-role/tree/Laravel7.x

- **Laravel 9.7 & PHP 8.x**
    - Tag — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/Laravel9.x

- **Laravel 11.x**
    - Tag — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/v11.x-main

- **Laravel 12.x & PHP >= 8.3**
    - Tag — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/Laravel12.x

- **Laravel 12.x & TailAdmin template integration**
    - Tag — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/Laravel12.x-tailadmin

- **Laravel 12.x & Module & Action Log integration**
    - Tag — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/Laravel12.x-module-logs

- **v1.0.0** — Settings, Forget Password and lots of refactoring
    - Tag — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/v1.0.0
- **v1.2.0** — Translation Management, Dashboard Redesign, Role/User List improvements
    - Tag — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/v1.2.0
- **v1.3.0** — Admin Menu architecture, Permission List and detail page
    - Tag — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/v1.3.0
- **v1.5.0** — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/v1.5.0
- **v1.6.0** — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/v1.6.0
- **v1.7.0** — https://github.com/ManiruzzamanAkash/laravel-role/releases/tag/v1.7.0

More release tags — https://github.com/laradashboard/laradashboard/releases

</details>
