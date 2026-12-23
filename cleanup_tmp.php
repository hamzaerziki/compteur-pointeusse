<?php
require "/app/app/common.php";
db_exec("DELETE FROM users WHERE username='__tmp_check__'");
db_exec("DELETE FROM login_attempts WHERE attempt_key LIKE '%'");
echo "users=" . db_one("SELECT count(*) as n FROM users")['n'] . "\n";
