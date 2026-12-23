<?php
declare(strict_types=1);

function jdv_admin_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jdv_admin_layout(string $title, string $body): void
{
    $title = jdv_admin_escape($title);
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$title} — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.5.0">
</head>
<body>
  <main class="simple-page"><div class="simple-card">{$body}</div></main>
</body>
</html>
HTML;
}

function jdv_admin_login_page(string $error): void
{
    $csrf = jdv_admin_escape(jdv_admin_csrf());
    $error = $error === '' ? '' : '<p role="alert">' . jdv_admin_escape($error) . '</p>';
    jdv_admin_layout('Owner sign in', <<<HTML
<h1>Owner sign in</h1>
{$error}
<form method="post" action="/owner-admin/">
  <input type="hidden" name="action" value="login">
  <input type="hidden" name="csrf" value="{$csrf}">
  <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
  <button type="submit">Sign in</button>
</form>
HTML);
}

function jdv_admin_shell_page(): void
{
    $csrf = jdv_admin_escape(jdv_admin_csrf());
    jdv_admin_layout('Signed in', <<<HTML
<h1>Signed in</h1>
<nav aria-label="Admin"><ul>
  <li><a href="/owner-admin/?v=cards">Exhibit cards</a></li>
  <li><a href="/owner-admin/?v=pending">Pending</a></li>
  <li><a href="/owner-admin/?v=edit">Edit exhibits</a></li>
  <li><a href="/owner-admin/?v=log">Actions log</a></li>
</ul></nav>
<form method="post" action="/owner-admin/">
  <input type="hidden" name="action" value="logout">
  <input type="hidden" name="csrf" value="{$csrf}">
  <button type="submit">Sign out</button>
</form>
HTML);
}

function jdv_admin_not_found(string $path): void
{
    http_response_code(404);
    $message = jdv_admin_escape('No published exhibit matches "' . trim($path, '/') . '".');
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>404 — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.5.0">
</head>
<body>
  <header class="site-header">
    <a class="site-brand" href="/">Justice Data Viz</a>
    <nav class="site-nav" aria-label="Primary">
      <a href="/">Home</a>
      <a href="/sources">Data and Sources</a>
    </nav>
  </header>
  <main class="simple-page">
    <div class="simple-card">
      <h1>404 — Not Found</h1>
      <p>{$message}</p>
      <div class="simple-links">
        <a href="/">Home</a>
        <a href="/sources">Data and Sources</a>
      </div>
    </div>
  </main>
  <footer class="site-footer">
    <div class="site-footer-inner">
      <span>Justice Data Viz — a Fornesus project</span>
      <a href="https://justicedataviz.com" rel="noopener noreferrer">justicedataviz.com</a>
    </div>
  </footer>
</body>
</html>
HTML;
}

function jdv_admin_log_page(array $rows, int $page): void
{
    $body = '<h1>Actions log</h1><p><a href="/owner-admin/">Admin home</a></p><ol>';
    foreach ($rows as $row) {
        $parts = [];
        foreach (['at', 'actor', 'action', 'slug', 'target', 'result', 'detail'] as $key) {
            if ($row[$key] !== null) $parts[] = jdv_admin_escape((string) $row[$key]);
        }
        $body .= '<li>' . implode(' · ', $parts) . '</li>';
    }
    $body .= '</ol><nav aria-label="Log pages">';
    if ($page > 1) $body .= '<a href="?v=log&amp;page=' . ($page - 1) . '">Previous</a> ';
    if (count($rows) === 50) $body .= '<a href="?v=log&amp;page=' . ($page + 1) . '">Next</a>';
    jdv_admin_layout('Actions log', $body . '</nav>');
}
