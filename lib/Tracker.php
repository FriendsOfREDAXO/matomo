<?php

namespace FriendsOfRedaxo\Matomo;

use rex;
use rex_addon;
use rex_config;
use rex_logger;
use rex_request;

/**
 * Matomo Tracker Class for Server-Side Tracking.
 * Implements the Matomo Tracking API using REDAXO Core components.
 * 
 * @package FriendsOfRedaxo\Matomo
 * @see https://developer.matomo.org/api-reference/tracking-api
 */
class Tracker
{
    /** @var string */
    private string $matomoUrl;
    
    /** @var int */
    private int $siteId;
    
    /** @var string */
    private string $tokenAuth;
    
    /** @var string */
    private string $userAgent;
    
    /** @var string */
    private string $ip;
    
    /** @var string */
    private string $visitorId;
    
    /** @var int */
    private int $width = 0;
    
    /** @var int */
    private int $height = 0;
    
    /** @var array<string, mixed> */
    private array $customParameters = [];
    
    /** @var bool */
    private bool $sslVerify = false;

    /** @var string */
    private string $proxyHost = '';
    
    /** @var int */
    private int $proxyPort = 80;

    /** @var float */
    private float $socketTimeout = 1.0;

    /**
     * @param int $siteId
     * @param string $matomoUrl
     * @param string $tokenAuth Needed to force IP address
     */
    public function __construct(int $siteId, string $matomoUrl, string $tokenAuth = '')
    {
        $this->siteId = $siteId;
        $this->matomoUrl = rtrim($matomoUrl, '/');
        $this->tokenAuth = $tokenAuth;

        // Set defaults from current request
        $this->userAgent = rex_request::server('HTTP_USER_AGENT', 'string', '');
        $this->ip = rex_request::server('REMOTE_ADDR', 'string', '');
        
        // Generate Visitor ID (16 chars hex)
        // Try to get from cookie if available, or generate hash from IP/UA
        $this->visitorId = substr(md5($this->userAgent . $this->ip . date('Y-m-d')), 0, 16);
    }

    /**
     * Factory method to create a tracker instance using addon config.
     * 
     * @param int|null $siteId Optional Site ID (uses default from config if null)
     * @return self|null Returns null if configuration is missing
     */
    public static function factory(?int $siteId = null): ?self
    {
        $addon = rex_addon::get('matomo');
        if (!$addon->isAvailable()) {
            return null;
        }

        $url = $addon->getConfig('matomo_url');
        // Use admin_token as default for tracking as it requires write permissions for some features
        $token = $addon->getConfig('admin_token'); 
        
        // Try to find siteId if not provided
        if ($siteId === null) {
            // Usually we might map the current domain to a siteId here
            // implementing a simple default fallback
             /* 
                Explanation: In a real world scenario, you might want to look up the siteId 
                based on the current domain using YRewrite or similar.
                For now we require the siteId or use a config default if available.
             */
             // For this example we just return null if no siteId is given and none in config
             // Let's assume there isn't a single "default site id" in config usually.
             return null;
        }

        if (null === $url || '' === $url) {
            return null;
        }

        $tracker = new self($siteId, $url, (string) $token);
        
        // Set SSL Verify from config (Standard: true)
        $sslVerify = (bool) rex_config::get('matomo', 'verify_ssl', true);
        $tracker->setSslVerify($sslVerify);
        
        // Set Proxy Config
        $proxyHost = $addon->getConfig('http_proxy_host');
        if ($proxyHost) {
            $tracker->setProxy($proxyHost, (int) $addon->getConfig('http_proxy_port', 80));
        }

        // Set Socket Timeout
        $tracker->setSocketTimeout((float) $addon->getConfig('socket_timeout', 1.0));

        return $tracker;
    }

    public function setProxy(string $host, int $port = 80): self
    {
        $this->proxyHost = $host;
        $this->proxyPort = $port;
        return $this;
    }

    public function setSocketTimeout(float $timeout): self
    {
        $this->socketTimeout = $timeout;
        return $this;
    }

    /**
     * Sets whether SSL certificate verification should be enabled.
     */
    public function setSslVerify(bool $verify): self
    {
        $this->sslVerify = $verify;
        return $this;
    }

    /**
     * Sets the user agent.
     */
    public function setUserAgent(string $userAgent): self
    {
        $this->userAgent = $userAgent;
        return $this;
    }

    /**
     * Sets the IP address.
     * Note: Requires token_auth to be set.
     */
    public function setIp(string $ip): self
    {
        $this->ip = $ip;
        return $this;
    }

    /**
     * Sets the screen resolution.
     */
    public function setResolution(int $width, int $height): self
    {
        $this->width = $width;
        $this->height = $height;
        return $this;
    }

    /**
     * Sets the Visitor ID (16 char hex string).
     */
    public function setVisitorId(string $visitorId): self
    {
        if (1 === preg_match('/^[0-9a-fA-F]{16}$/', $visitorId)) {
            $this->visitorId = $visitorId;
        }
        return $this;
    }
    
    /**
     * Sets the User ID.
     * This connects the visitor to a known user (e.g. from YCom).
     */
    public function setUserId(string $userId): self
    {
        $this->customParameters['uid'] = $userId;
        return $this;
    }

    /**
     * Sets the HTTP Referer URL.
     */
    public function setReferer(string $referer): self
    {
        $this->customParameters['urlref'] = $referer;
        return $this;
    }

    /**
     * User-Agent-Kennungen von KI-Assistenten, die Seiten live während eines Chats abrufen.
     * Entspricht der Liste in Matomos Plugin BotTracking (plugins/BotTracking/BotDetector.php).
     * Trainings-Crawler (GPTBot, ClaudeBot …) gehören bewusst nicht dazu.
     */
    public const AI_ASSISTANT_PATTERNS = [
        'ChatGPT-User',
        'MistralAI-User',
        'Gemini-Deep-Research',
        'Claude-User',
        'Perplexity-User',
        'Google-GeminiNotebook',
        'Google-NotebookLM',
    ];

    /**
     * Prüft, ob der aktuelle Request von einem KI-Assistenten stammt (ChatGPT-User, Claude-User …).
     */
    public function isAiAssistant(): bool
    {
        return self::isAiAssistantUserAgent($this->userAgent);
    }

    public static function isAiAssistantUserAgent(string $userAgent): bool
    {
        if ('' === $userAgent) {
            return false;
        }
        foreach (self::AI_ASSISTANT_PATTERNS as $pattern) {
            if (false !== stripos($userAgent, $pattern)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Checks whether the current request originates from a known bot/crawler.
     * Uses a conservative list of common bot identifiers in the User-Agent string.
     */
    public function isBot(): bool
    {
        if ('' === $this->userAgent) {
            return false;
        }

        $botPatterns = [
            'bot', 'crawl', 'spider', 'slurp', 'search', 'fetch',
            'mediapartners', 'adsbot', 'googlebot', 'bingbot', 'facebookexternalhit',
            'twitterbot', 'linkedinbot', 'whatsapp', 'telegrambot', 'applebot',
            'duckduckbot', 'baiduspider', 'yandexbot', 'sogou', 'exabot',
            'ia_archiver', 'archive.org', 'semrushbot', 'ahrefsbot', 'mj12bot',
            'dotbot', 'rogerbot', 'uptimerobot', 'pingdom', 'dataprovider',
            'scrapy', 'python-requests', 'go-http-client', 'curl/', 'wget/',
            'libwww', 'java/', 'okhttp', 'axios', 'node-fetch',
        ];

        $ua = strtolower($this->userAgent);
        foreach ($botPatterns as $pattern) {
            if (str_contains($ua, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sets a Custom Dimension.
     * Requires the Custom Dimensions plugin in Matomo.
     * 
     * @param int $id The ID of the dimension (1-999)
     * @param string $value The value for the dimension
     */
    public function setCustomDimension(int $id, string $value): self
    {
        $this->customParameters['dimension' . $id] = $value;
        return $this;
    }

    /**
     * Sets a custom variable.
     * @deprecated Matomo suggests using Custom Dimensions instead.
     */
    public function setCustomVariable(int $id, string $name, string $value, string $scope = 'visit'): self
    {
        // Custom variables are passed as JSON encoded array in 'cvar' parameter
        // But the key depends on scope: 'cvar' (visit) or '_cvar' (page)
        
        $key = ($scope === 'page') ? '_cvar' : 'cvar';
        
        if (!isset($this->customParameters[$key])) {
             $this->customParameters[$key] = [];
        }
        
        // We need to decode first if it's already a string (which it shouldn't be in our internal array, but conceptually)
        // Actually we will build the array and json_encode it right before sending
        // For now, let's just store it in a temporary array structure inside customParameters
        if (!is_array($this->customParameters[$key])) {
            $this->customParameters[$key] = [];
        }

        $this->customParameters[$key][$id] = [$name, $value];
        
        return $this;
    }

    /**
     * Sets the timestamp for the visit.
     * Useful for importing past data.
     * Note: Requires Admin Token.
     * 
     * @param string|int $timestamp Timestamp or Date string
     */
    public function setForceVisitDateTime($timestamp): self
    {
        $this->customParameters['cdt'] = is_int($timestamp) ? $timestamp : strtotime($timestamp);
        return $this;
    }

    /**
     * Forces a new visit to be created for this request.
     */
    public function setForceNewVisit(): self
    {
        $this->customParameters['new_visit'] = 1;
        return $this;
    }
    
    /**
     * Sets a specific country, region, city and lat/long (GeoIP override).
     * Note: Requires Admin Token.
     */
    public function setLocation(string $country, string $region = '', string $city = '', float $lat = 0.0, float $long = 0.0): self
    {
        $this->customParameters['country'] = $country;
        if ('' !== $region) $this->customParameters['region'] = $region;
        if ('' !== $city) $this->customParameters['city'] = $city;
        if (0.0 !== $lat) $this->customParameters['lat'] = $lat;
        if (0.0 !== $long) $this->customParameters['long'] = $long;
        return $this;
    }

    /**
     * Sets the view to be tracked as an Ecommerce Product or Category page.
     * 
     * @param string $sku Product SKU
     * @param string $name Product Name
     * @param string|array<int, string> $category Category or Array of Categories
     * @param float $price Product Price
     */
    public function setEcommerceView(string $sku = '', string $name = '', string|array $category = '', float $price = 0.0): self
    {
        if (is_array($category)) {
             $category = json_encode($category);
        }
        
        $this->customParameters['_pkc'] = $category;
        $this->customParameters['_pkp'] = $price;
        $this->customParameters['e_c'] = ''; // Ensure not confused with event category
        $this->customParameters['e_a'] = '';
        
        // Product name and SKU are passed to trackPageView if set
        // But for consistency we store them to be used in trackPageView logic if needed
        // Matomo Logic: If SKU/Name is set, it's a product view. If only Category is set, it's a category view.
        
        // We will store them in special temporary properties or directly in customParams 
        // but they are not standard params for API, they modify how trackPageView works.
        // Actually for the HTTP API, these are NOT parameters of the request itself directly,
        // but they change the meaning of the PageView.
        
        // Wait: The JS API sets these into internal state and sends them with the page view.
        // The HTTP API expects them as specific parameters? 
        // No, looking at MatomoTracker.php:
        // $this->ecommerceView = array('_pkc' => $category, '_pkp' => $price, ...)
        // And then in getUrlTrackPageView it appends them.
        // So we need to store them in customParameters is fine, as long as sendRequest merges them.
        
        // Let's check MatomoTracker.php getUrlTrackPageView and ecommerceView again.
        // It keeps them in $this->ecommerceView and appends them to URL.
        
        // So putting them in customParameters is correct because sendRequest merges customParameters.
        
        return $this;
    }

    /**
     * Tracks a Content Impression.
     */
    public function trackContentImpression(string $contentName, string $contentPiece = 'Unknown', string $contentTarget = ''): bool
    {
        $params = [
            'c_n' => $contentName,
            'c_p' => $contentPiece,
             'url' => rex_request::server('REQUEST_SCHEME', 'string', 'http') . '://' . 
                 rex_request::server('HTTP_HOST', 'string', '') . 
                 rex_request::server('REQUEST_URI', 'string', '')
        ];
        if ('' !== $contentTarget) {
            $params['c_t'] = $contentTarget;
        }
        return $this->sendRequest($params);
    }

    /**
     * Tracks a Content Interaction.
     */
    public function trackContentInteraction(string $interaction, string $contentName, string $contentPiece = 'Unknown', string $contentTarget = ''): bool
    {
        $params = [
            'c_i' => $interaction,
            'c_n' => $contentName,
            'c_p' => $contentPiece,
             'url' => rex_request::server('REQUEST_SCHEME', 'string', 'http') . '://' . 
                 rex_request::server('HTTP_HOST', 'string', '') . 
                 rex_request::server('REQUEST_URI', 'string', '')
        ];
        if ('' !== $contentTarget) {
            $params['c_t'] = $contentTarget;
        }
        return $this->sendRequest($params);
    }

    /**
     * Tracks a Crash/Exception.
     * Useful for backend error logging.
     * 
     * @param string $message Error message
     * @param string $type Error type (e.g. Exception class)
     * @param string $file File where error occurred
     * @param int $line Line number
     * @param string $stacktrace Stacktrace
     */
    public function trackCrash(string $message, string $type = '', string $file = '', int $line = 0, string $stacktrace = ''): bool
    {
        $params = [
            'ca' => 1,
            'cra' => $message,
                 'url' => rex_request::server('REQUEST_SCHEME', 'string', 'http') . '://' . 
                     rex_request::server('HTTP_HOST', 'string', '') . 
                     rex_request::server('REQUEST_URI', 'string', '')
        ];
        
        if ('' !== $type) $params['cra_tp'] = $type;
        if ('' !== $file) $params['cra_ru'] = $file;
        if (0 !== $line) $params['cra_rl'] = $line;
        if ('' !== $stacktrace) $params['cra_st'] = $stacktrace;
        
        return $this->sendRequest($params);
    }

    /**
     * Tracks a file download click.
     * The file URL must be whitelisted in Matomo (Administration → Websites → Downloads).
     * Use $pageUrl to pass the page the user was on when clicking.
     *
     * @param string $fileUrl  Absolute URL of the downloaded file
     * @param string $pageUrl  The page URL (defaults to current server request URI)
     */
    public function trackDownload(string $fileUrl, string $pageUrl = ''): bool
    {
        if ('' === $pageUrl) {
            $pageUrl = rex_request::server('REQUEST_SCHEME', 'string', 'https') . '://'
                . rex_request::server('HTTP_HOST', 'string', '')
                . rex_request::server('REQUEST_URI', 'string', '/');
        }

        return $this->sendRequest([
            'download' => $fileUrl,
            'url'      => $pageUrl,
        ]);
    }

    /**
     * Tracks an outbound link click.
     *
     * @param string $linkUrl  Absolute URL of the external link
     * @param string $pageUrl  The page URL (defaults to current server request URI)
     */
    public function trackOutboundLink(string $linkUrl, string $pageUrl = ''): bool
    {
        if ('' === $pageUrl) {
            $pageUrl = rex_request::server('REQUEST_SCHEME', 'string', 'https') . '://'
                . rex_request::server('HTTP_HOST', 'string', '')
                . rex_request::server('REQUEST_URI', 'string', '/');
        }

        return $this->sendRequest([
            'link' => $linkUrl,
            'url'  => $pageUrl,
        ]);
    }

    /**
     * Tracks a page view.
     * 
     * @param string $documentTitle The title of the page
     * @param string|null $url The URL of the page (defaults to current URL)
     */
    public function trackPageView(string $documentTitle, ?string $url = null): bool
    {
        if ($url === null) {
                 $url = rex_request::server('REQUEST_SCHEME', 'string', 'http') . '://' . 
                     rex_request::server('HTTP_HOST', 'string', '') . 
                     rex_request::server('REQUEST_URI', 'string', '');
        }

        return $this->sendRequest([
            'action_name' => $documentTitle,
            'url' => $url,
        ]);
    }

    /**
     * Meldet den Abruf eines KI-Assistenten an Matomos Bericht „KI-Assistenten“ (Core-Plugin BotTracking in Matomo 5).
     * recMode=1 sorgt dafür, dass Matomo den Request nur als Bot-Anfrage verarbeitet und keinen Besuch anlegt.
     *
     * @param string|null $url Abgerufene URL (Standard: aktuelle URL)
     * @param int|null $httpStatus HTTP-Statuscode der Antwort
     * @param int|null $responseBytes Größe der Antwort in Bytes
     * @param int|null $serverTimeMs Antwortzeit des Servers in Millisekunden
     */
    public function trackAiAssistantRequest(?string $url = null, ?int $httpStatus = null, ?int $responseBytes = null, ?int $serverTimeMs = null): bool
    {
        if ($url === null) {
            $url = (rex_request::isHttps() ? 'https' : 'http') . '://' .
                rex_request::server('HTTP_HOST', 'string', '') .
                rex_request::server('REQUEST_URI', 'string', '');
        }

        $params = [
            'recMode' => 1,
            'url' => $url,
            'source' => 'redaxo',
        ];
        if (null !== $httpStatus) {
            $params['http_status'] = $httpStatus;
        }
        if (null !== $responseBytes) {
            $params['bw_bytes'] = $responseBytes;
        }
        if (null !== $serverTimeMs) {
            $params['pf_srv'] = $serverTimeMs;
        }

        return $this->sendRequest($params);
    }

    /**
     * Tracks a goal conversion.
     * 
     * @param int $goalId
     * @param float|int $revenue
     */
    public function trackGoal(int $goalId, $revenue = 0): bool
    {
        return $this->sendRequest([
            'idgoal' => $goalId,
            'revenue' => $revenue,
                 'url' => rex_request::server('REQUEST_SCHEME', 'string', 'http') . '://' . 
                     rex_request::server('HTTP_HOST', 'string', '') . 
                     rex_request::server('REQUEST_URI', 'string', '')
        ]);
    }

    /**
     * Tracks an internal Site Search.
     * 
     * @param string $keyword The search keyword
     * @param string|null $category Optional search category
     * @param int|null $countReplies Optional number of search results
     */
    public function trackSiteSearch(string $keyword, ?string $category = null, ?int $countReplies = null): bool
    {
        $params = [
            'search' => $keyword,
                 'url' => rex_request::server('REQUEST_SCHEME', 'string', 'http') . '://' . 
                     rex_request::server('HTTP_HOST', 'string', '') . 
                     rex_request::server('REQUEST_URI', 'string', '')
        ];

        if ($category !== null) {
            $params['search_cat'] = $category;
        }
        if ($countReplies !== null) {
            $params['search_count'] = $countReplies;
        }

        return $this->sendRequest($params);
    }

    /**
     * Adds an item to the ecommerce order.
     * Must be called before trackEcommerceOrder().
     * 
     * @param string $sku SKU
     * @param string $name Product Name
     * @param string|array<int, string>|null $category Product Category (string or array of up to 5 categories)
     * @param float|int $price Price
     * @param int $quantity Quantity
     */
    public function addEcommerceItem(string $sku, string $name = '', string|array|null $category = null, float|int $price = 0, int $quantity = 1): self
    {
        if (!isset($this->customParameters['ec_items'])) {
            $this->customParameters['ec_items'] = [];
        }
        if (!is_array($this->customParameters['ec_items'])) {
            $this->customParameters['ec_items'] = [];
        }
        
        $this->customParameters['ec_items'][] = [
            $sku,
            $name,
            $category,
            $price,
            $quantity
        ];
        
        return $this;
    }

    /**
     * Tracks an Ecommerce Order.
     * 
     * @param string|int $orderId Unique Order ID
     * @param float|int $grandTotal Grand Total (Revenue)
     * @param float|int|null $subTotal Sub Total
     * @param float|int|null $tax Tax
     * @param float|int|null $shipping Shipping cost
     * @param float|int|null $discount Discount
     */
    public function trackEcommerceOrder($orderId, $grandTotal, $subTotal = null, $tax = null, $shipping = null, $discount = null): bool
    {
        $params = [
            'ec_id' => $orderId,
            'revenue' => $grandTotal,
             'url' => rex_request::server('REQUEST_SCHEME', 'string', 'http') . '://' . 
                   rex_request::server('HTTP_HOST', 'string', '') . 
                   rex_request::server('REQUEST_URI', 'string', '')
        ];
        
        if ($subTotal !== null) $params['ec_st'] = $subTotal;
        if ($tax !== null) $params['ec_tx'] = $tax;
        if ($shipping !== null) $params['ec_sh'] = $shipping;
        if ($discount !== null) $params['ec_dt'] = $discount;
        
        // ec_items are already in customParameters and will be merged in sendRequest
        // But we need to make sure they are JSON encoded correctly as well
        // This is handled in sendRequest for 'ec_items' key specifically (we need to add it there)

        $success = $this->sendRequest($params);
        
        // Clear items after order is tracked
        unset($this->customParameters['ec_items']);
        
        return $success;
    }

    /**
     * Tracks an Ecommerce Cart Update.
     * 
     * @param float|int $grandTotal Cart Grand Total
     */
    public function trackEcommerceCartUpdate($grandTotal): bool
    {
        return $this->sendRequest([
            'idgoal' => 0,
            'revenue' => $grandTotal,
            'url' => rex_request::server('REQUEST_SCHEME', 'string', 'http') . '://' . 
                   rex_request::server('HTTP_HOST', 'string', '') . 
                   rex_request::server('REQUEST_URI', 'string', '')
        ]);
        // Note: ec_items currently in buffer will be sent with this request
    }

    /**
     * Tracks an event.
     * 
     * @param string $category
     * @param string $action
     * @param string|null $name
     * @param float|int|null $value
     */
    public function trackEvent(string $category, string $action, ?string $name = null, $value = null): bool
    {
        $params = [
            'e_c' => $category,
            'e_a' => $action,
             'url' => rex_request::server('REQUEST_SCHEME', 'string', 'http') . '://' . 
                   rex_request::server('HTTP_HOST', 'string', '') . 
                   rex_request::server('REQUEST_URI', 'string', '')
        ];
        if ($name !== null) {
            $params['e_n'] = $name;
        }
        if ($value !== null) {
            $params['e_v'] = $value;
        }
        
        return $this->sendRequest($params);
    }

    /**
     * Sends the request to Matomo.
     * Uses fsockopen/transports for a non-blocking (fire-and-forget) style request.
     * 
     * @param array<string, mixed> $params
     */
    private function sendRequest(array $params): bool
    {
        $baseParams = [
            'idsite' => $this->siteId,
            'rec' => 1,
            'apiv' => 1,
            'r' => substr(str_shuffle('0123456789'), 0, 6),
            '_id' => $this->visitorId,
        ];

        if ('' !== $this->userAgent) {
            $baseParams['ua'] = $this->userAgent;
        }

        // Needed for correct IP tracking (requires Auth Token)
        if ('' !== $this->tokenAuth && '' !== $this->ip) {
            $baseParams['cip'] = $this->ip;
            $baseParams['token_auth'] = $this->tokenAuth;
        }
        
        // Resolution
        if ($this->width > 0 && $this->height > 0) {
            $baseParams['res'] = $this->width . 'x' . $this->height;
        }

        $acceptLanguage = rex_request::server('HTTP_ACCEPT_LANGUAGE', 'string', '');
        if ('' !== $acceptLanguage) {
            $baseParams['lang'] = $acceptLanguage;
        }

        // Merge base params with custom params
        $finalParams = array_merge($baseParams, $this->customParameters);
        
        // Handle JSON encoding for special parameters like cvar/_cvar/ec_items
        foreach (['cvar', '_cvar', 'ec_items'] as $jsonParam) {
            if (isset($finalParams[$jsonParam]) && is_array($finalParams[$jsonParam])) {
                $finalParams[$jsonParam] = json_encode($finalParams[$jsonParam]);
            }
        }
        
        // Merge with specific action params
        $finalParams = array_merge($finalParams, $params);

        $url = $this->matomoUrl . '/matomo.php';
        $parts = parse_url($url);
        
        if (!is_array($parts) || !isset($parts['host'])) {
            return false;
        }

        $host = $parts['host'];
        $path = $parts['path'] ?? '/';
        $scheme = $parts['scheme'] ?? 'http';
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        
        // Prepare payload
        // Trenner fest vorgeben: Auf Servern mit arg_separator.output = '&amp;' kämen sonst nur die ersten Parameter an
        $content = http_build_query($finalParams, '', '&');
        $ua = ($this->userAgent !== '') ? $this->userAgent : 'Matomo-Tracker';
        
        $request  = "POST " . ($this->proxyHost ? $url : $path) . " HTTP/1.1\r\n";
        $request .= "Host: $host\r\n";
        $request .= "User-Agent: " . $ua . "\r\n";
        $request .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $request .= "Content-Length: " . strlen($content) . "\r\n";
        $request .= "Connection: Close\r\n\r\n";
        $request .= $content;

        try {
            $targetHost = $this->proxyHost ?: $host;
            $targetPort = $this->proxyHost ? $this->proxyPort : $port;
            
            // For HTTPS via Proxy, we would need CONNECT. This simpel implementation 
            // only supports HTTP Proxy for HTTP targets or Direct connection.
            // If direct HTTPS, we use ssl:// wrapper.
            
            $transport = 'tcp://';
            if (!$this->proxyHost && $scheme === 'https') {
                $transport = 'ssl://';
            }
            
            $socketUrl = $transport . $targetHost . ':' . $targetPort;

            $context = stream_context_create([
                'ssl' => [
                    'verify_peer' => $this->sslVerify,
                    'verify_peer_name' => $this->sslVerify,
                ]
            ]);

            $fp = @stream_socket_client(
                $socketUrl, 
                $errno, 
                $errstr, 
                (float) $this->socketTimeout, // Use configured timeout
                STREAM_CLIENT_CONNECT, 
                $context
            );

            if ($fp !== false) {
                // Set non-blocking to return immediately after writing buffer
                stream_set_blocking($fp, false);
                
                fwrite($fp, $request);
                
                // Do not read response for fire-and-forget
                fclose($fp);
                
                return true;
            }
        } catch (\Throwable $e) {
            // Log error silently, don't break the page
            rex_logger::logException($e);
        }

        return false;
    }
}
