<?php
/**
 * MLR Infra Blog CMS Backend API (PHP / cPanel Production)
 * Zero-database flat-file CMS + Static SEO Page Generator
 * Automatically generates:
 *  - <slug>.html (with Article Schema, FAQPage Schema, Meta Tags, Sticky Sidebar TOC, FAQ Accordion)
 *  - blog.html (rebuilds all published blog cards)
 *  - sitemap.xml (updates blog URLs)
 *  - .htaccess (adds clean URL slug rewrite rules)
 */

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CMS-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

define('CMS_ADMIN_EMAIL', 'info@mlrinfra.com');
define('CMS_ADMIN_PASS', 'mlrinfra@123');
define('CMS_TOKEN_SECRET', 'mlr_cms_2026_secret_token_9490557886');
define('DATA_FILE', __DIR__ . '/data/blogs.json');

function getExpectedToken(): string {
    return hash('sha256', CMS_ADMIN_EMAIL . ':' . CMS_ADMIN_PASS . ':' . CMS_TOKEN_SECRET);
}

function isAuthenticated(array $payload = []): bool {
    $headerToken = $_SERVER['HTTP_X_CMS_TOKEN'] ?? '';
    $bodyToken = $payload['token'] ?? ($_GET['token'] ?? '');
    $token = $headerToken ?: $bodyToken;
    return hash_equals(getExpectedToken(), (string)$token);
}

function loadBlogs(): array {
    if (!file_exists(DATA_FILE)) {
        return [];
    }
    $raw = file_get_contents(DATA_FILE);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function saveBlogsData(array $blogs): void {
    if (!is_dir(dirname(DATA_FILE))) {
        mkdir(dirname(DATA_FILE), 0755, true);
    }
    file_put_contents(DATA_FILE, json_encode(array_values($blogs), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function esc(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function slugify(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-') ?: 'blog-post-' . time();
}

function generateArticleHtml(array $blog): string {
    $slug = slugify($blog['slug'] ?? $blog['title'] ?? 'blog-post');
    $title = $blog['title'] ?? 'Untitled Article';
    $subtitle = $blog['subtitle'] ?? ($blog['metaDescription'] ?? '');
    $metaTitle = $blog['metaTitle'] ?: ($title . ' | MLR Infra');
    $metaDesc = $blog['metaDescription'] ?: $subtitle;
    $canonicalUrl = "https://mlrinfra.com/{$slug}/";
    $categoryPill = $blog['categoryPill'] ?: strtoupper($blog['category'] ?? 'CONSTRUCTION INSIGHTS');
    $readTime = $blog['readTime'] ?: '5 min read';
    $publishDate = $blog['publishDate'] ?: date('Y-m-d');
    $displayDate = $blog['displayDate'] ?: date('F j, Y', strtotime($publishDate));
    $authorName = $blog['authorName'] ?: 'MLR INFRA';
    $authorRole = $blog['authorRole'] ?: 'On-Site Concrete Manufacturing • India';
    $featuredImage = $blog['featuredImage'] ?: 'assets/on-site-concrete-manufacturing.jpg';
    $featuredImageAlt = $blog['featuredImageAlt'] ?: $title;
    $featuredImageCaption = $blog['featuredImageCaption'] ?: $subtitle;
    $keywords = is_array($blog['keywords'] ?? null) ? $blog['keywords'] : [];
    $stats = is_array($blog['stats'] ?? null) ? $blog['stats'] : [];
    $introHtml = $blog['introHtml'] ?? '';
    $sections = is_array($blog['sections'] ?? null) ? $blog['sections'] : [];
    $ctaTitle = $blog['ctaTitle'] ?: 'Conclusion – Improve Construction Efficiency with MLR INFRA';
    $ctaHtml = $blog['ctaHtml'] ?: '<p><a href="index.html#contact">Contact Us</a> to discuss your project requirements and explore how MLR INFRA can support your construction operations.</p>';
    $faqs = is_array($blog['faqs'] ?? null) ? $blog['faqs'] : [];

    // Build Article Schema
    $articleSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => $title,
        'description' => $metaDesc,
        'keywords' => array_values($keywords),
        'author' => [
            '@type' => 'Organization',
            'name' => $authorName
        ],
        'publisher' => [
            '@type' => 'Organization',
            'name' => $authorName,
            'url' => 'https://mlrinfra.com/'
        ],
        'mainEntityOfPage' => [
            '@type' => 'WebPage',
            '@id' => $canonicalUrl
        ],
        'datePublished' => $publishDate,
        'dateModified' => $publishDate
    ];
    $articleSchemaJson = json_encode($articleSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    // Build FAQ Schema
    $faqEntities = [];
    foreach ($faqs as $f) {
        if (empty(trim($f['question'] ?? ''))) continue;
        $faqEntities[] = [
            '@type' => 'Question',
            'name' => trim($f['question']),
            'acceptedAnswer' => [
                '@type' => 'Answer',
                'text' => trim($f['answer'] ?? '')
            ]
        ];
    }
    $faqSchemaBlock = '';
    if (!empty($faqEntities)) {
        $faqSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $faqEntities
        ];
        $faqJson = json_encode($faqSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $faqSchemaBlock = "\n  <!-- FAQ Schema Code -->\n  <script type=\"application/ld+json\">\n{$faqJson}\n  </script>";
    }

    // Stats strip HTML
    $statsHtml = '';
    if (!empty($stats)) {
        $cards = '';
        foreach ($stats as $st) {
            if (empty(trim($st['value'] ?? ''))) continue;
            $val = esc($st['value']);
            $lbl = esc($st['label'] ?? '');
            $cards .= "                <div class=\"blog-stat-card\">\n                  <div class=\"blog-stat-value\">{$val}</div>\n                  <div class=\"blog-stat-label\">{$lbl}</div>\n                </div>\n";
        }
        if ($cards !== '') {
            $statsHtml = "\n              <div class=\"blog-stats-grid\" aria-label=\"Key Highlights\">\n{$cards}              </div>";
        }
    }

    // Sections HTML & TOC HTML
    $sectionsHtml = '';
    $tocItemsHtml = "                  <li>\n                    <a href=\"#introduction\" class=\"blog-toc-link active\">\n                      <span class=\"toc-dot\" aria-hidden=\"true\"></span>\n                      <span>Introduction</span>\n                    </a>\n                  </li>\n";

    foreach ($sections as $idx => $sec) {
        $secHeading = trim($sec['heading'] ?? '');
        if ($secHeading === '') continue;
        $secId = !empty($sec['id']) ? slugify($sec['id']) : ('section-' . ($idx + 1));
        $secToc = trim($sec['tocTitle'] ?? '') ?: $secHeading;
        $secBody = $sec['bodyHtml'] ?? '';
        $sectionsHtml .= "\n            <!-- SECTION " . ($idx + 1) . " -->\n            <div id=\"" . esc($secId) . "\" class=\"blog-section-anchor\">\n              <h2>" . esc($secHeading) . "</h2>\n              {$secBody}\n            </div>\n";
        $tocItemsHtml .= "                  <li>\n                    <a href=\"#" . esc($secId) . "\" class=\"blog-toc-link\">\n                      <span class=\"toc-dot\" aria-hidden=\"true\"></span>\n                      <span>" . esc($secToc) . "</span>\n                    </a>\n                  </li>\n";
    }

    $tocItemsHtml .= "                  <li>\n                    <a href=\"#conclusion\" class=\"blog-toc-link\">\n                      <span class=\"toc-dot\" aria-hidden=\"true\"></span>\n                      <span>Conclusion</span>\n                    </a>\n                  </li>\n";

    // FAQ HTML
    $faqSectionHtml = '';
    if (!empty($faqEntities)) {
        $tocItemsHtml .= "                  <li>\n                    <a href=\"#blog-faq\" class=\"blog-toc-link\">\n                      <span class=\"toc-dot\" aria-hidden=\"true\"></span>\n                      <span>Frequently Asked Questions</span>\n                    </a>\n                  </li>\n";
        $faqCards = '';
        foreach ($faqEntities as $i => $fe) {
            $num = $i + 1;
            $isOpen = ($i === 0);
            $expanded = $isOpen ? 'true' : 'false';
            $openClass = $isOpen ? ' open' : '';
            $qText = esc($num . '. ' . $fe['name']);
            $aText = esc($fe['acceptedAnswer']['text']);
            $faqCards .= "                <div class=\"blog-faq-card\">\n                  <button class=\"faq-trigger\" aria-expanded=\"{$expanded}\" aria-controls=\"blog-faq-ans-{$num}\" id=\"blog-faq-btn-{$num}\" type=\"button\">\n                    <span class=\"blog-faq-q\">{$qText}</span>\n                    <span class=\"blog-faq-chevron\" aria-hidden=\"true\">\n                      <svg viewBox=\"0 0 16 16\" width=\"14\" height=\"14\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2.2\" stroke-linecap=\"round\" stroke-linejoin=\"round\">\n                        <polyline points=\"4 6 8 10 12 6\"/>\n                      </svg>\n                    </span>\n                  </button>\n                  <div class=\"faq-panel{$openClass}\" id=\"blog-faq-ans-{$num}\" role=\"region\" aria-labelledby=\"blog-faq-btn-{$num}\">\n                    <div class=\"blog-faq-a\">\n                      <p>{$aText}</p>\n                    </div>\n                  </div>\n                </div>\n";
        }
        $faqSectionHtml = "\n            <!-- FREQUENTLY ASKED QUESTIONS (FAQs) -->\n            <div id=\"blog-faq\" class=\"blog-faq-wrapper blog-section-anchor\">\n              <span class=\"blog-faq-eyebrow\">COMMON QUESTIONS</span>\n              <h2>Frequently Asked Questions (FAQs)</h2>\n              <div class=\"blog-faq-list\">\n{$faqCards}              </div>\n            </div>\n";
    }

    $encodedTitle = rawurlencode($title);
    $encodedUrl = rawurlencode($canonicalUrl);
    $ogImage = strpos($featuredImage, 'http') === 0 ? $featuredImage : ('https://mlrinfra.com/' . ltrim($featuredImage, '/'));

    return '<!DOCTYPE html>
<html lang="en" class="is-loading">

<head>
  <meta name="google-site-verification" content="Per1ykr1Ec8-plLlOXUkdRUyiqHVOrGWuBBB0OksPsI" />
  <!-- Google Tag Manager -->
  <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({\'gtm.start\':
  new Date().getTime(),event:\'gtm.js\'});var f=d.getElementsByTagName(s)[0],
  j=d.createElement(s),dl=l!=\'dataLayer\'?\'&l=\'+l:\'\';j.async=true;j.src=
  \'https://www.googletagmanager.com/gtm.js?id=\'+i+dl;f.parentNode.insertBefore(j,f);
  })(window,document,\'script\',\'dataLayer\',\'GTM-TPG2HS79\');</script>
  <!-- End Google Tag Manager -->
  <!-- Microsoft Clarity -->
  <script type="text/javascript">
    (function(c,l,a,r,i,t,y){
        c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
        t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
        y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
    })(window, document, "clarity", "script", "z9swehgft9");
  </script>
  <!-- End Microsoft Clarity -->
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>' . esc($metaTitle) . '</title>
  <meta name="description" content="' . esc($metaDesc) . '">
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="' . esc($canonicalUrl) . '" />
  <meta name="theme-color" content="#0056A7">
  <link rel="icon" type="image/svg+xml" href="assets/mlr-favicon.svg">
  <link rel="icon" type="image/png" href="assets/mlr-favicon.png">
  <link rel="shortcut icon" href="assets/mlr-favicon.png">
  <link rel="apple-touch-icon" href="assets/mlr-favicon.png">

  <!-- Open Graph -->
  <meta property="og:type" content="article">
  <meta property="og:title" content="' . esc($metaTitle) . '">
  <meta property="og:description" content="' . esc($metaDesc) . '">
  <meta property="og:url" content="' . esc($canonicalUrl) . '">
  <meta property="og:image" content="' . esc($ogImage) . '">

  <!-- Google Fonts: Archivo, Plus Jakarta Sans, JetBrains Mono -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link
    href="https://fonts.googleapis.com/css2?family=Archivo:ital,wdth,wght@0,100..125,600..800;1,100..125,600..800&family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap"
    rel="stylesheet">

  <!-- Custom Styles -->
  <link rel="stylesheet" href="styles.css?v=18">

  <!-- Article Schema Code -->
  <script type="application/ld+json">
' . $articleSchemaJson . '
  </script>' . $faqSchemaBlock . '
</head>

<body class="blog-page-body">
  <!-- ============ MLR PRELOADER ============ -->
  <div id="mlr-preloader" role="status" aria-label="Loading">
    <svg class="mlr-logo" viewBox="182 185 596 170" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
      <defs>
        <clipPath id="mlrWordClip"><rect x="385" y="216" width="345" height="106"/></clipPath>
        <clipPath id="mlrTrackClip"><rect x="390.56" y="340.5" width="376.47" height="3.91"/></clipPath>
      </defs>
      <polygon class="mlr-frame" fill="#0056A7" points="256.73,195.59 192.73,259.58 192.73,344.41 365.88,344.41 365.88,195.59"/>
      <polygon class="mlr-bar b1" fill="#fff" points="217.49,270 217.45,319.69 242.19,319.69 242.25,245.15"/>
      <polygon class="mlr-bar b2" fill="#fff" points="267.01,220.31 242.25,245.15 266.99,245.15 266.93,319.69 291.66,319.69 291.75,220.31"/>
      <polygon class="mlr-bar b3" fill="#fff" points="316.45,270 316.4,319.69 341.14,319.69 341.18,270"/>
      <polygon class="mlr-arrow" fill="#8DC63F" points="316.49,220.31 291.73,245.15 316.47,245.15 316.45,270 341.2,245.15 341.23,220.31"/>
      <g clip-path="url(#mlrWordClip)" fill="#0056A7">
        <polygon class="mlr-ltr m1" points="440.13,220.31 415.34,220.31 390.58,245.15 390.57,319.69 415.31,319.69 415.38,245.15 440.11,245.15 440.05,319.69 464.79,319.69 464.87,220.31"/>
        <polygon class="mlr-ltr m2" points="514.35,220.31 489.61,220.31 464.85,245.15 489.59,245.15 489.53,319.69 514.26,319.69"/>
        <polygon class="mlr-ltr l" points="557.05,294.85 557.07,220.31 532.33,220.31 532.25,319.69 606.47,319.69 606.53,294.85"/>
        <path class="mlr-ltr r" d="M711.44,275.27l12.37-12.37l0-17.8l-24.87-24.78l-74.49-0.02h-0.02v67.37v32.01h24.74l0.01-32.01l41.3,0.01
          l8.58,8.6l-0.01,23.4h24.74l0.01-31.99h0.01v-0.02L711.44,275.27z M699.07,254.53l-8.41,8.43l-41.48-0.01l0-17.89l40.46,0.01
          l9.43,9.44V254.53z"/>
      </g>
      <g fill="#8DC63F">
        <path class="mlr-inf" d="M767.03,319.69h-18.49v-3.52h18.49V319.69z"/>
        <path class="mlr-inf" d="M767.03,310.45h-18.49v-3.56l13.29-11.13h-13.29v-3.52h18.49v3.56l-13.32,11.13h13.32V310.45z"/>
        <path class="mlr-inf" d="M767.03,286.5h-18.49v-16.81h3.36v13.29h5.12v-11.57h3.36v11.57h6.65V286.5z"/>
        <path class="mlr-inf" d="M767.03,263.97h-18.49v-13.18c0-1.63,0.48-2.89,1.45-3.79c0.97-0.9,2.43-1.35,4.4-1.35
          c1.67,0,2.98,0.33,3.93,0.99c0.95,0.66,1.54,1.6,1.78,2.82l6.93-3.63v4l-6.8,3.37v7.26h6.8V263.97z M751.9,251.2v9.24h4.94
          l0.03-9.24c0-0.65-0.19-1.14-0.57-1.48c-0.38-0.34-1.02-0.52-1.91-0.52c-0.91,0-1.56,0.17-1.93,0.52
          C752.08,250.06,751.9,250.56,751.9,251.2z"/>
        <path class="mlr-inf" d="M767.03,239.91l-18.49-7.08v-5.43l18.49-7.08v3.83l-3.9,1.5v8.95l3.9,1.5V239.91z M759.76,233.31v-6.4
          l-7.99,3.06v0.29L759.76,233.31z"/>
      </g>
      <g clip-path="url(#mlrTrackClip)">
        <rect class="mlr-track" x="390.56" y="340.5" width="376.47" height="3.91" fill="#E3ECF6"/>
        <rect class="mlr-sweep" x="390.56" y="340.5" width="90" height="3.91" fill="#8DC63F"/>
      </g>
    </svg>
  </div>

  <script>
    (function () {
      var el = document.getElementById(\'mlr-preloader\');
      var start = performance.now();
      var MIN_SHOW = 2600;
      var finished = false;
      function done() {
        if (finished) return;
        finished = true;
        var delay = Math.max(0, MIN_SHOW - (performance.now() - start));
        setTimeout(function () {
          if (el) el.classList.add(\'is-done\');
          document.documentElement.classList.remove(\'is-loading\');
          if (window.lenis) window.lenis.start();
        }, delay);
      }
      if (document.readyState === \'complete\') done();
      else window.addEventListener(\'load\', done);
      setTimeout(done, 3200);
      window.MLRPreloader = { done: done };
    })();
  </script>

  <!-- Google Tag Manager (noscript) -->
  <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TPG2HS79"
  height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>

  <!-- Top Reading Progress Bar -->
  <div class="blog-reading-progress" aria-hidden="true">
    <div class="blog-reading-progress-fill" id="blogReadingProgressFill"></div>
  </div>

  <a href="#article-main" class="skip-link">Skip to main content</a>

  <header class="site-header" id="siteHeader">
    <div class="nav-container">
      <a href="index.html" class="nav-brand" aria-label="MLR Infra Building Materials Home">
        <img src="assets/mlr-logo.svg?v=4" alt="MLR Infra Building Materials" class="nav-logo-img">
      </a>
      <nav class="nav-desktop" aria-label="Main Navigation">
        <ul class="nav-menu" id="desktopNav">
          <li><a href="index.html#home" class="nav-link">Home</a></li>
          <li><a href="index.html#about" class="nav-link">About</a></li>
          <li><a href="index.html#products" class="nav-link">Products</a></li>
          <li><a href="index.html#projects" class="nav-link">Projects</a></li>
          <li><a href="index.html#how-we-work" class="nav-link">How We Work</a></li>
          <li><a href="index.html#faq" class="nav-link">FAQ</a></li>
        </ul>
      </nav>
      <div class="nav-center-indicator" id="navCenterIndicator" aria-label="Current Section">
        <div class="nav-indicator-roller" id="navIndicatorRoller">
          <span class="nav-indicator-text current" id="navIndicatorText">Blog</span>
        </div>
      </div>
      <div class="nav-right">
        <a href="index.html#contact" class="btn btn-primary" id="navGetQuoteBtn" aria-label="Contact MLR">
          <span class="btn-label">Contact</span>
          <span class="btn-arrow-block" aria-hidden="true">
            <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"
              stroke-linecap="round" stroke-linejoin="round">
              <line x1="3" y1="8" x2="13" y2="8"></line>
              <polyline points="9 4 13 8 9 12"></polyline>
            </svg>
          </span>
        </a>
        <button class="nav-toggle-btn" id="mobileNavToggle" aria-label="Toggle navigation menu" aria-expanded="false"
          aria-controls="mobileNavDrawer">
          <span></span>
          <span></span>
          <span></span>
        </button>
      </div>
    </div>
  </header>

  <nav class="mobile-nav-drawer" id="mobileNavDrawer" aria-label="Mobile Drawer Navigation">
    <a href="index.html#home" class="mobile-nav-link">Home</a>
    <a href="index.html#about" class="mobile-nav-link">About</a>
    <a href="index.html#products" class="mobile-nav-link">Products</a>
    <a href="index.html#projects" class="mobile-nav-link">Projects</a>
    <a href="index.html#how-we-work" class="mobile-nav-link">How We Work</a>
    <a href="index.html#faq" class="mobile-nav-link">FAQ</a>
    <a href="blog.html" class="mobile-nav-link active">Blog</a>
  </nav>

  <main id="article-main">
    <section class="blog-header-section">
      <div class="blog-article-container">
        <div class="blog-header-inner">
          <nav class="blog-breadcrumb" aria-label="Breadcrumb">
            <a href="index.html" class="breadcrumb-home">
              <svg viewBox="0 0 16 16" width="14" height="14" fill="currentColor" aria-hidden="true">
                <path d="M8 1.5l6.5 5.5v7a1 1 0 0 1-1 1h-4v-4.5h-3V15h-4a1 1 0 0 1-1-1V7L8 1.5z"/>
              </svg>
              Home
            </a>
            <span class="breadcrumb-sep" aria-hidden="true">&rsaquo;</span>
            <a href="blog.html">Blog</a>
            <span class="breadcrumb-sep" aria-hidden="true">&rsaquo;</span>
            <span class="breadcrumb-current" aria-current="page">' . esc($title) . '</span>
          </nav>

          <div class="blog-meta-top">
            <span class="blog-category-pill">
              <span class="pill-dot" aria-hidden="true"></span>
              ' . esc($categoryPill) . '
            </span>
            <span class="blog-read-time">
              <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                <circle cx="8" cy="8" r="6.2"/>
                <polyline points="8 4.5 8 8 10.5 9.5"/>
              </svg>
              ' . esc($readTime) . '
            </span>
          </div>

          <h1 class="blog-post-title">' . esc($title) . '</h1>
          <p class="blog-post-subtitle">' . esc($subtitle) . '</p>

          <div class="blog-author-bar">
            <div class="blog-author-left">
              <div class="blog-author-avatar">
                <img src="assets/mlr-logo.svg?v=4" alt="' . esc($authorName) . '" width="76" height="22">
              </div>
              <div class="blog-author-info">
                <div class="blog-author-name-row">
                  <span class="blog-author-name">' . esc($authorName) . '</span>
                  <span class="blog-verified-badge" title="Verified Manufacturer" aria-label="Verified Manufacturer">&#10003;</span>
                </div>
                <span class="blog-author-role">' . esc($authorRole) . '</span>
              </div>
            </div>

            <div class="blog-author-right">
              <span class="blog-pub-date">
                <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                  <rect x="2" y="3" width="12" height="11" rx="1.5"/>
                  <line x1="2" y1="6.5" x2="14" y2="6.5"/>
                  <line x1="5" y1="1.5" x2="5" y2="4"/>
                  <line x1="11" y1="1.5" x2="11" y2="4"/>
                </svg>
                ' . esc($displayDate) . '
              </span>

              <div class="blog-share-group" aria-label="Share this article">
                <a href="https://api.whatsapp.com/send?text=' . $encodedTitle . '%20' . $encodedUrl . '"
                  target="_blank" rel="noopener noreferrer" class="blog-share-btn" aria-label="Share on WhatsApp" title="Share on WhatsApp">
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                </a>
                <a href="https://www.linkedin.com/sharing/share-offsite/?url=' . $encodedUrl . '"
                  target="_blank" rel="noopener noreferrer" class="blog-share-btn" aria-label="Share on LinkedIn" title="Share on LinkedIn">
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/></svg>
                </a>
                <a href="https://www.facebook.com/sharer/sharer.php?u=' . $encodedUrl . '"
                  target="_blank" rel="noopener noreferrer" class="blog-share-btn" aria-label="Share on Facebook" title="Share on Facebook">
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>
                </a>
                <a href="https://twitter.com/intent/tweet?text=' . $encodedTitle . '&url=' . $encodedUrl . '"
                  target="_blank" rel="noopener noreferrer" class="blog-share-btn" aria-label="Share on X" title="Share on X">
                  <svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                </a>
                <button type="button" class="blog-share-btn" id="copyArticleLinkBtn" aria-label="Copy article link" title="Copy link">
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="blog-featured-section">
      <div class="blog-article-container">
        <div class="blog-featured-frame" data-skeleton="' . esc($blog['category'] ?? 'MLR Infra') . '">
          <img src="' . esc($featuredImage) . '"
            alt="' . esc($featuredImageAlt) . '"
            width="1200" height="640" loading="eager" fetchpriority="high" decoding="async">
          <div class="blog-featured-caption">
            <span>' . esc($featuredImageCaption) . '</span>
          </div>
        </div>
      </div>
    </section>

    <section class="blog-body-section">
      <div class="blog-article-container">
        <div class="blog-layout-grid">

          <article class="blog-article-content">
            <div id="introduction" class="blog-section-anchor">
              ' . $introHtml . $statsHtml . '
            </div>
' . $sectionsHtml . '
            <div id="conclusion" class="blog-cta-box blog-section-anchor">
              <div class="blog-cta-badge">&#128222; CONTACT US</div>
              <h2>' . esc($ctaTitle) . '</h2>
              ' . $ctaHtml . '
              <div class="blog-cta-actions">
                <a href="index.html#contact" class="blog-cta-btn-primary">
                  <svg viewBox="0 0 16 16" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <rect x="2" y="3" width="12" height="11" rx="1.5"/>
                    <line x1="2" y1="6.5" x2="14" y2="6.5"/>
                  </svg>
                  Contact Us
                </a>
                <a href="tel:+919490557886" class="blog-cta-btn-secondary">
                  &#128222; +91 94905 57886
                </a>
                <a href="tel:+919347557886" class="blog-cta-btn-secondary">
                  &#128222; +91 93475 57886
                </a>
              </div>
            </div>
' . $faqSectionHtml . '
          </article>

          <aside class="blog-sidebar" aria-label="Article Navigation and Product Summary">
            <div class="blog-sidebar-sticky">
              <div class="blog-toc-card">
                <div class="blog-toc-title">
                  <svg viewBox="0 0 16 16" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <line x1="2" y1="4" x2="14" y2="4"/>
                    <line x1="2" y1="8" x2="14" y2="8"/>
                    <line x1="2" y1="12" x2="10" y2="12"/>
                  </svg>
                  <span>On This Page</span>
                </div>
                <ul class="blog-toc-list">
' . $tocItemsHtml . '                </ul>
              </div>

              <div class="blog-showcase-card">
                <div class="blog-showcase-media">
                  <img src="' . esc($featuredImage) . '" alt="' . esc($featuredImageAlt) . '" width="400" height="240" loading="lazy">
                  <span class="blog-showcase-badge">' . esc(strtoupper($blog['category'] ?? 'MLR INFRA SOLUTIONS')) . '</span>
                </div>
                <div class="blog-showcase-body">
                  <h3 class="blog-showcase-title">MLR INFRA Concrete Solutions</h3>
                  <div class="blog-showcase-loc">
                    <svg viewBox="0 0 16 16" width="13" height="13" fill="currentColor" aria-hidden="true">
                      <path d="M8 1a5 5 0 0 0-5 5c0 3.75 5 9 5 9s5-5.25 5-9a5 5 0 0 0-5-5zm0 6.8A1.8 1.8 0 1 1 8 4.2a1.8 1.8 0 0 1 0 3.6z"/>
                    </svg>
                    <span>#5-40, Kollur, Tellapur, Hyderabad - 502300</span>
                  </div>
                  <ul class="blog-showcase-specs">
                    <li><span class="spec-check" aria-hidden="true">&#10003;</span> <strong>Setup:</strong> Direct On-Site Production</li>
                    <li><span class="spec-check" aria-hidden="true">&#10003;</span> <strong>Resources:</strong> Machinery, Materials &amp; Labour</li>
                    <li><span class="spec-check" aria-hidden="true">&#10003;</span> <strong>Products:</strong> Blocks, Pavers &amp; Precast</li>
                    <li><span class="spec-check" aria-hidden="true">&#10003;</span> <strong>Coverage:</strong> Hyderabad &amp; Across India</li>
                  </ul>
                  <a href="index.html#contact" class="blog-showcase-btn">Request a Project Quote</a>
                </div>
              </div>
            </div>
          </aside>

        </div>
      </div>
    </section>
  </main>

  <footer class="footer-section">
    <div class="container">
      <div class="footer-island">
        <div class="footer-top-row">
          <div class="footer-brand-col">
            <a href="index.html" class="footer-logo-link" aria-label="MLR Building Materials Home">
              <img src="assets/mlr-logo-white.svg?v=4" alt="MLR Building Materials" class="footer-logo" width="186" height="48">
            </a>
            <h3 class="footer-headline">Building stronger foundations, one site at a time.</h3>
            <p class="footer-brand-tag">Concrete products and coordinated site support for construction projects.</p>
            <div class="footer-socials" aria-label="MLR Infra Social Media">
              <a href="https://www.facebook.com/profile.php?id=61595136520398" target="_blank" rel="noopener noreferrer" class="footer-social-link" aria-label="MLR Infra on Facebook" title="Facebook">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>
              </a>
              <a href="https://www.instagram.com/mlrinfraofficial/" target="_blank" rel="noopener noreferrer" class="footer-social-link" aria-label="MLR Infra on Instagram" title="Instagram">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>
              </a>
              <a href="https://x.com/MLRINFRA" target="_blank" rel="noopener noreferrer" class="footer-social-link" aria-label="MLR Infra on X" title="X (Twitter)">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
              </a>
              <a href="https://www.youtube.com/@MLRInfra" target="_blank" rel="noopener noreferrer" class="footer-social-link" aria-label="MLR Infra on YouTube" title="YouTube">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
              </a>
            </div>
          </div>

          <div class="footer-links-col">
            <div class="footer-col-title">NAVIGATION</div>
            <ul class="footer-links-list">
              <li><a href="index.html#home">Home</a></li>
              <li><a href="index.html#about">About</a></li>
              <li><a href="index.html#products">Products</a></li>
              <li><a href="index.html#projects">Projects</a></li>
              <li><a href="index.html#how-we-work">How We Work</a></li>
              <li><a href="index.html#faq">FAQ</a></li>
              <li><a href="blog.html">Blog</a></li>
              <li><a href="index.html#contact">Contact</a></li>
            </ul>
          </div>

          <div class="footer-links-col">
            <div class="footer-col-title">PRODUCTS</div>
            <ul class="footer-links-list">
              <li><a href="index.html#products">Solid CC Bricks</a></li>
              <li><a href="index.html#products">Hollow CC Bricks</a></li>
              <li><a href="index.html#products">Fly Ash Bricks</a></li>
              <li><a href="index.html#products">Interlocking Bricks</a></li>
              <li><a href="index.html#products">Precast Compound Walls</a></li>
              <li><a href="index.html#products">Modular RCC Walls</a></li>
            </ul>
          </div>

          <div class="footer-contact-col">
            <div class="footer-col-title">OFFICES</div>
            <p class="footer-addr"><strong>Head office:</strong> #5-40, Kollur, Tellapur, Hyderabad - 502300</p>
            <p class="footer-addr mt-2"><strong>Phone:</strong> <a href="tel:+919490557886" class="footer-phone-link">+91 94905 57886</a>, <a href="tel:+919347557886" class="footer-phone-link">+91 93475 57886</a></p>
            <p class="footer-addr mt-2"><strong>Email:</strong> <a href="mailto:info@mlrinfra.com" class="footer-phone-link">info@mlrinfra.com</a></p>
          </div>
        </div>

        <p class="footer-mega" aria-hidden="true">We bring the factory to your site.</p>

        <div class="footer-bottom-row">
          <div class="footer-copy">
            &copy; 2026 MLR Building Materials. All rights reserved.
          </div>
          <div class="footer-terms">
            <span>On-site concrete manufacturing</span>
            <span class="dot-sep">&bull;</span>
            <a href="#article-main" class="back-top-link">Back to top &uarr;</a>
          </div>
        </div>
      </div>
    </div>
  </footer>

  <script src="assets/lenis.min.js" defer></script>
  <script src="main.js?v=8" defer></script>
</body>

</html>';
}

function rebuildAllStaticFiles(array $blogs): void {
    $published = array_values(array_filter($blogs, fn($b) => ($b['status'] ?? 'published') === 'published'));

    // 1. Generate each article HTML file
    foreach ($published as $blog) {
        $slug = slugify($blog['slug'] ?? $blog['title'] ?? 'blog-post');
        $html = generateArticleHtml($blog);
        file_put_contents(__DIR__ . '/' . $slug . '.html', $html);
    }

    // 2. Update blog.html cards inside <section class="blog-grid-section">
    $cardsHtml = '';
    foreach ($published as $idx => $blog) {
        $slug = slugify($blog['slug'] ?? $blog['title'] ?? 'blog-post');
        $title = esc($blog['title'] ?? 'Untitled');
        $cat = esc(strtoupper($blog['category'] ?? 'INSIGHTS'));
        $rt = esc(strtoupper($blog['readTime'] ?? '5 MIN READ'));
        $excerpt = esc($blog['excerpt'] ?: ($blog['metaDescription'] ?? ''));
        $img = esc($blog['featuredImage'] ?: 'assets/on-site-concrete-manufacturing.jpg');
        $imgAlt = esc($blog['featuredImageAlt'] ?: ($blog['title'] ?? 'MLR Infra'));
        $author = esc($blog['authorName'] ?: 'MLR INFRA');
        $date = esc($blog['displayDate'] ?: ($blog['publishDate'] ?? ''));
        $loading = $idx === 0 ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"';

        $cardsHtml .= '        <a href="' . esc($slug) . '.html" class="featured-article-card" aria-label="Read article: ' . $title . '">
          <div class="featured-card-image" data-skeleton="' . $cat . '">
            <img src="' . $img . '"
              alt="' . $imgAlt . '"
              width="720" height="480" ' . $loading . ' decoding="async">
          </div>
          <div class="featured-card-content">
            <div class="featured-card-category">
              <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="2" y="2" width="5" height="5"/>
                <rect x="9" y="2" width="5" height="5"/>
                <rect x="2" y="9" width="5" height="5"/>
                <rect x="9" y="9" width="5" height="5"/>
              </svg>
              <span>' . $cat . ' &bull; ' . $rt . '</span>
            </div>
            <h2 class="featured-card-title">
              ' . $title . '
            </h2>
            <p class="featured-card-excerpt">
              ' . $excerpt . '
            </p>
            <div class="featured-card-footer">
              <div class="featured-card-author">
                <div class="featured-author-logo">
                  <img src="assets/mlr-logo.svg?v=4" alt="' . $author . '" width="96" height="26">
                </div>
                <div class="featured-author-meta">
                  <span class="featured-author-name">' . $author . '</span>
                  <span class="featured-author-date">' . $date . '</span>
                </div>
              </div>
              <span class="featured-read-link">
                Read Full Article <span class="featured-read-arrow" aria-hidden="true">&rarr;</span>
              </span>
            </div>
          </div>
        </a>' . "\n\n";
    }

    $blogHubFile = __DIR__ . '/blog.html';
    if (file_exists($blogHubFile)) {
        $hubContent = file_get_contents($blogHubFile);
        $newGridSection = '<section class="blog-grid-section">' . "\n" . '      <div class="blog-hub-container">' . "\n" . rtrim($cardsHtml) . "\n" . '      </div>' . "\n" . '    </section>';
        $hubContent = preg_replace('/<section class="blog-grid-section">[\s\S]*?<\/section>/', $newGridSection, $hubContent, 1);
        file_put_contents($blogHubFile, $hubContent);
    }

    // 3. Update .htaccess
    $htaccessRules = "<IfModule mod_rewrite.c>\n  RewriteEngine On\n  RewriteBase /\n\n  # Blog & Admin routes\n  RewriteRule ^blog/?$ blog.html [L]\n  RewriteRule ^admin/?$ admin.html [L]\n";
    foreach ($published as $blog) {
        $slug = slugify($blog['slug'] ?? $blog['title'] ?? 'blog-post');
        $htaccessRules .= "  RewriteRule ^{$slug}/?$ {$slug}.html [L]\n";
    }
    $htaccessRules .= "\n  # Section SEO URL slugs -> index.html\n  RewriteRule ^on-site-concrete-manufacturing-services-in-india/?$ index.html [L]\n  RewriteRule ^construction-materials-and-services-in-hyderabad/?$ index.html [L]\n  RewriteRule ^construction-material-supply-projects-telangana/?$ index.html [L]\n  RewriteRule ^on-site-concrete-manufacturing-process/?$ index.html [L]\n  RewriteRule ^small-quantity-concrete-products-supply/?$ index.html [L]\n  RewriteRule ^contact-concrete-products-manufacturer-hyderabad/?$ index.html [L]\n</IfModule>";
    file_put_contents(__DIR__ . '/.htaccess', $htaccessRules);

    // 4. Update sitemap.xml
    $today = date('Y-m-d');
    $sitemap = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $coreUrls = [
        ['loc' => 'https://mlrinfra.com/', 'priority' => '1.0', 'freq' => 'weekly'],
        ['loc' => 'https://mlrinfra.com/on-site-concrete-manufacturing-services-in-india', 'priority' => '0.9', 'freq' => 'monthly'],
        ['loc' => 'https://mlrinfra.com/construction-materials-and-services-in-hyderabad', 'priority' => '0.9', 'freq' => 'monthly'],
        ['loc' => 'https://mlrinfra.com/construction-material-supply-projects-telangana', 'priority' => '0.8', 'freq' => 'monthly'],
        ['loc' => 'https://mlrinfra.com/on-site-concrete-manufacturing-process', 'priority' => '0.8', 'freq' => 'monthly'],
        ['loc' => 'https://mlrinfra.com/small-quantity-concrete-products-supply', 'priority' => '0.8', 'freq' => 'monthly'],
        ['loc' => 'https://mlrinfra.com/contact-concrete-products-manufacturer-hyderabad', 'priority' => '0.9', 'freq' => 'monthly'],
        ['loc' => 'https://mlrinfra.com/blog.html', 'priority' => '0.8', 'freq' => 'weekly']
    ];
    foreach ($coreUrls as $u) {
        $sitemap .= "  <url>\n    <loc>{$u['loc']}</loc>\n    <lastmod>{$today}</lastmod>\n    <changefreq>{$u['freq']}</changefreq>\n    <priority>{$u['priority']}</priority>\n  </url>\n";
    }
    foreach ($published as $blog) {
        $slug = slugify($blog['slug'] ?? $blog['title'] ?? 'blog-post');
        $lastmod = $blog['publishDate'] ?: $today;
        $sitemap .= "  <url>\n    <loc>https://mlrinfra.com/{$slug}/</loc>\n    <lastmod>{$lastmod}</lastmod>\n    <changefreq>monthly</changefreq>\n    <priority>0.8</priority>\n  </url>\n";
    }
    $sitemap .= "</urlset>";
    file_put_contents(__DIR__ . '/sitemap.xml', $sitemap);
}

$action = $_GET['action'] ?? '';
$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput ?: '{}', true);
if (!is_array($payload)) $payload = [];
if (empty($action) && !empty($payload['action'])) {
    $action = $payload['action'];
}

if ($action === 'login') {
    $email = trim($payload['email'] ?? '');
    $password = trim($payload['password'] ?? '');
    if (strcasecmp($email, CMS_ADMIN_EMAIL) === 0 && $password === CMS_ADMIN_PASS) {
        echo json_encode([
            'success' => true,
            'token' => getExpectedToken(),
            'user' => ['email' => CMS_ADMIN_EMAIL, 'role' => 'Digital Marketing & Content Admin']
        ]);
    } else {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
    }
    exit;
}

if ($action === 'list') {
    echo json_encode([
        'success' => true,
        'blogs' => loadBlogs()
    ]);
    exit;
}

if (!isAuthenticated($payload)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please log in to the CMS dashboard.']);
    exit;
}

if ($action === 'upload_image') {
    $fileName = preg_replace('/[^a-zA-Z0-9._-]/', '-', basename($payload['fileName'] ?? ('blog-' . time() . '.jpg')));
    $dataUrl = $payload['dataUrl'] ?? '';
    if (preg_match('/^data:image\/(\w+);base64,(.+)$/', $dataUrl, $matches)) {
        $imgBytes = base64_decode($matches[2]);
        $targetRel = 'assets/' . $fileName;
        file_put_contents(__DIR__ . '/' . $targetRel, $imgBytes);
        echo json_encode(['success' => true, 'path' => $targetRel]);
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid image data']);
    }
    exit;
}

if ($action === 'save') {
    $blogInput = $payload['blog'] ?? [];
    if (empty($blogInput['title'])) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Blog title is required.']);
        exit;
    }

    $blogs = loadBlogs();
    $slug = slugify($blogInput['slug'] ?? $blogInput['title']);
    $blogInput['slug'] = $slug;
    if (empty($blogInput['id'])) {
        $blogInput['id'] = 'blog-' . time();
    }
    if (empty($blogInput['publishDate'])) {
        $blogInput['publishDate'] = date('Y-m-d');
    }
    if (empty($blogInput['displayDate'])) {
        $blogInput['displayDate'] = date('F j, Y', strtotime($blogInput['publishDate']));
    }

    $found = false;
    foreach ($blogs as $i => $existing) {
        if (($existing['id'] ?? '') === $blogInput['id'] || ($existing['slug'] ?? '') === $slug) {
            $blogs[$i] = $blogInput;
            $found = true;
            break;
        }
    }
    if (!$found) {
        array_unshift($blogs, $blogInput);
    }

    saveBlogsData($blogs);
    rebuildAllStaticFiles($blogs);

    echo json_encode([
        'success' => true,
        'message' => 'Blog saved and static SEO files generated!',
        'blog' => $blogInput,
        'url' => $slug . '.html',
        'blogs' => $blogs
    ]);
    exit;
}

if ($action === 'delete') {
    $id = $payload['id'] ?? '';
    $blogs = loadBlogs();
    $deletedSlug = '';
    $filtered = [];
    foreach ($blogs as $b) {
        if (($b['id'] ?? '') === $id || ($b['slug'] ?? '') === $id) {
            $deletedSlug = $b['slug'] ?? '';
        } else {
            $filtered[] = $b;
        }
    }
    saveBlogsData($filtered);
    if ($deletedSlug && file_exists(__DIR__ . '/' . $deletedSlug . '.html')) {
        @unlink(__DIR__ . '/' . $deletedSlug . '.html');
    }
    rebuildAllStaticFiles($filtered);

    echo json_encode([
        'success' => true,
        'message' => 'Blog deleted and site rebuilt.',
        'blogs' => $filtered
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown CMS action']);
