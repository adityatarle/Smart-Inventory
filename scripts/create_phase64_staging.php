<?php

$pdo = new PDO('mysql:host=127.0.0.1', 'root', '');
$pdo->exec('CREATE DATABASE IF NOT EXISTS smartstock_phase64_staging CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
echo "OK smartstock_phase64_staging\n";
