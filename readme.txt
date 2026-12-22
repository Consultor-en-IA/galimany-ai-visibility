=== Galimany AI Visibility ===
Contributors: francescgaly
Tags: ai, llms, webmcp, agentic, ard, ai-catalog, indexnow, robots, seo
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Universal WordPress AI visibility & agentic discovery: managed robots.txt, dynamic llms.txt, AI Catalog/ARD, WebMCP tools, IndexNow, and crawler/referral logs.

== Description ==

**Galimany AI Visibility** prepares any WordPress site for AI search engines and autonomous web agents — without touching your caching, CSS, fonts, images, lazy-load, LCP, CLS, or analytics scripts.

= Key Features =

* **Dynamic `/llms.txt`:** Automatically generated from your site title, tagline, published top-level pages, recent articles, optional contact details, and custom Markdown notes.
* **AI Catalog / ARD discovery:** Serves `/ai-catalog.json`, `/.well-known/ai-catalog.json`, `/.well-known/ard.json`, and `/agent-resources.json`, advertised via `<link rel="ai-catalog">`, `<link rel="ard">`, and HTTP `Link` headers (no non-standard `Agentmap` directive in `robots.txt`).
* **WebMCP tools (imperative & declarative):** Registers a read-only homepage tool (default `get_site_info`) and optionally adds declarative WebMCP attributes to your contact page form without `toolautosubmit`. Works across English, Spanish, and Catalan forms.
* **Managed `robots.txt` for AI crawlers:** Explicitly welcomes major AI/search crawlers while keeping `/wp-admin/` and `/wp-login.php` protected; synchronizes cleanly with writable physical `robots.txt` files without erasing existing rules.
* **IndexNow automation:** Auto-generates a virtual verification key file and submits published, updated, and deleted URLs through a background queue.
* **AI crawler & referral analytics:** Logs detected AI crawler requests (with real HTTP status codes on shutdown) and referrals from ChatGPT, Perplexity, Claude, Gemini, Copilot, and Poe.
* **Heading deep-links:** Adds stable anchor IDs to H2/H3 headings that do not already have one.
* **Built-in diagnostics:** One-click checks for agentic discovery endpoints, IndexNow submission, crawler access simulation, and key file verification.

== Installation ==

1. Upload the `galimany-ai-visibility` folder to `/wp-content/plugins/` or install the ZIP via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin.
3. Open **Settings > AI Visibility** to optionally configure your site summary, contact page path, email/phone/location, custom `llms.txt` notes, and WebMCP Origin Trial token.
4. Click **Comprobar navegación agéntica** to verify all discovery endpoints live.

== Changelog ==

= 2.0.0 =
* Full universal multi-domain rewrite: works on any WordPress domain and subdirectory install (removed single-site domain lock and hardcoded brand content).
* Dynamic `/llms.txt` built live from WordPress pages, recent posts (`llms_recent_posts`), contact settings, and custom Markdown notes.
* Dynamic AI Catalog / ARD URNs and representative queries based on the active site host and name.
* Generic multilingual (EN / ES / CA) declarative WebMCP contact form enhancer (`assets/webmcp-contact.js`) and configurable read-only homepage tool (`get_site_info`).
* Moved crawler and referral logging to `shutdown` to capture real HTTP status codes and skip admin/AJAX/cron/REST/CLI requests.
* Added `register_deactivation_hook` and clean Multisite-aware `uninstall.php`.
* Switched outbound requests to `wp_safe_remote_get` / `wp_safe_remote_post` and added developer filters (`gav_llms_txt`, `gav_ai_catalog`, `gav_agent_resources`).
* Added GPLv2-or-later license headers.
