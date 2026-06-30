<?php
require_once __DIR__ . '/config.php';
unset($_SESSION['admin_logged'], $_SESSION['admin_username']);
session_destroy();
redirect('admin/admin_login');
