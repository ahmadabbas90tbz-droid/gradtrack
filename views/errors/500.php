<?php
$status = 500;
$title = '500 Server Error';
$heading = 'Internal Server Error';
$message = $message ?? 'The server encountered an unexpected error. Please try again or contact the administrator.';
require __DIR__ . '/error.php';
