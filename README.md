# Galimany AI Visibility

![WordPress](https://img.shields.io/badge/WordPress-6.2%20--%206.8-21759b?logo=wordpress&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-7.4%20--%208.4-777bb4?logo=php&logoColor=white)
![Version](https://img.shields.io/badge/Version-2.0.0-success)
![License](https://img.shields.io/badge/License-GPL--2.0--or--later-blue)
![Website](https://img.shields.io/badge/Website-meridianset.com-0f172a)

[English](#english) · [Español](#español)

![Galimany AI Visibility — Admin Dashboard](docs/ai-visibility-panel.png)
*Settings dashboard ("Galimany AI Visibility") — dynamic `llms.txt`, AI Catalog / ARD, WebMCP, IndexNow & AI crawler monitor for any WordPress domain.*

---

## English

**Galimany AI Visibility** is a universal WordPress plugin that makes **any domain** ready for AI search engines and autonomous web agents — including dynamic `/llms.txt`, **AI Catalog / ARD** discovery, **WebMCP** tools, managed `robots.txt` for AI crawlers, **IndexNow** automation, AI crawler & referral analytics, and heading deep-links.

It never modifies your caching, CSS, fonts, images, lazy-load, LCP, CLS, jQuery, or analytics scripts.

> **Note:** AI visibility files, crawler rules, and WebMCP improve machine discoverability without guaranteeing rankings or citations in AI assistants; always back up your site before modifying root files.

### Key Features

- **Universal Multi-Domain Support (v2.0.0)**
  - Works out of the box on any WordPress domain or subdirectory installation — automatically derives site name, tagline, URNs, and URLs from WordPress.
  - Zero hardcoded site content, emails, or domain locks.
- **Dynamic `/llms.txt` (`text/plain; charset=UTF-8`)**
  - Generated live from your site title, summary, published top-level pages (excluding privacy policy), recent posts (`0–20`), optional contact info, and custom Markdown notes.
- **AI Catalog / ARD Discovery**
  - Serves `/ai-catalog.json`, `/.well-known/ai-catalog.json`, `/.well-known/ard.json`, and `/agent-resources.json` dynamically (with optional atomic physical sync).
  - Advertised via `<link rel="ai-catalog">`, `<link rel="ard">`, and HTTP `Link` headers — **no non-standard `Agentmap` directive** in `robots.txt`.
- **WebMCP Tools (Imperative & Declarative)**
  - Registers a configurable read-only homepage tool (default: `get_site_info`) via `modelContext.registerTool`.
  - Automatically enhances your configured contact page form with declarative WebMCP attributes (`toolname`, `tooldescription`, `toolparamdescription`) — **never sets `toolautosubmit`**.
  - Multilingual field detection (`EN` / `ES` / `CA`) with `MutationObserver` support for dynamically loaded forms.
- **Managed `robots.txt` & Snippet Permissions**
  - Explicitly allows major AI & search crawlers (`OAI-SearchBot`, `GPTBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`, `Applebot`, `Amazonbot`, etc.) while keeping `/wp-admin/` and `/wp-login.php` disallowed.
  - Preserves existing rules in writable physical `robots.txt` files and removes its managed block cleanly on deactivation/uninstall.
  - Sets `max-snippet:-1`, `max-image-preview:large`, and `max-video-preview:-1`.
- **IndexNow Automation**
  - Generates a virtual verification key file (`/{key}.txt`) and queues published, updated, and deleted URLs for `https://api.indexnow.org/indexnow`.
- **AI Crawler & Referral Analytics**
  - Logs AI bot hits on `shutdown` with **real HTTP status codes** (skipping admin, AJAX, cron, REST, CLI, and self-tests).
  - Tracks referrals from ChatGPT, Perplexity, Claude, Gemini, Copilot, and Poe with configurable retention (`1–365` days).
- **Heading Deep-Links & Built-in Diagnostics**
  - Adds stable `id` attributes to H2/H3 headings lacking one.
  - One-click admin tests for agentic discovery, IndexNow submission, crawler simulation, and key file validation.

### Developer Hooks

| Filter | Purpose |
| --- | --- |
| `gav_llms_txt` | Filter the generated Markdown content of `/llms.txt` (`$content, $settings`). |
| `gav_ai_catalog` | Customize the `/ai-catalog.json` / ARD array (`$catalog, $settings`). |
| `gav_agent_resources` | Customize the `/agent-resources.json` array (`$resources, $settings`). |

### Installation

1. Upload the `galimany-ai-visibility` folder to `wp-content/plugins/` (or install the release ZIP via **Plugins > Add New > Upload Plugin**).
2. Activate **Galimany AI Visibility**.
3. Open **Settings > AI Visibility** to optionally set your site summary, contact page route (e.g., `/contact/`), public contact details, extra `llms.txt` notes, and WebMCP Origin Trial token.
4. Click **Comprobar navegación agéntica** to verify every endpoint live.

### Requirements

- **WordPress:** 6.2 or higher (tested up to 6.8)
- **PHP:** 7.4 or higher (compatible with PHP 8.1 – 8.4)
- **Multisite:** Clean uninstall supported

### Official Website & Support

For documentation, updates, and WordPress / AI consulting, visit **[meridianset.com](https://meridianset.com)**.

### License

This project is licensed under the **GNU General Public License v2.0 or later (`GPL-2.0-or-later`)** — see the [`LICENSE`](LICENSE) file for details.

---

## Español

**Galimany AI Visibility** es un plugin universal para WordPress que prepara **cualquier dominio** para buscadores de IA y agentes web autónomos: `/llms.txt` dinámico, descubrimiento **AI Catalog / ARD**, herramientas **WebMCP**, `robots.txt` gestionado para crawlers de IA, **IndexNow**, analítica de bots/referencias desde IA y *deep-links* en encabezados.

No modifica caché, CSS, fuentes, imágenes, lazy-load, LCP, CLS, jQuery ni ningún script de rendimiento.

> **Aviso:** Los archivos de visibilidad IA, reglas de crawlers y WebMCP mejoran el descubrimiento automatizado, pero no garantizan posicionamiento ni citas en asistentes de IA; haz siempre copia de seguridad antes de modificar archivos en la raíz.

### Características principales

- **Universal y multidominio (v2.0.0):** funciona en cualquier dominio o instalación en subcarpeta de WordPress, derivando automáticamente nombre, descripción, URNs y rutas sin textos ni bloqueos de un sitio concreto.
- **`/llms.txt` dinámico:** generado en tiempo real con tus páginas principales, artículos recientes (`0–20`), datos de contacto opcionales y notas Markdown propias.
- **AI Catalog / ARD:** publica `/ai-catalog.json`, `/.well-known/ai-catalog.json`, `/.well-known/ard.json` y `/agent-resources.json`, anunciados mediante `<link rel="ai-catalog">`, `<link rel="ard">` y cabecera HTTP `Link` (sin directiva `Agentmap` en `robots.txt`).
- **WebMCP (imperativo y declarativo):** registra una herramienta de solo lectura en la portada (`get_site_info` por defecto) y añade atributos WebMCP declarativos al formulario de contacto (sin `toolautosubmit`), con soporte EN/ES/CA y `MutationObserver`.
- **`robots.txt` y permisos de snippets:** autoriza crawlers principales de IA/búsqueda manteniendo protegidos `/wp-admin/` y `/wp-login.php`, respeta reglas previas en `robots.txt` físico y limpia su bloque al desactivar o desinstalar.
- **IndexNow automático:** archivo de clave virtual y cola en segundo plano para envíos automáticos al publicar, actualizar o eliminar contenido.
- **Monitor de crawlers y referencias IA:** registra bots en `shutdown` con el **código HTTP real** y contabiliza visitas procedentes de ChatGPT, Perplexity, Claude, Gemini, Copilot y Poe.
- **Deep-links H2/H3 y pruebas integradas:** añade anclas estables a encabezados y ofrece botones de comprobación directa para endpoints agénticos, IndexNow, crawlers y archivo de clave.

### Instalación

1. Sube la carpeta `galimany-ai-visibility` a `wp-content/plugins/` (o instala el ZIP desde **Plugins > Añadir nuevo > Subir plugin**).
2. Activa **Galimany AI Visibility**.
3. Abre **Ajustes > AI Visibility** para configurar opcionalmente resumen, página de contacto (p. ej. `/contacto/`), email/teléfono/ubicación, notas para `llms.txt` y token Origin Trial WebMCP.
4. Pulsa **Comprobar navegación agéntica** para verificar todos los endpoints.

### Web oficial y soporte

Para soporte, actualizaciones y consultoría WordPress / IA, visita **[meridianset.com](https://meridianset.com)**.

### Licencia

Este proyecto se distribuye bajo la licencia **GNU General Public License v2.0 or later (`GPL-2.0-or-later`)**. Consulta el archivo [`LICENSE`](LICENSE) para más detalles.

---

**Francesc Galimany** · [meridianset.com](https://meridianset.com) · 657 833 081
