<?php
require_once __DIR__.'/inc/auth.php';
if(isLoggedIn()) logActivity('logout','User signed out');
$_SESSION=[]; session_destroy();
header('Location: index.php'); exit;
