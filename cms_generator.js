const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

const CMS_ADMIN_EMAIL = 'info@mlrinfra.com';
const CMS_ADMIN_PASS = 'mlrinfra@123';
const CMS_TOKEN_SECRET = 'mlr_cms_2026_secret_token_9490557886';

function getExpectedToken() {
  return crypto
    .createHash('sha256')
    .update(`${CMS_ADMIN_EMAIL}:${CMS_ADMIN_PASS}:${CMS_TOKEN_SECRET}`)
    .digest('hex');
}

function esc(str = '') {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function slugify(text = '') {
  const s = String(text)
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');
  return s || 'blog-post-' + Date.now();
}

function formatDisplayDate(isoDate) {
  try {
    const d = new Date(isoDate + 'T00:00:00');
    if (isNaN(d.getTime())) return isoDate;
    return d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
  } catch (_) {
    return isoDate;
  }
}

function generateArticleHtml(blog) {
  const slug = slugify(blog.slug || blog.title || 'blog-post');
  const title = blog.title || 'Untitled Article';
  const subtitle = blog.subtitle || blog.metaDescription || '';
  const metaTitle = blog.metaTitle || `${title} | MLR Infra`;
  const metaDesc = blog.metaDescription || subtitle;
  const canonicalUrl = `https://mlrinfra.com/${slug}/`;
  const categoryPill = blog.categoryPill || String(blog.category || 'CONSTRUCTION INSIGHTS').toUpperCase();
  const readTime = blog.readTime || '5 min read';
  const publishDate = blog.publishDate || new Date().toISOString().slice(0, 10);
  const displayDate = blog.displayDate || formatDisplayDate(publishDate);
  const authorName = blog.authorName || 'MLR INFRA';
  const authorRole = blog.authorRole || 'On-Site Concrete Manufacturing • India';
  const featuredImage = blog.featuredImage || 'assets/on-site-concrete-manufacturing.jpg';
  const featuredImageAlt = blog.featuredImageAlt || title;
  const featuredImageCaption = blog.featuredImageCaption || subtitle;
  const keywords = Array.isArray(blog.keywords) ? blog.keywords : [];
  const stats = Array.isArray(blog.stats) ? blog.stats : [];
  const introHtml = blog.introHtml || '';
  const sections = Array.isArray(blog.sections) ? blog.sections : [];
  const ctaTitle = blog.ctaTitle || 'Conclusion – Improve Construction Efficiency with MLR INFRA';
  const ctaHtml =
    blog.ctaHtml ||
    '<p><a href="index.html#contact">Contact Us</a> to discuss your project requirements and explore how MLR INFRA can support your construction operations.</p>';
  const faqs = Array.isArray(blog.faqs) ? blog.faqs : [];

  const articleSchema = {
    '@context': 'https://schema.org',
    '@type': 'Article',
    headline: title,
    description: metaDesc,
    keywords,
    author: { '@type': 'Organization', name: authorName },
    publisher: { '@type': 'Organization', name: authorName, url: 'https://mlrinfra.com/' },
    mainEntityOfPage: { '@type': 'WebPage', '@id': canonicalUrl },
    datePublished: publishDate,
    dateModified: publishDate
  };

  const faqEntities = faqs
    .filter(f => f && String(f.question || '').trim() !== '')
    .map(f => ({
      '@type': 'Question',
      name: String(f.question).trim(),
      acceptedAnswer: {
        '@type': 'Answer',
        text: String(f.answer || '').trim()
      }
    }));

  const faqSchemaBlock =
    faqEntities.length > 0
      ? `\n  <!-- FAQ Schema Code -->\n  <script type="application/ld+json">\n${JSON.stringify(
          {
            '@context': 'https://schema.org',
            '@type': 'FAQPage',
            mainEntity: faqEntities
          },
          null,
          2
        )}\n  </script>`
      : '';

  let statsHtml = '';
  const validStats = stats.filter(s => s && String(s.value || '').trim() !== '');
  if (validStats.length > 0) {
    statsHtml = `\n              <div class="blog-stats-grid" aria-label="Key Highlights">\n${validStats
      .map(
        s =>
          `                <div class="blog-stat-card">\n                  <div class="blog-stat-value">${esc(
            s.value
          )}</div>\n                  <div class="blog-stat-label">${esc(s.label || '')}</div>\n                </div>`
      )
      .join('\n')}\n              </div>`;
  }

  let sectionsHtml = '';
  let tocItemsHtml = `                  <li>
                    <a href="#introduction" class="blog-toc-link active">
                      <span class="toc-dot" aria-hidden="true"></span>
                      <span>Introduction</span>
                    </a>
                  </li>\n`;

  sections.forEach((sec, idx) => {
    const secHeading = String(sec.heading || '').trim();
    if (!secHeading) return;
    const secId = sec.id ? slugify(sec.id) : `section-${idx + 1}`;
    const secToc = String(sec.tocTitle || '').trim() || secHeading;
    const secBody = sec.bodyHtml || '';
    sectionsHtml += `\n            <!-- SECTION ${idx + 1} -->\n            <div id="${esc(
      secId
    )}" class="blog-section-anchor">\n              <h2>${esc(secHeading)}</h2>\n              ${secBody}\n            </div>\n`;
    tocItemsHtml += `                  <li>
                    <a href="#${esc(secId)}" class="blog-toc-link">
                      <span class="toc-dot" aria-hidden="true"></span>
                      <span>${esc(secToc)}</span>
                    </a>
                  </li>\n`;
  });

  tocItemsHtml += `                  <li>
                    <a href="#conclusion" class="blog-toc-link">
                      <span class="toc-dot" aria-hidden="true"></span>
                      <span>Conclusion</span>
                    </a>
                  </li>\n`;

  let faqSectionHtml = '';
  if (faqEntities.length > 0) {
    tocItemsHtml += `                  <li>
                    <a href="#blog-faq" class="blog-toc-link">
                      <span class="toc-dot" aria-hidden="true"></span>
                      <span>Frequently Asked Questions</span>
                    </a>
                  </li>\n`;
    const faqCards = faqEntities
      .map((fe, i) => {
        const num = i + 1;
        const isOpen = i === 0;
        return `                <div class="blog-faq-card">
                  <button class="faq-trigger" aria-expanded="${isOpen ? 'true' : 'false'}" aria-controls="blog-faq-ans-${num}" id="blog-faq-btn-${num}" type="button">
                    <span class="blog-faq-q">${esc(`${num}. ${fe.name}`)}</span>
                    <span class="blog-faq-chevron" aria-hidden="true">
                      <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="4 6 8 10 12 6"/>
                      </svg>
                    </span>
                  </button>
                  <div class="faq-panel${isOpen ? ' open' : ''}" id="blog-faq-ans-${num}" role="region" aria-labelledby="blog-faq-btn-${num}">
                    <div class="blog-faq-a">
                      <p>${esc(fe.acceptedAnswer.text)}</p>
                    </div>
                  </div>
                </div>`;
      })
      .join('\n');

    faqSectionHtml = `\n            <!-- FREQUENTLY ASKED QUESTIONS (FAQs) -->
            <div id="blog-faq" class="blog-faq-wrapper blog-section-anchor">
              <span class="blog-faq-eyebrow">COMMON QUESTIONS</span>
              <h2>Frequently Asked Questions (FAQs)</h2>
              <div class="blog-faq-list">
${faqCards}
              </div>
            </div>\n`;
  }

  const encodedTitle = encodeURIComponent(title);
  const encodedUrl = encodeURIComponent(canonicalUrl);
  const ogImage = featuredImage.startsWith('http')
    ? featuredImage
    : `https://mlrinfra.com/${featuredImage.replace(/^\/+/, '')}`;

  return `<!DOCTYPE html>
<html lang="en" class="is-loading">

<head>
  <meta name="google-site-verification" content="Per1ykr1Ec8-plLlOXUkdRUyiqHVOrGWuBBB0OksPsI" />
  <!-- Google Tag Manager -->
  <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
  new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
  j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
  'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
  })(window,document,'script','dataLayer','GTM-TPG2HS79');</script>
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
  <title>${esc(metaTitle)}</title>
  <meta name="description" content="${esc(metaDesc)}">
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="${esc(canonicalUrl)}" />
  <meta name="theme-color" content="#0056A7">
  <link rel="icon" type="image/svg+xml" href="assets/mlr-favicon.svg">
  <link rel="icon" type="image/png" href="assets/mlr-favicon.png">
  <link rel="shortcut icon" href="assets/mlr-favicon.png">
  <link rel="apple-touch-icon" href="assets/mlr-favicon.png">

  <!-- Open Graph -->
  <meta property="og:type" content="article">
  <meta property="og:title" content="${esc(metaTitle)}">
  <meta property="og:description" content="${esc(metaDesc)}">
  <meta property="og:url" content="${esc(canonicalUrl)}">
  <meta property="og:image" content="${esc(ogImage)}">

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
${JSON.stringify(articleSchema, null, 2)}
  </script>${faqSchemaBlock}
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
      var el = document.getElementById('mlr-preloader');
      var start = performance.now();
      var MIN_SHOW = 2600;
      var finished = false;
      function done() {
        if (finished) return;
        finished = true;
        var delay = Math.max(0, MIN_SHOW - (performance.now() - start));
        setTimeout(function () {
          if (el) el.classList.add('is-done');
          document.documentElement.classList.remove('is-loading');
          if (window.lenis) window.lenis.start();
        }, delay);
      }
      if (document.readyState === 'complete') done();
      else window.addEventListener('load', done);
      setTimeout(done, 3200);
      window.MLRPreloader = { done: done };
    })();
  </script>

  <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TPG2HS79"
  height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>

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
            <span class="breadcrumb-current" aria-current="page">${esc(title)}</span>
          </nav>

          <div class="blog-meta-top">
            <span class="blog-category-pill">
              <span class="pill-dot" aria-hidden="true"></span>
              ${esc(categoryPill)}
            </span>
            <span class="blog-read-time">
              <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                <circle cx="8" cy="8" r="6.2"/>
                <polyline points="8 4.5 8 8 10.5 9.5"/>
              </svg>
              ${esc(readTime)}
            </span>
          </div>

          <h1 class="blog-post-title">${esc(title)}</h1>
          <p class="blog-post-subtitle">${esc(subtitle)}</p>

          <div class="blog-author-bar">
            <div class="blog-author-left">
              <div class="blog-author-avatar">
                <img src="assets/mlr-logo.svg?v=4" alt="${esc(authorName)}" width="76" height="22">
              </div>
              <div class="blog-author-info">
                <div class="blog-author-name-row">
                  <span class="blog-author-name">${esc(authorName)}</span>
                  <span class="blog-verified-badge" title="Verified Manufacturer" aria-label="Verified Manufacturer">&#10003;</span>
                </div>
                <span class="blog-author-role">${esc(authorRole)}</span>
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
                ${esc(displayDate)}
              </span>

              <div class="blog-share-group" aria-label="Share this article">
                <a href="https://api.whatsapp.com/send?text=${encodedTitle}%20${encodedUrl}"
                  target="_blank" rel="noopener noreferrer" class="blog-share-btn" aria-label="Share on WhatsApp" title="Share on WhatsApp">
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                </a>
                <a href="https://www.linkedin.com/sharing/share-offsite/?url=${encodedUrl}"
                  target="_blank" rel="noopener noreferrer" class="blog-share-btn" aria-label="Share on LinkedIn" title="Share on LinkedIn">
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/></svg>
                </a>
                <a href="https://www.facebook.com/sharer/sharer.php?u=${encodedUrl}"
                  target="_blank" rel="noopener noreferrer" class="blog-share-btn" aria-label="Share on Facebook" title="Share on Facebook">
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>
                </a>
                <a href="https://twitter.com/intent/tweet?text=${encodedTitle}&url=${encodedUrl}"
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
        <div class="blog-featured-frame" data-skeleton="${esc(blog.category || 'MLR Infra')}">
          <img src="${esc(featuredImage)}"
            alt="${esc(featuredImageAlt)}"
            width="1200" height="640" loading="eager" fetchpriority="high" decoding="async">
          <div class="blog-featured-caption">
            <span>${esc(featuredImageCaption)}</span>
          </div>
        </div>
      </div>
    </section>

    <section class="blog-body-section">
      <div class="blog-article-container">
        <div class="blog-layout-grid">

          <article class="blog-article-content">
            <div id="introduction" class="blog-section-anchor">
              ${introHtml}${statsHtml}
            </div>
${sectionsHtml}
            <div id="conclusion" class="blog-cta-box blog-section-anchor">
              <div class="blog-cta-badge">&#128222; CONTACT US</div>
              <h2>${esc(ctaTitle)}</h2>
              ${ctaHtml}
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
${faqSectionHtml}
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
${tocItemsHtml}                </ul>
              </div>

              <div class="blog-showcase-card">
                <div class="blog-showcase-media">
                  <img src="${esc(featuredImage)}" alt="${esc(featuredImageAlt)}" width="400" height="240" loading="lazy">
                  <span class="blog-showcase-badge">${esc(String(blog.category || 'MLR INFRA SOLUTIONS').toUpperCase())}</span>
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

</html>`;
}

function rebuildAllStaticFiles(rootDir, blogs) {
  const published = blogs.filter(b => (b.status || 'published') === 'published');

  // 1. Write static article HTML files
  published.forEach(blog => {
    const slug = slugify(blog.slug || blog.title || 'blog-post');
    fs.writeFileSync(path.join(rootDir, `${slug}.html`), generateArticleHtml(blog), 'utf8');
  });

  // 2. Rebuild blog.html cards
  const cardsHtml = published
    .map((blog, idx) => {
      const slug = slugify(blog.slug || blog.title || 'blog-post');
      const title = esc(blog.title || 'Untitled');
      const cat = esc(String(blog.category || 'INSIGHTS').toUpperCase());
      const rt = esc(String(blog.readTime || '5 MIN READ').toUpperCase());
      const excerpt = esc(blog.excerpt || blog.metaDescription || '');
      const img = esc(blog.featuredImage || 'assets/on-site-concrete-manufacturing.jpg');
      const imgAlt = esc(blog.featuredImageAlt || blog.title || 'MLR Infra');
      const author = esc(blog.authorName || 'MLR INFRA');
      const date = esc(blog.displayDate || blog.publishDate || '');
      const loading = idx === 0 ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"';

      return `        <a href="${esc(slug)}.html" class="featured-article-card" aria-label="Read article: ${title}">
          <div class="featured-card-image" data-skeleton="${cat}">
            <img src="${img}"
              alt="${imgAlt}"
              width="720" height="480" ${loading} decoding="async">
          </div>
          <div class="featured-card-content">
            <div class="featured-card-category">
              <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="2" y="2" width="5" height="5"/>
                <rect x="9" y="2" width="5" height="5"/>
                <rect x="2" y="9" width="5" height="5"/>
                <rect x="9" y="9" width="5" height="5"/>
              </svg>
              <span>${cat} &bull; ${rt}</span>
            </div>
            <h2 class="featured-card-title">
              ${title}
            </h2>
            <p class="featured-card-excerpt">
              ${excerpt}
            </p>
            <div class="featured-card-footer">
              <div class="featured-card-author">
                <div class="featured-author-logo">
                  <img src="assets/mlr-logo.svg?v=4" alt="${author}" width="96" height="26">
                </div>
                <div class="featured-author-meta">
                  <span class="featured-author-name">${author}</span>
                  <span class="featured-author-date">${date}</span>
                </div>
              </div>
              <span class="featured-read-link">
                Read Full Article <span class="featured-read-arrow" aria-hidden="true">&rarr;</span>
              </span>
            </div>
          </div>
        </a>`;
    })
    .join('\n\n');

  const blogHubPath = path.join(rootDir, 'blog.html');
  if (fs.existsSync(blogHubPath)) {
    let hubContent = fs.readFileSync(blogHubPath, 'utf8');
    const newGridSection = `<section class="blog-grid-section">\n      <div class="blog-hub-container">\n${cardsHtml}\n      </div>\n    </section>`;
    hubContent = hubContent.replace(/<section class="blog-grid-section">[\s\S]*?<\/section>/, newGridSection);
    fs.writeFileSync(blogHubPath, hubContent, 'utf8');
  }

  // 3. Rebuild .htaccess
  let htaccess = `<IfModule mod_rewrite.c>\n  RewriteEngine On\n  RewriteBase /\n\n  # Blog & Admin routes\n  RewriteRule ^blog/?$ blog.html [L]\n  RewriteRule ^admin/?$ admin.html [L]\n`;
  published.forEach(blog => {
    const slug = slugify(blog.slug || blog.title || 'blog-post');
    htaccess += `  RewriteRule ^${slug}/?$ ${slug}.html [L]\n`;
  });
  htaccess += `\n  # Section SEO URL slugs -> index.html\n  RewriteRule ^on-site-concrete-manufacturing-services-in-india/?$ index.html [L]\n  RewriteRule ^construction-materials-and-services-in-hyderabad/?$ index.html [L]\n  RewriteRule ^construction-material-supply-projects-telangana/?$ index.html [L]\n  RewriteRule ^on-site-concrete-manufacturing-process/?$ index.html [L]\n  RewriteRule ^small-quantity-concrete-products-supply/?$ index.html [L]\n  RewriteRule ^contact-concrete-products-manufacturer-hyderabad/?$ index.html [L]\n</IfModule>`;
  fs.writeFileSync(path.join(rootDir, '.htaccess'), htaccess, 'utf8');

  // 4. Rebuild sitemap.xml
  const today = new Date().toISOString().slice(0, 10);
  const coreUrls = [
    { loc: 'https://mlrinfra.com/', priority: '1.0', freq: 'weekly' },
    { loc: 'https://mlrinfra.com/on-site-concrete-manufacturing-services-in-india', priority: '0.9', freq: 'monthly' },
    { loc: 'https://mlrinfra.com/construction-materials-and-services-in-hyderabad', priority: '0.9', freq: 'monthly' },
    { loc: 'https://mlrinfra.com/construction-material-supply-projects-telangana', priority: '0.8', freq: 'monthly' },
    { loc: 'https://mlrinfra.com/on-site-concrete-manufacturing-process', priority: '0.8', freq: 'monthly' },
    { loc: 'https://mlrinfra.com/small-quantity-concrete-products-supply', priority: '0.8', freq: 'monthly' },
    { loc: 'https://mlrinfra.com/contact-concrete-products-manufacturer-hyderabad', priority: '0.9', freq: 'monthly' },
    { loc: 'https://mlrinfra.com/blog.html', priority: '0.8', freq: 'weekly' }
  ];
  let sitemap = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n`;
  coreUrls.forEach(u => {
    sitemap += `  <url>\n    <loc>${u.loc}</loc>\n    <lastmod>${today}</lastmod>\n    <changefreq>${u.freq}</changefreq>\n    <priority>${u.priority}</priority>\n  </url>\n`;
  });
  published.forEach(blog => {
    const slug = slugify(blog.slug || blog.title || 'blog-post');
    const lastmod = blog.publishDate || today;
    sitemap += `  <url>\n    <loc>https://mlrinfra.com/${slug}/</loc>\n    <lastmod>${lastmod}</lastmod>\n    <changefreq>monthly</changefreq>\n    <priority>0.8</priority>\n  </url>\n`;
  });
  sitemap += `</urlset>`;
  fs.writeFileSync(path.join(rootDir, 'sitemap.xml'), sitemap, 'utf8');
}

module.exports = {
  CMS_ADMIN_EMAIL,
  CMS_ADMIN_PASS,
  getExpectedToken,
  slugify,
  formatDisplayDate,
  generateArticleHtml,
  rebuildAllStaticFiles
};
