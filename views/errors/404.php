<?php
$status = 404;
$title = '404 Page Not Found';
$heading = 'Resource Not Found';
$message = $message ?? 'The page or file you requested could not be located on the server.';
require __DIR__ . '/error.php';
