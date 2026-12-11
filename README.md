# Matomo AddOn for REDAXO 5

The **Matomo AddOn** provides complete integrat### 4. **View Statistics**
- **Matomo → Overview**: Compact statistics for all domains with optional top 5 pages
- **Open Matomo**: With personal access the user lands directly in Matomo, no login
- **Direct Domain Links**: Quick access to specific domain statistics

### 5. **Dashboard & Info-Center Widgets** 📊

#### **Info-Center Widget** (compact)
- **Automatic Integration**: If Info-Center AddOn is installed
- **Permission-based**: Only visible for users with `matomo[overview]` permission
- **Domain statistics**: per website visits of the last 7 days with sparkline and comparison to the previous week, "Open" with auto-login or the user's token
- **Non-blocking**: numbers are loaded after rendering via the stats API (server cache)
- **Same website selection as the overview** (YRewrite domains, enabled websites, per-user permissions)

#### **Dashboard Widget** (extended)
- **Automatic Integration**: If Dashboard AddOn is installed
- **Permission-based**: Only visible for users with `matomo[overview]` permission
- **Extended Statistics**: Top 5 websites with today's visitor counts in table format
- **Larger Format**: 2-column layout for more information
- **YRewrite Integration**: Automatic filtering to YRewrite domainsof the open-source web analytics platform Matomo into REDAXO 5. It enables easy downloading, installing, and managing of Matomo directly from the REDAXO backend.

## 🚀 Features

### ✅ **Automated Installation**
- **One-click download** of the latest Matomo version
- **Automatic configuration** of URL and path
- **REDAXO-native implementation** using `rex_socket`, `rex_file`, and `rex_dir`

### 📊 **Statistics Overview**
- **Compact overview page** with statistics for all domains
- **Top 5 Pages Feature** - shows most visited pages of the current week
- **Real-time data** with automatic refresh (every 5 minutes)
- **Personal access** – Matomo opens directly without login (token access, no change to the Matomo configuration)
- **Direct links** to specific Matomo dashboards

### 🌐 **Domain Management**
- **API-based domain management** via Matomo API
- **YRewrite Integration** - automatic filtering and import of YRewrite domains
- **Smart duplicate detection** - prevents importing existing domains
- **Domain deletion** - remove domains from Matomo with confirmation
- **Tracking code generation** for each domain
- **Copy-to-clipboard functionality** for tracking codes
- **Consent registration** – create Matomo in consent_kit or consent_manager with one click

### ⚙️ **Advanced Configuration**
- **Flexible API settings** (timeout, SSL verification)
- **Privacy options** (IP anonymization, cookie-free tracking)
- **One API token**, optionally generated straight from Matomo login and password
- **Consent registration**: create Matomo in consent_kit or consent_manager with one click

### 🔒 **GDPR Compliance**
- **IP anonymization** can be enabled
- **Cookie-free tracking** available
- **Do Not Track** support
- **Consent manager** integration recommended

### 🌍 **Multi-language Support**
- **Fully translated** (German/English)
- **REDAXO i18n system** integration
- **Consistent terminology** across all pages

## 🖥️ System Requirements & Recommendations

### Requirements
- **REDAXO 5.16.1+**
- **PHP 8.2+** (Recommended: PHP 8.4+)
- **rex_socket** (Core Component) for API management

### Recommendations
- **PHP cURL Extension**: Highly recommended for Server-Side Tracking.
    - Enables "Fire-and-Forget" requests (minimizes page load impact)
    - If cURL is missing, it falls back to a performant native socket implementation (since v2.2)
- **SSL Certificate**: Recommended for all domains (HTTPS)
- **YRewrite AddOn**: Recommended for multi-domain management

## ️ Installation

1. **Install AddOn** via REDAXO installer or manually
2. **Activate AddOn** in REDAXO backend
3. Open **Matomo → Setup** and walk through the five steps

## 📖 Usage

### 1. **Setup**
**Matomo → Setup** guides through the initial configuration in five steps, each showing whether it is done:

1. **Provide Matomo** – download Matomo into a folder below the web root, then complete Matomo's own installation wizard (database, superuser, first website). If you already run Matomo (even externally), skip this step. For local installations the add-on then automatically deactivates the advertising plugin "ProfessionalServices" (via Matomo's console over PHP CLI; without a CLI a hint is shown).
2. **Connection** – enter the Matomo URL and the API token. Easiest: enter username and password of a Matomo superuser, the add-on generates the token itself (the password is not stored). Alternatively paste an existing token.
3. **Websites** – lists the websites in Matomo, with a link to domain management (YRewrite import).
4. **Consent tool** – registers Matomo as a service in **consent_kit** or **consent_manager** if installed (see below).
5. **Personal access** – create a Matomo access per REDAXO user (see below).

### 2. **Configuration**
**Matomo → Configuration** now only holds the options:
- API settings (timeout, SSL verification, socket timeout)
- Tracking features (proxy, server-side tracking, browser events, top 5 pages)
- Privacy (IP anonymization, cookie-free tracking, Do Not Track, cookie lifetime)

### 3. **Manage Domains**
Under **Matomo → Domains**:
- Add new domains to Matomo manually
- **Import YRewrite domains** - select and import domains from YRewrite configuration
- **Delete domains** from Matomo with safety confirmation
- Display and copy tracking codes
- Follow consent manager recommendations

#### **YRewrite Integration:**
- **Automatic filtering**: Overview shows only YRewrite domains (+ default domain)
- **Smart import**: Select YRewrite domains to import into Matomo
- **Duplicate prevention**: Already existing domains are marked and skipped
- **Domain synchronization**: Keep Matomo and YRewrite domains in sync

### 4. **View Statistics**
- **Matomo → Overview**: KPIs (visits, unique visitors, page views, bounce rate, avg. visit duration, actions per visit, conversions, conversion rate) each compared to the previous period, a trend chart (hourly, daily or monthly, also as a table), top pages, referrers, devices, countries and a per-domain table
- **Visits by time**: columns by hour of day and weekday
- **Filters** by domain and period (today, yesterday, this week, 7, 30 or 90 days, this month, last month, year); the selection is remembered in the browser. Matomo only provides unique visitors for calendar periods (day, week, month), not for "last 7/30 days"
- **Additional websites**: by default the overview only shows Matomo websites matching the YRewrite domains of this installation. Under Configuration you can enable additional websites from the same Matomo, e.g. externally managed sites
- **Non-blocking and server-friendly**: the page appears immediately, sections load one after another via `rex-api-call=matomo_stats` (only one Matomo request at a time). Responses are cached server-side for 10 minutes (closed periods 6 hours), auto-refresh runs every 15 minutes only while the tab is visible; "Refresh" forces new data at most once per minute
- **Open Matomo**: With personal access the user lands directly in Matomo, no login
- **Direct Domain Links**: Quick access to specific domain statistics

## 📈 Evaluation: KPIs, content browser, PDF report

![Settings page „Auswertung“ (Evaluation)](docs/evaluation-settings.png)

Under **Matomo → Evaluation** (admins only) you decide what the overview shows:

- **KPIs**: choose from 20 Matomo metrics (visits, pageviews, downloads, site searches, bounce rate, returning visits, referrer shares …) as default and per website. Extra Matomo requests are only made when a selected KPI needs them.
- **Sections**: content browser, site search, downloads, outlinks.
- **Content labels** for the content browser and the PDF report:
  - URL profiles of the URL addon get a label (e.g. "News", "Events"); suggestions come from the profile articles.
  - Rules on record fields set a specific label, e.g. `news_type` contains `6, 21` → "Event report". Multi-value fields (comma, pipe, semicolon) are supported; the first matching rule wins.
  - URL patterns for everything else: `/path/` (prefix), `*text*` (contains), `~regex~`.
  - A label for regular REDAXO articles (resolved via YRewrite).
- **PDF report** (requires the pdfout addon): "PDF report" on the overview creates a report for the selected website and period. Title and footer are configurable.

The content browser uses the 2,000 most viewed addresses per website and period. Several addresses of the same record (old `?id=` addresses, tracking parameters) are merged.

## 🔐 API token

The add-on needs exactly **one token of a Matomo superuser** (domains, consent registration, access management, statistics). Two ways:

- **Automatic (recommended)**: enter Matomo username and password in the setup. The add-on calls `UsersManager.createAppSpecificTokenAuth`, which Matomo allows without an existing token. The password is used for this single call only and never stored.
- **Manual**: create a token in Matomo under **Administration → Personal → Security → Auth tokens** and paste it.

The former separate "user token" is gone; an existing value is removed on update.

### Reset admin password and token

The Matomo API does not allow a password change without the current password. If it is lost, the setup (step 2, collapsible) offers a reset for **local installations**. Preferably the add-on runs `bin/matomo-user-password.php` via PHP CLI: the script bootstraps Matomo itself and sets the password through Matomo's UsersManager API, i.e. with Matomo's own database connection. Without a CLI (no `proc_open`, no PHP binary) the add-on reads the database credentials from `config/config.ini.php` and sets the password directly in the user table. Afterwards all tokens of the superuser are revoked and a new token is created. The new password is shown once. For an external Matomo use "Forgot password" there, then let the token be regenerated here.

If the database connection with the data from config.ini.php fails (the message names file, user, database and the attempted socket/TCP routes), you can enter your own credentials under **Configuration → Matomo database for password reset**.

## 👤 Personal access and auto-login

Every editor gets their own Matomo account. "Open Matomo" signs them in with it, preferably through Matomo's `logme` feature with a regular session (auto-login), otherwise via their personal token:

- In setup step 5 every REDAXO user gets an **own Matomo user** (view access to all websites), a random **password** and a **personal app token** with one click. Login and e-mail come from the REDAXO user; without a valid e-mail address in the REDAXO user no access is created, because Matomo requires a unique address per user. Password and token are stored in the REDAXO configuration (`user_access`) so the user can view and change the password on the overview.
- "Open Matomo" on the overview then calls `index.php?module=CoreHome&…&token_auth=…` – Matomo opens its full interface as that user, without login and without touching the Matomo configuration.
- Matomo only allows token access to the UI for users **without** write/superuser permissions. For Matomo administration, log in normally.
- **One Matomo account per role**: the simplest option. In step 5 a shared Matomo account is created for a REDAXO role (role, username, e-mail address, websites). All members of the role use it for "Open Matomo", auto-login and the overview and see the credentials under "My Matomo access". Personal accesses take precedence if someone needs an own account.
- **Visible websites per user**: in the access table you can define per REDAXO user which Matomo websites they may see (no selection = all). The selection is set as view access per website in Matomo and additionally filters the overview and widgets in REDAXO.
- "Remove" deletes the Matomo user and token again. Tokens are stored in the REDAXO configuration (`user_access`).
- **Auto-login (logme)**: if `login_allow_logme = 1` is set in Matomo's `config.ini.php`, "Open Matomo" signs the editor in via POST with login and md5 password of their own account; Matomo creates a regular session that persists while clicking around. For local installations the setup (step 5) enables the setting with one click through Matomo's console `config:set`, falling back to editing the file; for an external Matomo add it there and confirm it in the setup. Matomo only allows logme for accounts without superuser access, the add-on's accesses are view accounts.
- **Token access** (without auto-login): the token is not a login, it authenticates each request individually. Any URL without the token (logo, bookmarks, some actions) ends up on the login page.

### My Matomo access (overview)

Editors with personal access see the Matomo URL, their username, their **password** (revealed on click), their visible websites and a link to the Matomo login at the bottom of the overview. "Change password" sets their own or generates a new one. The change goes through the Matomo API with their own token (Matomo only requires their own current password for that), so it works for local and external Matomo. This enables the regular Matomo login including "Remember me".
- Requirement: `only_allow_secure_auth_tokens` must not be enabled in Matomo (default: off).

### Several REDAXO installations on one Matomo

- **Same person in both installations**: if the add-on finds a Matomo account with the same login and e-mail address, it creates no duplicate. The setup shows "Matomo account exists", the user links the account on the overview under "My Matomo access" with their Matomo password. Afterwards password display, auto-login and website filter work in this installation too.
- **Admin reset** revokes all tokens of the superuser, including those of other installations; regenerate the token there afterwards.
- **"All websites"** means all websites of the shared Matomo. The REDAXO overview filters to its own domains, in Matomo itself the user sees all. On a shared Matomo, select websites per user explicitly.

## 🍪 Consent registration

If **consent_kit** or **consent_manager** is installed, setup step 4 creates Matomo as a service there, including the tracking code (also with the proxy enabled) and cookie details (`_pk_id*`, `_pk_ses*`, `_pk_ref*`):

- **consent_kit** (namespace `KLXM\ConsentKit` or new `FriendsOfRedaxo\ConsentKit`): service `matomo` from the bundled preset with `matomo_url` and `site_id` from the add-on settings. For every consent_kit domain whose host matches a Matomo website, a variant with the matching site ID is created. Texts, group and domains you already edited are kept on update.
- **consent_manager**: cookie `matomo` in the `statistics` group for all languages; the group is created if missing and assigned to all domains. Since consent_manager only knows services across all domains, the stored tracking code picks the site ID at runtime by hostname (all Matomo websites, each with and without `www.`); the website selected in the setup is the fallback. An update only rewrites the tracking code.

## 🎯 Tracking Code Integration

**Important**: The AddOn does **not automatically** embed tracking codes.

### Recommended Integration:
1. Install **consent_kit** or **consent_manager** and register Matomo in setup step 4 – tracking code and cookie details are stored there automatically
2. Without a consent tool: **copy the tracking code** from the domains page and **insert it manually into templates**

### GDPR-compliant Options:
- Enable IP anonymization
- Use cookie-free tracking
- Respect Do Not Track
- Use consent manager for cookie consent

## 🔀 Other systems (TYPO3, WordPress …) tracked through their own domain

If further websites use the same Matomo, their visitors should not call Matomo directly. A proxy on the **website's own domain** receives the requests and forwards them to Matomo on the server side:

- The browser loads `matomo.js` and sends tracking requests to the site's own domain (`www.example.com/matomo/…`); the Matomo address does not appear in the page source.
- Tracker blockers interfere less often, and Safari treats the Matomo cookies as the website's own cookies (otherwise they last 7 days at most).

For websites of this REDAXO installation, the **Enable JavaScript Proxy** option under **Configuration** does this. It is no use for other systems: requests would then go to the REDAXO domain, which again is a foreign domain. Set up the official [Matomo Tracker Proxy](https://github.com/matomo-org/tracker-proxy) there instead. It needs PHP 7.2 or later and cURL or `allow_url_fopen`.

**1. Create the website in Matomo**

In the add-on under **Domains** or directly in Matomo. The site ID is needed for the tracking code. Websites without a YRewrite domain that are created under **Domains** are enabled for the overview automatically; otherwise use **Configuration → Additional websites in the overview**.

**2. Matomo user for the proxy**

Create a dedicated user in Matomo (e.g. `tracking-proxy`), give it **write** access to the websites concerned and create an auth token as this user (*Personal → Security → Auth tokens*). The permission is required so Matomo accepts the real visitor IP (`cip` parameter); without it Matomo discards the requests. Do not use the superuser token of this add-on: the token is stored in a file on the other server.

**3. Install the proxy on the website's server**

Directly under the main domain, not on a subdomain (otherwise Safari's cookie limit applies again). In the website's web root, i.e. `public/` for TYPO3 v12 and later:

```bash
cd /path/to/website/public
mkdir matomo && cd matomo
curl -L https://github.com/matomo-org/tracker-proxy/archive/refs/heads/master.tar.gz | tar xz --strip-components=1
cp config.php.example config.php
```

Set in `config.php`:

```php
$MATOMO_URL = 'https://matomo.example.org/';      // Matomo address, ending with a slash
$PROXY_URL  = 'https://www.example.com/matomo/';  // address of the proxy on the website
$TOKEN_AUTH = '…';                                // token from step 2
```

To update, run the same `curl` command in the folder again; `config.php` is kept. Use the archive, not `git clone`, otherwise test and development files end up in the web root.

**4. Point the tracking code to the own domain**

The proxy also serves the script at `matomo.php`, so `matomo.js` becomes `matomo.php`:

```html
<script>
  var _paq = window._paq = window._paq || [];
  _paq.push(['trackPageView']);
  _paq.push(['enableLinkTracking']);
  (function() {
    var u = '/matomo/';
    _paq.push(['setTrackerUrl', u + 'matomo.php']);
    _paq.push(['setSiteId', '5']); // site ID from step 1
    var d = document, g = d.createElement('script'), s = d.getElementsByTagName('script')[0];
    g.async = true; g.src = u + 'matomo.php'; s.parentNode.insertBefore(g, s);
  })();
</script>
```

- Drop any `<noscript>` part containing the Matomo address.
- In TYPO3, add the code e.g. via TypoScript (`page.jsFooterInline`) or in the page template. A Matomo extension only works if it can point both the tracker URL and the script URL to the proxy.
- As before, the code must only run after consent in the website's consent tool.

**5. Check**

- In the browser's network tab, all requests go to the own domain (`/matomo/matomo.php`), none to the Matomo address.
- Matomo's visitor log shows real locations. If every visit shows the location of the website's server, the visitor IP does not arrive: check the token and write access from step 2.

Instead of `cip`, the IP can be passed in a header (`$http_ip_forward_header` in `config.php`, then no token with write access is needed). This only works if the web server in front of Matomo and Matomo itself trust that header (`proxy_client_headers[]`, `proxy_ips[]` in `config.ini.php`); otherwise Matomo counts every visit with the proxy server's IP. Details in the [Tracker Proxy guide](https://github.com/matomo-org/tracker-proxy#readme).

## 🔧 Configuration Options

### API Settings
- `api_timeout`: Request timeout (10-120 seconds)
- `verify_ssl`: SSL certificate verification (default: on)

### Tracking Options
- `anonymize_ip`: Anonymize IP addresses
- `cookieless_tracking`: Cookie-free tracking
- `respect_dnt`: Respect Do Not Track header
- `cookie_lifetime`: Cookie lifetime

### Statistics Features
- `show_top_pages`: show top pages on the overview

### Connection & access
- `matomo_url`, `matomo_path`, `admin_token`: connection (setup step 2)
- `user_access`: personal access per REDAXO user ID (Matomo login + token)



## 🔄 API Integration

The AddOn uses the **Matomo HTTP API** for:
- Site management (create, list)
- Statistics queries (visitors, page views)
- Tracking code generation

All HTTP requests are made via `rex_socket` with configurable timeouts and SSL options.

## Server-Side Tracking (No JS & No Cookies)

REDAXO can take over the role of Matomo JavaScript entirely, reporting page views directly from the server to Matomo. This makes tracking independent of adblockers, disabled JavaScript, and browser tracking protection.

### Activation

Under **Matomo → Configuration**:
1. Enable **"Enable server-side tracking"**
2. Enter the **Matomo Site ID** (found in Matomo under Administration → Websites)

### What is tracked automatically
- Page views (title + URL) of all REDAXO articles
- Real visitor IP (when the API token is configured)
- User-Agent + Accept-Language
- HTTP Referer
- YCom users as User ID (when YCom is installed)
- Bots are automatically filtered out

### AI assistants (ChatGPT, Claude, Perplexity …)

AI assistants fetch pages live during a chat, for example when someone asks ChatGPT about a topic and the assistant reads the website. They do not execute JavaScript, so regular tracking never sees them, and server-side tracking filters them out as bots. Matomo analyses these requests in its **AI Assistants** report (core plugin BotTracking), but needs a server-side report for it.

Enable it under **Matomo → Configuration → "Report AI assistant requests to Matomo"**. The option uses the **Matomo site ID** of server-side tracking; page tracking itself does not need to be enabled.

- Detected: `ChatGPT-User`, `Claude-User`, `Perplexity-User`, `MistralAI-User`, `Gemini-Deep-Research` and `Google-NotebookLM` (same list as Matomo). Training crawlers such as GPTBot or ClaudeBot are not included.
- Reported: URL, HTTP status, response size and server time (`recMode=1`, Matomo does not create a visit).
- Nothing is registered unless the user agent matches; the report is sent after the page has been delivered. Regular visitors are not affected.
- Only pages delivered by REDAXO are covered, not files served directly from `/media/` by the web server.

Manually, e.g. for custom endpoints:

```php
$tracker = \FriendsOfRedaxo\Matomo\Tracker::factory($siteId);
if ($tracker?->isAiAssistant()) {
    $tracker->trackAiAssistantRequest(null, 200);
}
```

### Browser Event Tracking (`matomo-events.js`)

In addition to server-side page tracking, a lightweight JS script can be enabled that detects browser-only events and reports them via the REDAXO server to Matomo:

- **Downloads** (PDF, ZIP, MP3 etc. – configurable extensions)
- **Outbound links** (clicks to external domains)
- **Form submissions** (all `<form>` elements)
- **Custom events** via `data-matomo-event` attribute

Activate under **Matomo → Configuration → "Enable browser event tracking"**.

Important: The AddOn intentionally does **not** auto-inject this script into frontend output.
Integration must be done manually by the integrator, e.g. via consent manager or template.

#### Manual Integration (Consent Manager / Template)
```html
<script>
window.MatomoEventsConfig = {
    endpoint: '/index.php?rex-api-call=matomo_event'
};
</script>
<script defer src="/assets/addons/matomo/matomo-events.js"></script>
```

Note: For subdirectory installations, adjust paths to the correct webroot (e.g. `/subdir/index.php?rex-api-call=matomo_event`).

#### Custom Events via Data Attribute (no JS required)
```html
<button data-matomo-event='{"category":"CTA","action":"Click","name":"Hero Button"}'>
    Book now
</button>

<a href="/product" data-matomo-event='{"category":"Product","action":"View"}'>
    View product
</a>
```

#### Script Configuration (optional)
```html
<script>
window.MatomoEventsConfig = {
    trackOutbound:  true,
    trackDownloads: true,
    extensions: ['pdf', 'zip', 'docx', 'mp4'],  // custom extensions
};
</script>
```

## 🎯 `MatomoTrack` – PHP Tracking Facade

For tracking from PHP code (modules, templates, `rex_api` functions) the static helper class `MatomoTrack` is available. It is a no-op when tracking is not configured – so it can always be called safely.

```php
use FriendsOfRedaxo\Matomo\MatomoTrack;

// Form submission (e.g. in YForm action or rex_api)
MatomoTrack::event('Form', 'Submit', 'Contact form');

// Download controller
MatomoTrack::download('https://example.com/files/brochure.pdf');

// Outbound redirect
MatomoTrack::outboundLink('https://partner.com');

// Internal search
MatomoTrack::search('redaxo themes', 'Documentation', 12);

// Goal / conversion
MatomoTrack::goal(3, 29.90);

// Manual page view (e.g. from a headless controller)
MatomoTrack::pageView('Product Detail – Red T-Shirt', 'https://example.com/products/red-tshirt');
```

## 💻 PHP Tracking API (Server-Side – direct class)

The AddOn includes a powerful PHP `Tracker` class for direct server-side tracking (e.g. for API endpoints, cronjobs, or headless applications). It uses **native sockets** in fire-and-forget mode.

### Basic Usage

```php
use FriendsOfRedaxo\Matomo\Tracker;

// 1. Initialize Tracker (automatically uses URL & Token from Config)
// You must provide the Site ID (e.g. 1)
$tracker = Tracker::factory(1);

if ($tracker) {
    // 2. Track a simple Page View
    // URL is optional (defaults to current URL)
    $tracker->trackPageView('Home Page', 'https://example.org/');

    // 3. Track an Event
    // Category, Action, Name (optional), Value (optional)
    $tracker->trackEvent('Contact Form', 'Submit', 'General Inquiry', 1);

    // 4. Track a Download
    $tracker->trackDownload('https://example.com/files/brochure.pdf');

    // 5. Track an Outbound Link
    $tracker->trackOutboundLink('https://partner.com');
    
    // 4. Track a Goal (Conversion)
    // Goal ID, Revenue (optional)
    $tracker->trackGoal(1, 49.90);
    
    // 5. Site Search
    // Keyword, Category (optional), Count (optional)
    $tracker->trackSiteSearch('redaxo', 'CMS', 12);
}
```

### Advanced Features

#### User ID & Custom Dimensions
```php
// Set a User ID (for Cross-Device Tracking)
$tracker->setUserId('user_123');

// Set Custom Dimensions (requires Plugin in Matomo)
$tracker->setCustomDimension(1, 'premium-user'); // Dimension ID 1
```

#### E-Commerce Tracking
```php
// 1. Add items to cart/order
$tracker->addEcommerceItem(
    'SKU12345',      // SKU
    'Red T-Shirt',   // Product Name
    ['Clothing', 'Shirts'], // Category (String or Array)
    19.99,           // Price
    1                // Quantity
);

// 2. Track the order
$tracker->trackEcommerceOrder(
    'ORDER-2024-001', // Order ID
    19.99,            // Grand Total
    16.80,            // Sub Total (optional)
    3.19,             // Tax (optional)
    0.00,             // Shipping (optional)
    false             // Discount (optional)
);
```

### Automatic Data
The Tracker automatically determines:
- **IP Address**: Passed to Matomo (requires the API token from the setup)
- **User Agent**: Taken from current request
- **Visitor ID**: Generated from IP/UA hash or Cookie
- **Time/Date**: Current server time

### ⚙️ Requirements in Matomo

To ensure Server-Side Tracking works correctly, some settings in Matomo might be needed:

1.  **API token**: The tracker needs a token with **Write** or **Admin** permission to set the visitor IP (`cip`). This is handled automatically with the token stored in the setup.
2.  **E-Commerce**: If you use E-Commerce tracking, you must enable "Ecommerce" for the specific website in Matomo (**Measurables > Manage > Edit Site**).
3.  **Custom Dimensions**: If you use `setCustomDimension()`, you must first create these dimensions in Matomo (**Administration > Websites > Custom Dimensions**).
4.  **Site Search**: For Site Search to appear in reports, ensure "Site Search" is enabled in the website settings (usually enabled by default).

## 🆘 Troubleshooting

### Matomo not found
- Check path and URL in the setup
- Ensure Matomo is correctly installed

### API errors
- Check the API token in the setup or let it be regenerated
- Test Matomo URL in browser
- Check SSL settings for HTTPS



## 📝 Changelog

See [CHANGELOG.md](CHANGELOG.md) (German).

## Credits

**Project Leads**  
[Daniel Springer](https://github.com/danspringer)

[Thomas Skerbis](https://github.com/skerbis)

**Contributors**  
Thanks to [VIEWSION](https://github.com/VIEWSION) for the Tracker refactoring in [PR #22](https://github.com/FriendsOfREDAXO/matomo/pull/22)

## 🤝 Support

- **GitHub**: https://github.com/FriendsOfREDAXO/matomo
- **REDAXO Community**: https://redaxo.org/forum/
- **Matomo Documentation**: https://matomo.org/docs/

## 📄 License

This AddOn is available under the MIT License. Matomo itself is available under the GPL v3 License.

---

**Developed by Friends Of REDAXO**  
For REDAXO 5.16.1+ | Matomo 4.x/5.x compatible
