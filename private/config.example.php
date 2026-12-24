<?php
// Copy to config.php and replace both values with securely generated values.
return [
    'password_hash' => '', // password_hash($password, PASSWORD_DEFAULT)
    'secret' => '', // bin2hex(random_bytes(32))
];
