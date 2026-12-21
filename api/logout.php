<?php
/* SMT JEWELRY — Logout admin (wajib POST — L-7) */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/bruteforce.php';
bf_guard(); // tolak IP terblokir di setiap request
require_post();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
  $p = session_get_cookie_params();
  setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
json_out(['ok' => true]);
