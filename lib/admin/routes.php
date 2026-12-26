<?php
declare(strict_types=1);

function jdv_admin_routes(): array
{
    require_once __DIR__ . '/police.php';
    jdv_admin_police_routes();
    jdv_admin_refresh_routes();
    jdv_admin_edit_routes();
    // Handle the authenticated cards view before the shell rejects query strings.
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $path = explode('?', $uri, 2)[0];
    if (PHP_SAPI !== 'cli' && $path === '/owner-admin/' &&
        ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && $_GET === ['v'=>'cards']) {
        try {
            $config = jdv_admin_config();
            jdv_admin_session($config);
            if ((isset($_COOKIE['jdv_admin']) && $_COOKIE['jdv_admin'] !== session_id()) ||
                !jdv_admin_session_valid(jdv_admin_now($config))) {
                jdv_admin_not_found($path);
                exit;
            }
            $_SESSION['last'] = jdv_admin_now($config);
            require_once __DIR__ . '/cards.php';
            jdv_admin_cards_page($config, jdv_get_pdo(), jdv_admin_now($config));
        } catch (Throwable) {
            http_response_code(500);
            echo 'Unable to load admin right now.';
        }
        exit;
    }
    // The shell rejects query strings. Handle the read-only log here.
    if (PHP_SAPI !== 'cli' && $path === '/owner-admin/' &&
        ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['v'] ?? '') === 'log' &&
        count(array_diff(array_keys($_GET), ['v', 'page'])) === 0) {
        try {
            $config = jdv_admin_config();
            jdv_admin_session($config);
            if ((isset($_COOKIE['jdv_admin']) && $_COOKIE['jdv_admin'] !== session_id()) ||
                !jdv_admin_session_valid(jdv_admin_now($config))) {
                jdv_admin_not_found($path);
                exit;
            }
            $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
            if ($page === false) {
                jdv_admin_not_found($path);
                exit;
            }
            $_SESSION['last'] = jdv_admin_now($config);
            jdv_admin_log_page(jdv_admin_actions_page(jdv_get_pdo(), $page), $page);
        } catch (Throwable) {
            http_response_code(500);
            echo 'Unable to load admin right now.';
        }
        exit;
    }
    return [
        ['name' => 'login', 'path' => '/owner-admin/', 'method' => 'GET', 'auth' => false, 'handler' => 'jdv_admin_login_form'],
        ['name' => 'login', 'path' => '/owner-admin/', 'method' => 'POST', 'auth' => false, 'handler' => 'jdv_admin_login'],
        ['name' => 'shell', 'path' => '/owner-admin/', 'method' => 'GET', 'auth' => true, 'handler' => 'jdv_admin_shell'],
        ['name' => 'log', 'path' => '/owner-admin/?v=log', 'method' => 'GET', 'auth' => true, 'handler' => 'jdv_admin_log_page'],
        ['name' => 'logout', 'path' => '/owner-admin/', 'method' => 'POST', 'auth' => true, 'handler' => 'jdv_admin_logout'],
    ];
}

/** Refresh requests and job views have their own authenticated query routes. */
function jdv_admin_refresh_routes(): void
{
    $path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $post = $method === 'POST' && ($_POST['action'] ?? '') === 'refresh';
    $view = $method === 'GET' && ($_GET['v'] ?? '') === 'job';
    if (PHP_SAPI === 'cli' || $path !== '/owner-admin/' || (!$post && !$view)) return;
    try {
        $config = jdv_admin_config();
        jdv_admin_session($config);
        if (!isset($_COOKIE['jdv_admin']) || $_COOKIE['jdv_admin'] !== session_id() ||
            !jdv_admin_session_valid(jdv_admin_now($config))) {
            jdv_admin_not_found($path);
            exit;
        }
        $_SESSION['last'] = jdv_admin_now($config);
        require_once __DIR__ . '/runner.php';
        if ($post) {
            $slug = $_POST['slug'] ?? '';
            if (str_contains($_SERVER['REQUEST_URI'] ?? '', '?') || !jdv_admin_post_valid() || !is_string($slug)) {
                jdv_admin_not_found($path);
                exit;
            }
            $result = jdv_admin_refresh_request(jdv_get_pdo(), $config, $slug,
                static fn(int $id) => jdv_admin_start_job($config, $id));
            $_SESSION['refresh_notice'] = $result['state'];
            header('Location: /owner-admin/?v=' . ($result['id'] === null ? 'cards' : 'job&id=' . $result['id']), true, 303);
        } else {
            $id = $_GET['id'] ?? null;
            if (count(array_diff(array_keys($_GET), ['v','id'])) || !is_string($id) ||
                !preg_match('/^[1-9][0-9]*$/D', $id) || filter_var($id, FILTER_VALIDATE_INT) === false ||
                !($job = jdv_admin_job(jdv_get_pdo(), (int)$id))) {
                jdv_admin_not_found($path);
                exit;
            }
            $body = '<h1>Refresh job</h1><p><a href="/owner-admin/?v=cards">Exhibit cards</a></p>'
                . '<p>' . jdv_admin_escape($job['slug']) . ' · ' . jdv_admin_escape($job['state']) . '</p>';
            if (in_array($job['state'], ['queued','running'], true))
                header('Refresh: 3');
            else
                $body .= '<p role="status">' . jdv_admin_escape($job['summary'] ?? 'Refresh failed') . '</p>';
            unset($_SESSION['refresh_notice']);
            jdv_admin_layout('Refresh job', $body);
        }
    } catch (Throwable) {
        http_response_code(500);
        echo 'Unable to load admin right now.';
    }
    exit;
}


/** Edit and history use the same owner session and CSRF checks as the admin shell. */
function jdv_admin_edit_routes(): void
{
    $path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $views = ['edit', 'history'];
    $actions = ['save_draft', 'publish', 'revert', 'discard_draft', 'publish_revision'];
    $view = $_GET['v'] ?? '';
    $action = $_POST['action'] ?? '';
    $get = $method === 'GET' && in_array($view, $views, true);
    $post = $method === 'POST' && in_array($action, $actions, true);
    if (PHP_SAPI === 'cli' || $path !== '/owner-admin/' || (!$get && !$post)) return;
    try {
        $config = jdv_admin_config();
        jdv_admin_session($config);
        // Expired and signed-out requests share the same 404. The editor retains its form until a successful response.
        if (!isset($_COOKIE['jdv_admin']) || $_COOKIE['jdv_admin'] !== session_id() ||
            !jdv_admin_session_valid(jdv_admin_now($config))) {
            jdv_admin_not_found($path);
            exit;
        }
        $_SESSION['last'] = jdv_admin_now($config);
        if ($post && (str_contains($_SERVER['REQUEST_URI'] ?? '', '?') || !jdv_admin_post_valid())) {
            jdv_admin_not_found($path);
            exit;
        }
        require_once __DIR__ . '/edit.php';
        $db = jdv_get_pdo();
        $slug = $post ? ($_POST['slug'] ?? '') : ($_GET['slug'] ?? '');
        if ($get && $view === 'edit' && $_GET === ['v'=>'edit']) {
            $body = '<h1>Edit exhibits</h1><p><a href="/owner-admin/">Admin home</a></p><ul>';
            foreach ($db->query('SELECT slug, title FROM exhibits ORDER BY sort_order, slug')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $body .= '<li><a href="?v=edit&amp;slug=' . rawurlencode($row['slug']) . '">'
                    . jdv_admin_escape($row['title']) . '</a></li>';
            }
            jdv_admin_layout('Edit exhibits', $body . '</ul>');
            exit;
        }
        if (!is_string($slug) || strlen($slug) > 100 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) ||
            ($get && count(array_diff(array_keys($_GET), ['v','slug'])))) {
            jdv_admin_not_found($path);
            exit;
        }
        if ($post) {
            jdv_admin_edit_post($db, $slug, $action);
        } else {
            $state = jdv_admin_edit_state($db, $slug);
            if ($view === 'history') jdv_admin_edit_history($db, $slug, $state);
            else jdv_admin_edit_form($slug, $state);
        }
    } catch (RuntimeException $e) {
        if ($e->getMessage() === 'Exhibit not found or not imported.' ||
            $e->getMessage() === 'Revision not found for exhibit.') {
            jdv_admin_not_found($path);
        } else {
            http_response_code(500);
            echo 'Unable to load admin right now.';
        }
    } catch (Throwable) {
        http_response_code(500);
        echo 'Unable to load admin right now.';
    }
    exit;
}
