<?php
declare(strict_types=1);

/**
 * Shared page shell for Justice Data Viz (Slice 0 fit test).
 * Reads one exhibit row by slug via prepared statement and prints:
 *   - metadata fields escaped on output
 *   - css in <head>, html in <body>, js at the end of <body> as stored
 */

function jdv_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jdv_safe_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $url) === 1 || str_starts_with($url, '/')) {
        return $url;
    }
    return '';
}

function jdv_load_db_helper(): void
{
    $candidates = [
        dirname(__DIR__) . '/lib/db.php',
        dirname(__DIR__, 2) . '/jdv-test/lib/db.php',
        dirname(__DIR__, 3) . '/jdv-test/lib/db.php',
        dirname(__DIR__, 4) . '/jdv-test/lib/db.php',
    ];
    $home = $_SERVER['HOME'] ?? getenv('HOME') ?: '';
    if (is_string($home) && $home !== '') {
        $candidates[] = rtrim($home, '/') . '/jdv-test/lib/db.php';
    }

    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            require_once $path;
            return;
        }
    }

    throw new RuntimeException('Database helper not found.');
}

function jdv_render_404(string $message = 'Exhibit not found.'): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    $msg = jdv_escape($message);
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>404 — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css">
</head>
<body>
  <main class="simple-page">
    <div class="simple-card">
      <h1>404 — Not Found</h1>
      <p>{$msg}</p>
      <p><a href="/">Back to fit test home</a></p>
    </div>
  </main>
</body>
</html>
HTML;
    exit;
}

function jdv_render_home(): void
{
    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Justice Data Viz — Slice 0 Fit Test</title>
  <link rel="stylesheet" href="/assets/shell.css">
</head>
<body>
  <main class="simple-page">
    <div class="simple-card">
      <h1>Justice Data Viz — Fit Test</h1>
      <p>Slice 0 Hostinger architecture test path. This subdomain is separate from the live site.</p>
      <div class="simple-links">
        <a href="/police-murders">Open Police Murders Exhibit</a>
        <a href="/police-murders/embed">Open Embed Route</a>
      </div>
    </div>
  </main>
</body>
</html>
HTML;
    exit;
}

function jdv_format_updated_at(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return 'Unknown';
    }
    try {
        $dt = new DateTimeImmutable($raw, new DateTimeZone('UTC'));
        return $dt->format('Y-m-d H:i') . ' UTC';
    } catch (Throwable) {
        return $raw;
    }
}

// Resolve route from query string or REQUEST_URI
$slug = '';
$isEmbed = false;
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestPath = is_string($requestPath) ? trim($requestPath, '/') : '';

if (isset($_GET['slug']) && is_string($_GET['slug']) && $_GET['slug'] !== '') {
    $slug = trim($_GET['slug']);
    $isEmbed = isset($_GET['embed']) && ($_GET['embed'] === '1' || strtolower((string) $_GET['embed']) === 'true');
} elseif ($requestPath === '' || $requestPath === 'index.php') {
    jdv_render_home();
} else {
    $parts = explode('/', $requestPath);
    if (count($parts) === 1) {
        $slug = $parts[0];
    } elseif (count($parts) === 2 && $parts[1] === 'embed') {
        $slug = $parts[0];
        $isEmbed = true;
    } else {
        jdv_render_404('Page not found.');
    }
}

if (preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
    jdv_render_404('Exhibit not found.');
}

try {
    jdv_load_db_helper();
    $pdo = jdv_get_pdo();
    $stmt = $pdo->prepare(
        'SELECT id, slug, title, description, html, css, js, source_name, source_url, credit_line, data_path, updated_at, published, sort_order, embed_theme_default
         FROM exhibits
         WHERE slug = :slug AND published = 1
         LIMIT 1'
    );
    $stmt->execute([':slug' => $slug]);
    $exhibit = $stmt->fetch();
} catch (Throwable) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Error</title></head><body><h1>500 — Server Error</h1><p>Unable to load exhibit right now.</p></body></html>';
    exit;
}

if (!is_array($exhibit)) {
    jdv_render_404('No published exhibit matches "' . $slug . '".');
}

// Theme selection (dark default or row default; allow explicit light/dark override on query string)
$themeDefault = strtolower((string) ($exhibit['embed_theme_default'] ?? 'dark'));
if (!in_array($themeDefault, ['dark', 'light'], true)) {
    $themeDefault = 'dark';
}
$theme = $themeDefault;
if (isset($_GET['theme']) && is_string($_GET['theme'])) {
    $requestedTheme = strtolower(trim($_GET['theme']));
    if (in_array($requestedTheme, ['dark', 'light'], true)) {
        $theme = $requestedTheme;
    }
}

$titleEsc = jdv_escape((string) $exhibit['title']);
$descEsc = jdv_escape((string) $exhibit['description']);
$slugEsc = jdv_escape((string) $exhibit['slug']);
$sourceNameEsc = jdv_escape((string) $exhibit['source_name']);
$sourceUrlSafe = jdv_safe_url((string) $exhibit['source_url']);
$sourceUrlEsc = jdv_escape($sourceUrlSafe);
$creditLineEsc = jdv_escape((string) $exhibit['credit_line']);
$dataPathSafe = jdv_safe_url((string) $exhibit['data_path']);
$dataPathEsc = jdv_escape($dataPathSafe);
$updatedRaw = (string) $exhibit['updated_at'];
$updatedIsoEsc = jdv_escape($updatedRaw);
$updatedLabelEsc = jdv_escape(jdv_format_updated_at($updatedRaw));

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'test.justicedataviz.com';
$hostClean = preg_replace('/[^a-zA-Z0-9.:-]/', '', $host) ?: 'test.justicedataviz.com';
$fullExhibitUrl = $scheme . '://' . $hostClean . '/' . rawurlencode((string) $exhibit['slug']);
$fullExhibitUrlEsc = jdv_escape($fullExhibitUrl);
$embedRouteUrlEsc = jdv_escape('/' . rawurlencode((string) $exhibit['slug']) . '/embed');

$exhibitCss = (string) $exhibit['css'];
$exhibitHtml = (string) $exhibit['html'];
$exhibitJs = (string) $exhibit['js'];

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="en" data-theme="<?= jdv_escape($theme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $titleEsc ?> — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css">
  <style>
<?= $exhibitCss ?>

  </style>
</head>
<body class="<?= $isEmbed ? 'is-embed' : 'is-full' ?>">
<?php if (!$isEmbed): ?>
  <header class="site-header">
    <a class="site-brand" href="/">Justice Data Viz</a>
    <nav class="site-nav" aria-label="Primary">
      <a href="<?= $embedRouteUrlEsc ?>">Embed view</a>
      <?php if ($sourceUrlEsc !== ''): ?>
        <a href="<?= $sourceUrlEsc ?>" target="_blank" rel="noopener noreferrer">Source: <?= $sourceNameEsc ?></a>
      <?php endif; ?>
    </nav>
  </header>

  <section class="exhibit-intro" aria-label="Exhibit overview">
    <h1 class="exhibit-title"><?= $titleEsc ?></h1>
    <p class="exhibit-description"><?= $descEsc ?></p>
    <div class="exhibit-meta">
      <span><?= $creditLineEsc ?></span>
      <span>Updated: <time id="exhibit-updated-at" datetime="<?= $updatedIsoEsc ?>"><?= $updatedLabelEsc ?></time></span>
      <span>Slice 0 fit test (test path)</span>
    </div>
  </section>
<?php endif; ?>

  <main
    id="exhibit-root"
    class="exhibit-root"
    data-slug="<?= $slugEsc ?>"
    data-data-path="<?= $dataPathEsc ?>"
    data-embed="<?= $isEmbed ? '1' : '0' ?>"
  >
<?= $exhibitHtml ?>

  </main>

<?php if ($isEmbed): ?>
  <footer class="embed-footer" aria-label="Exhibit attribution">
    <div class="embed-footer-main">
      <span class="embed-footer-title"><?= $titleEsc ?></span>
      <span class="embed-footer-credit">
        <?php if ($sourceUrlEsc !== ''): ?>
          <a href="<?= $sourceUrlEsc ?>" target="_blank" rel="noopener noreferrer"><?= $creditLineEsc ?></a>
        <?php else: ?>
          <?= $creditLineEsc ?>
        <?php endif; ?>
      </span>
      <span class="embed-footer-updated">Updated: <time id="exhibit-updated-at" datetime="<?= $updatedIsoEsc ?>"><?= $updatedLabelEsc ?></time></span>
    </div>
    <a class="embed-footer-link" href="<?= $fullExhibitUrlEsc ?>" target="_blank" rel="noopener noreferrer">View full exhibit &#8599;</a>
  </footer>
<?php else: ?>
  <footer class="site-footer">
    <span>Justice Data Viz — Slice 0 Hostinger Fit Test. Source holds no date of birth; plaques display age only.</span>
  </footer>
<?php endif; ?>

  <script type="module">
<?= $exhibitJs ?>

  </script>
</body>
</html>
