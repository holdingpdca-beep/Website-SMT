<?php
/* SMT JEWELRY — Cek status login admin */
require_once __DIR__ . '/config.php';
json_out(['authed' => !empty($_SESSION['smt_admin'])]);
