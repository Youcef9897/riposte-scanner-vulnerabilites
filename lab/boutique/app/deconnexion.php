<?php
require __DIR__ . '/inc/db.php';
$_SESSION = [];
setcookie('role', '', ['expires' => 1, 'path' => '/']);
session_destroy();
header('Location: index.php');
