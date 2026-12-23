# TheLastWorld — compliance, security, performance & SEO audit

Date: 2026-12-23 · Scope: `public/` (site + API), `minecraft-plugin/` · Hosting: IONOS shared (Apache 2.4 + PHP 8)

---

## 1. Files to send to IONOS

All paths are relative to `public/` = the root of the IONOS web space (next to `index.html`).

### New files
| File | Why |
| --- | --- |
| `.htaccess` | www/HTTPS redirects, security headers, CSP, compression, browser cache, 404 page |
| `404.html` | Custom "page not found" page |
| `robots.txt` | Crawl rules (search engines + AI answer engines), sitemap link |
| `llms.txt` | Plain-language summary of the site for AI answer engines |
| `assets/fonts/black-ops-one.woff2`, `assets/fonts/OFL.txt` | Self-hosted font (replaces Google Fonts) + its licence |
| `assets/vendor/toastify.js`, `assets/vendor/toastify.css` | Self-hosted notifications library (replaces jsDelivr) |
| `assets/images/actus-background.webp`, `form-background1.webp`, `form-background2.webp`, `form-background3.webp`, `home-background.webp`, `lore-background.webp`, `lore1.webp`, `lore2.webp`, `lore3.webp` | Optimised backgrounds (replace the PNGs) |
| `assets/images/og-image.jpg` | Social-share / search preview image (1200×630) |
| `assets/videos/Last-World-poster.webp` | Video poster frame |
| `api/lib/item-icons.php` | Inventory item icons from the game & launcher modpack files |
| `favicon.ico`, `site.webmanifest` | New favicon (root) and web app manifest |
| `assets/favicon/favicon.svg`, `apple-touch-icon.png`, `icon-192.png`, `icon-512.png` | Logo redrawn as a vector at full resolution (source: `design/TheLastWorld-logo.vectorcraft`, not uploaded) |

### Modified files
| File | Change |
| --- | --- |
| `index.html` | SEO head, structured data, FAQ section, video poster, own player counter |
| `pages/actus.html` | SEO head, skeleton loaders, own player counter |
| `pages/lore.html` | SEO head, structured data, story dates corrected to 2013 |
| `pages/joinus.html` | SEO head, GDPR notice on the form, "Devenir Staff" off by default |
| `pages/dashboard.html` | `noindex`, skeleton loading, own player counter, self-hosted Toastify |
| `pages/mentions-legales.html` | Legal notice & privacy policy rewritten (see §2) |
| `sitemap.xml` | Updated dates, image & video entries |
| `assets/css/styles.css`, `dashboard.css`, `joinus.css`, `legal.css`, `lore.css` | Self-hosted font, WebP, skeletons, mobile layout, item icons |
| `assets/js/main.js`, `actus.js`, `dashboard.js` | Mobile banner, empty/error states, skeletons |
| `assets/js/modules/desktop-only.js`, `inventory-modal.js`, `server-status.js`, `staff-panel.js` | Mobile banner, item icons, player count, skeletons |
| `api/lib/bootstrap.php`, `session.php`, `minecraft.php`, `launcher.php` | Security hardening, server ping, link-attempt limiter |
| `api/lib/db.php` | Automatic deletion of accounts inactive for 1 year |
| `api/status.php` | Returns the player count (server-side ping) |
| `api/minecraft/inventory.php`, `api/minecraft/link.php`, `api/launcher/link.php` | Icons, shared brute-force limiter |
| `api/formulaire.php`, `api/profile.php`, `api/discord/interactions.php` | IP pseudonymisation, HTTPS-only skins, replay protection |
| `api/config.example.php` | Documents the new `inventory_icons` option (not served; optional) |

### Also upload (local changes that predate this audit and that I could not verify on IONOS)
PHP source can't be downloaded over HTTP, so I couldn't confirm these are live. Re-uploading an identical file is harmless:
`api/auth/callback.php`, `api/lib/actions.php`, and the folder `api/launcher/` (all 6 files).

### Optional
- `assets/videos/Last-World.mp4`: same video, remuxed with "fast start" so playback can begin before the full 12 MB arrives. Skip it if bandwidth matters.
- On IONOS you may **delete** `assets/images/*.png` (the 9 old backgrounds, ~47 MB) once the new pages are live: nothing references them anymore. They stay in git as source files.

### Do NOT upload
- `api/data/*` (local database, 90 session files, rate-limit file, icon cache with the Minecraft jar): keep only the existing `api/data/.htaccess` on IONOS.
- `api/config.php` unless you changed it (unchanged by this audit; the new `inventory_icons` option defaults to on).
- `.DS_Store` files, `config.local.php`, `.env`, `tools/`, `launcher/`, `minecraft-plugin/`.

### Minecraft server (not IONOS)
`minecraft-plugin/build/TLWStats.jar` (v1.4.0) → `plugins/` on the Mohist server, then restart. It now sends each item's exact registry name (`minecraft:diamond_sword`, `modid:item`) so modded items get the right icon. Built for Java 8 against the Spigot 1.12.2 API; older plugin data still works (names are guessed).

### After uploading
Run `./tools/check-deploy.sh` from the repo root: it checks redirects, security headers, compression, caching, the 404 page and that every private file is refused (exit code 0 = all good).

---

## 2. Legal compliance (France / EU)

| Area | Finding | Status |
| --- | --- | --- |
| **LCEN – legal notice** | The live page showed the placeholders `[Adresse de Martin BERLAND]` and `[Téléphone de Martin BERLAND]`. | **Fixed** using the LCEN option for non-professional individuals: no personal address published, identity held by the host. ⚠️ Valid only if Martin BERLAND's identity is actually registered with IONOS (see §6). |
| LCEN – accessibility of the notice | On mobile the whole site was replaced by "not available on mobile", hiding the legal notice. | **Fixed**: content stays visible; a dismissible banner replaces the wipe. |
| GDPR art. 13 – information at collection | The application form had no privacy notice. | **Fixed**: notice under the form (purpose, recipient incl. Discord/USA, retention, rights, link). |
| GDPR art. 5 – accuracy / no pre-ticked choices | "Devenir Staff ?" was pre-activated. | **Fixed**: off by default. |
| GDPR art. 13/30 – privacy policy | Missing per-purpose legal bases and retention, minors, security, launcher key retention; typo "ransférées". | **Fixed**: complete per-purpose table, minors section, US transfer safeguards, security, rights (1-month answer), CNIL. |
| GDPR art. 5(1)(e) – retention | Launcher keys kept forever; player accounts kept with no time limit. | **Fixed**: launcher keys deleted after 180 days unused; player accounts and all linked data (stats, inventory, launcher keys, personal messages) deleted automatically 1 year after the last activity (site, launcher or server); stats of never-linked Minecraft accounts deleted 1 year after their last connection. Policy updated. |
| GDPR art. 25 – data minimisation | Rate limiter stored raw IP addresses. | **Fixed**: only a salted, non-reversible hash (10 min). |
| ePrivacy art. 82 / CNIL cookies | Policy said the cookie is set "only when you log in", but the API created a session cookie for every visitor of the member pages. | **Fixed**: no cookie without login (verified). |
| GDPR transfers / CJEU, LG München (Google Fonts) | Every page loaded Google Fonts and jsDelivr; the browser called mcapi.us — visitor IPs sent to US third parties without consent. | **Fixed**: font, scripts and player counter are self-hosted / server-side. Public pages now make **zero** third-party requests. |
| DSA (Reg. 2022/2065) art. 11–12 | No single point of contact. | **Fixed**: contact point declared. |
| Minecraft EULA / brand | Launcher uses the official launcher (Microsoft login) ✔; "not official" disclaimer ✔. | Compliant. Added credit for Mojang/mod textures shown to staff, font & library licences. |
| Accessibility (RGAA / EAA) | Not legally required here (not a public body, not e-commerce). | Improved anyway: one `h1` per page, skip link, focus outline, reduced-motion support, alt/size on images. |

---

## 3. Security report

Method: full code review of every API endpoint, probing of the live site, local smoke tests of every endpoint, and the `.htaccess` validated on a real Apache 2.4.67 instance.

### Already solid before the audit
SQL via prepared statements everywhere · Discord interactions signature-checked (Ed25519) · OAuth `state` checked · PKCE-style launcher login · launcher tokens & codes stored hashed · CSRF protection by requiring `application/json` · session ID regenerated on login · output inserted as text (no XSS sinks with user data) · `api/lib`, `api/data`, `config.php` denied by `.htaccess` (confirmed live: 403).

### Findings fixed
| # | Severity | Finding | Fix |
| --- | --- | --- | --- |
| 1 | High | No HTTPS redirect: `http://www.thelastworld.fr` served the site in clear text (incl. login pages). | 301 to HTTPS + HSTS (1 year). |
| 2 | High | No security headers at all (no CSP, clickjacking possible, MIME sniffing). | Strict CSP (`'self'` only + Discord avatars + mc-heads), `X-Frame-Options`, `frame-ancestors`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP. |
| 3 | Medium | Third-party scripts from jsDelivr (supply-chain risk: a compromised CDN file runs on the staff panel). | Self-hosted, and CSP forbids external scripts. |
| 4 | Medium | Minecraft link-code brute-force limit stored in the session: logging out/in or using the launcher reset it. | One per-player counter in the database shared by site and launcher. |
| 5 | Medium | Session cookie's `Secure` flag depended on the host reporting HTTPS to PHP. | Always `Secure` in production. |
| 6 | Low | Discord interactions: a captured signed request could be replayed indefinitely. | Requests older than 5 minutes refused; body size capped. |
| 7 | Low | Skin link accepted `http://` (mixed content, tracking). | HTTPS only. |
| 8 | Low | API responses cacheable/indexable; PHP version disclosed; errors could be displayed. | `Cache-Control: no-store`, `X-Robots-Tag: noindex`, `X-Powered-By` removed, `display_errors` off. |
| 9 | Low | Dot-files / work files (`.git`, `.env`, `.DS_Store`, `*.sql`, `*.log`…) would be served if uploaded by mistake. | Blocked by rewrite rules (except in `modpack/`, where the launcher needs mod configs). |
| 10 | Low | Launcher tokens never expired. | 180-day inactivity expiry. |

### New code reviewed for security
`item-icons.php` only reads inside the jar/zip files, rejects any path with `..` or unexpected characters (tested with `../../etc/passwd` and `minecraft:../../x`), only downloads from `piston-meta/piston-data.mojang.com` over HTTPS and verifies the SHA-1, and serves icons only to authenticated staff as `data:` URIs. The server ping caps the response size and has a 2 s timeout.

### Residual risks (need you or are acceptable)
- Staff rights are cached 5 minutes: a staff member removed on Discord keeps access up to 5 minutes. Acceptable.
- HSTS `preload` not enabled (irreversible for months; your call).
- No 2-step verification beyond Discord's own: enable 2FA on all staff Discord accounts and on the IONOS account.

**Result:** every finding I could fix in code is fixed; the remaining items are configuration choices or outside the codebase.

---

## 4. Performance

| Page | Before | After |
| --- | --- | --- |
| Home hero image | 2,010 KB PNG | 68 KB WebP |
| Lore page images | 23,451 KB | 423 KB (−98 %) |
| Join / Mon espace / Legal hero | 7,038 / 6,189 / 8,160 KB | 64 / 51 / 110 KB |
| Font | Google Fonts CSS + font (2 extra domains) | 30 KB WOFF2 subset, preloaded |
| Video | metadata request on load | `preload="none"` + 9 KB poster, fast-start |
| Third-party domains on public pages | 3 (Google, jsDelivr, mcapi.us) | 0 |
| Compression / browser cache | none | gzip on text; images/fonts/video cached 30 days; CSS/JS/HTML revalidated (always fresh) |

The original site had ~47 MB of background images; on a typical 4G connection the lore page alone took well over 10 s to finish loading. It now loads in under a second's worth of data.

## 5. Features added

- **Skeleton loading**: Actus lists, member announcements, the whole "Mon espace" dashboard (card skeletons instead of a blank page), staff panel lists, and the inventory window (opens instantly with an animated empty grid). Error and empty states added where the page used to stay blank or show fake "Pas d'actus / Rien" items.
- **Inventory icons**: real item textures, read from the launcher's `modpack/mods/*.jar` and `modpack/resourcepacks/*.zip` on the site plus the vanilla 1.12.2 game files (downloaded once from Mojang, verified, cached). Handles metadata variants (wool colours, dyes, wood types, stone types…), layered items (potions, leather armour), animated textures, block items. 424 vanilla mappings verified against the real jar. Unknown items keep the previous coloured initials.
- **Mobile**: responsive layout for all public pages and the join form; a small dismissible notice replaces the full-page block.
- **SEO**: unique titles/descriptions, canonical URLs, Open Graph/Twitter cards, one `h1` per page, JSON-LD (Organization, WebSite, VideoObject, FAQPage, Article, BreadcrumbList), image/video sitemap, robots.txt, custom 404, `/index.html → /`, `noindex` on the member area and API.
- **AI-SEO**: `llms.txt`; robots.txt explicitly allows GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, PerplexityBot, Google-Extended, Applebot, etc.; a visible FAQ with factual answers (version, how to join, official account required) that answer engines can quote.

---

## 6. What I could not do — needs you

1. **IONOS file comparison through the browser**: the Brave/Claude extension was not connected to this session (no browser tools were available). Instead I downloaded every public file from the live site and compared it byte-for-byte with the local copy: **all 27 public files that exist locally were identical**. PHP sources can't be compared this way (see §1 "Also upload").
2. **IONOS is unstable right now**: during the audit `www.thelastworld.fr` started failing the TLS handshake (`tlsv1 alert internal error`) and `thelastworld.fr` switched from a 403 to an IONOS parking page. Nothing was uploaded by me, so this is a domain/SSL change on the IONOS side. Check *Domains & SSL* for both names.
3. **`thelastworld.fr` without www**: the `.htaccess` redirect only runs if the apex domain points to the **same web-space folder** as www (IONOS → Domains & SSL → thelastworld.fr → Adjust destination → Webspace → same folder), with the SSL certificate assigned (the current wildcard certificate already covers it). Then run `./tools/check-deploy.sh`.
4. **Publisher identity**: the legal notice now uses the LCEN "non-professional anonymity" option. This is lawful only if Martin BERLAND's real identity is registered with IONOS. If the IONOS contract is in someone else's name, put his postal address back in section 1 of `pages/mentions-legales.html`.
5. ~~Account retention~~ — done: 1 year of inactivity (tested on a copy of the database).
6. ~~Logo~~ — done: redrawn in VectorCraft, favicon/touch/manifest icons and structured-data logo added.
7. ~~Lore dates~~ — done: all set to 2013.
8. **Visual check**: headless screenshots aren't possible in this environment, so the new mobile layout, skeletons and inventory icons were tested functionally (endpoints, HTML structure, JS syntax, real rendered icons) but not visually. Please open the pages once on desktop and phone after upload.

## 7. Tests run

- PHP lint on every API file; `node --check` on every JS module.
- Local smoke test of every endpoint (anonymous: no cookie; 401/403/415/400 where expected; honeypot; stale Discord signature refused; bad launcher port refused).
- `.htaccess` on a real Apache 2.4.67: apex→www, HTTP→HTTPS (query string kept), `/index.html`→`/`, HSTS only over HTTPS, CSP & headers, gzip, cache headers, 404 page, 17 private paths refused, modpack config files still downloadable.
- Icon resolver: Mojang download + SHA-1 check, index build (0.9 s, then cached), 16 sample items rendered and checked visually, path-traversal inputs rejected, 424 vanilla model mappings verified.
- Server ping: direct Minecraft ping and mcapi.us fallback both return the real count (0/120).
- Plugin: compiled for Java 8 against the Spigot 1.12.2 API.
- Structure: every page has one `h1`, valid JSON-LD, balanced tags, no duplicate ids, no inline scripts/handlers (CSP-safe).

---

## 8. Addendum: check in Brave and on IONOS (2026-12-23, 02:30-02:40)

### State of the live site
- `https://www.thelastworld.fr`: TLS handshake refused (IPv4 and IPv6), although IONOS shows the certificate as valid and assigned, and the right folder (`/public/TheLastWorld-Site/public`).
- `thelastworld.fr` (without www): marked "Le domaine n'est pas utilisé" on IONOS, so it shows a parking page. It must be connected to the same folder.
- `thelastword.fr` (typo domain, no "l"): connected to the site folder, no certificate.
- The hosted folder holds the new files, but every file already tracked in git outside `api/` was missing (404): `index.html`, `pages/`, `sitemap.xml`, all of `assets/css` and `assets/js`, `assets/icon`, `assets/cursor`, the video. The state of the PHP files cannot be checked over HTTP.

### Fixed after the visual check
- Home: the FAQ squeezed the synopsis and the video into one row, and the lore link overlapped the title.
- All pages: horizontal scrolling below about 2000 px; menu text at 9.6 px between 769 and 1470 px.
- Actus: post text touched the edge of its box. Forms: text touched the edge of the fields.
- Mobile: "Mon espace" had no small-screen layout; on the application form, "Envoyer" came before the fields and covered one.
- Lore: four spelling mistakes. `.htaccess`: `thelastword.fr` now redirects to the real address.

### Files to upload
Everything in `public/` except `modpack/`, `download/`, `api/data/` and `api/config.php`. This replaces the list in section 1, which assumed the unchanged files were still online.
Changed since that list: `.htaccess`, `assets/css/styles.css`, `dashboard.css`, `joinus.css`, `lore.css`, `assets/js/modules/posts.js`, `pages/lore.html`.

### Deployment result (02:41-02:47)
- `thelastworld.fr` connected to the site folder on IONOS; HTTPS works again on both names. `./tools/check-deploy.sh`: all green.
- Files uploaded and compared with the local copies: identical (PHP files cannot be compared over HTTP).
- `assets/videos/Last-World.mp4`: uploaded by the owner afterwards, plays on the home page.
- Not uploaded: the old background PNGs in `assets/images/`, no longer used by any page.
- CSS/JS addresses now carry `?v=20261223`: the old site sent no cache rule, so returning browsers mixed new pages with old CSS/JS. `.htaccess` now sends `no-cache` for these files, so the number does not need to change on later updates.
- `tlw-site-20261223.zip` and `tlw-cache-20261223.zip` remain in `/public/TheLastWorld-Site/` on IONOS (outside the served folder); they can be deleted.
- Discord login checked: "Mon espace" and the staff panel load. Not tested: sending a form.
- `assets/css/styles.css` uploaded again (02:56): new `[hidden]` rule, because "✅ Compte vérifié" showed on accounts that are not linked.
