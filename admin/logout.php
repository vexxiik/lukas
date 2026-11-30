<?php
require_once __DIR__ . '/auth.php';
adminRequireCsrf(adminRequireSession());
setcookie('terra_admin', '', cookieOptions('/admin', time() - 3600));
header('Location: /admin/login.php', true, 303);
