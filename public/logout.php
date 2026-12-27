<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/auth.php';
if (!is_post()) {
    redirect('/');
}
csrf_check();
logout_user();
redirect('/login.php?logged_out=1');