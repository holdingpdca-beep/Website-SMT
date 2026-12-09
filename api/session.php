<?php
/* SMT JEWELRY — Cek status login admin + beri token CSRF */
require_once __DIR__ . '/config.php';
$authed = session_active();
json_out(['authed' => $authed, 'csrf' => $authed ? csrf_token() : null]);
