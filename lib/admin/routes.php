<?php
declare(strict_types=1);

function jdv_admin_routes(): array
{
    return [
        ['name' => 'login', 'path' => '/owner-admin/', 'method' => 'GET', 'auth' => false, 'handler' => 'jdv_admin_login_form'],
        ['name' => 'login', 'path' => '/owner-admin/', 'method' => 'POST', 'auth' => false, 'handler' => 'jdv_admin_login'],
        ['name' => 'shell', 'path' => '/owner-admin/', 'method' => 'GET', 'auth' => true, 'handler' => 'jdv_admin_shell'],
        ['name' => 'logout', 'path' => '/owner-admin/', 'method' => 'POST', 'auth' => true, 'handler' => 'jdv_admin_logout'],
    ];
}
