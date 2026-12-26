<?php
declare(strict_types=1);

function jdv_admin_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jdv_admin_layout(string $title, string $body, bool $wrap = true): void
{
    $title = jdv_admin_escape($title);
    if ($wrap) $body = jdv_admin_card($body);
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$title} — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.6.0">
  <link rel="stylesheet" href="/assets/design/tokens.css?v=1.3.0">
  <link rel="stylesheet" href="/assets/design/admin.css?v=1.0.0">
</head>
<body>
  <main class="admin-shell">{$body}</main>
  <script>
    // A live region present at load is not announced. Re-insert its text once the page has settled.
    document.querySelectorAll('[role="status"]').forEach(function (el) {
      var html = el.innerHTML;
      el.textContent = '';
      setTimeout(function () { el.innerHTML = html; }, 200);
    });
  </script>
</body>
</html>
HTML;
}

/** Card shell. $body is trusted markup built by the caller. */
function jdv_admin_card(string $body): string
{
    return '<section class="admin-card">' . $body . '</section>';
}

/** The one button system: 'primary' or 'secondary'. $label and attribute values are escaped here. */
function jdv_admin_button(string $label, string $variant = 'secondary', array $attributes = []): string
{
    $html = '<button type="submit" class="admin-btn admin-btn-' . ($variant === 'primary' ? 'primary' : 'secondary') . '"';
    foreach ($attributes as $name => $value) $html .= ' ' . $name . '="' . jdv_admin_escape((string)$value) . '"';
    return $html . '>' . jdv_admin_escape($label) . '</button>';
}

/** A word with a shaped mark. Never a control. */
function jdv_admin_status_word(string $word): string
{
    return '<span class="admin-status admin-status-' . jdv_admin_escape(strtolower($word)) . '">'
        . '<span class="admin-status-mark" aria-hidden="true"></span>' . jdv_admin_escape($word) . '</span>';
}

/** @param array<int, array{0: string, 1: string|int}> $pairs Term and value, in order. */
function jdv_admin_summary(array $pairs): string
{
    $html = '<dl class="admin-summary">';
    foreach ($pairs as [$term, $value])
        $html .= '<dt>' . jdv_admin_escape($term) . '</dt><dd>' . jdv_admin_escape((string)$value) . '</dd>';
    return $html . '</dl>';
}

/** Native disclosure. $body is trusted markup; a variant makes the summary look like a button. */
function jdv_admin_disclosure(string $label, string $body, ?string $variant = null, ?string $name = null): string
{
    $class = $variant === null ? '' : ' class="admin-btn admin-btn-' . ($variant === 'primary' ? 'primary' : 'secondary') . '"';
    $aria = $name === null ? '' : ' aria-label="' . jdv_admin_escape($name) . '"';
    return '<details class="admin-disclosure"><summary' . $class . $aria . '>' . jdv_admin_escape($label)
        . '</summary>' . $body . '</details>';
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
  <button type="submit" class="admin-btn admin-btn-primary">Sign in</button>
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
  <link rel="stylesheet" href="/assets/shell.css?v=1.6.0">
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
