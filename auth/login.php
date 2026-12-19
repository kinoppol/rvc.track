<?php
declare(strict_types=1);

/*
 * Alias of auth/start.php — RVC-ONE's Workspace tile (or an older “URL เริ่ม SSO ของแอป”)
 * may point at …/auth/login.php. Same behaviour: start SSO, or send to the login page
 * when SSO is off, or straight home when already signed in.
 */
require __DIR__ . '/start.php';
