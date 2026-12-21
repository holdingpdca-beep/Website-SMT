<?php
/* SMT JEWELRY — Cek status login admin + beri token CSRF */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/bruteforce.php';
bf_guard(); // tolak IP terblokir di setiap request
$authed = session_active();
json_out(['authed' => $authed, 'csrf' => $authed ? csrf_token() : null]);
