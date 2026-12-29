<?php
$status = 403;
$title = '403 Forbidden';
$heading = 'Access Denied';
$message = $message ?? 'You do not have permission to access this academic resource.';
require __DIR__ . '/error.php';
