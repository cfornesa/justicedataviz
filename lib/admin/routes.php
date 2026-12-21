<?php
declare(strict_types=1);

function jdv_admin_routes(): array
{
    require_once __DIR__ . '/police.php';
    jdv_admin_police_routes();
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
