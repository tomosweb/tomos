<?php

declare(strict_types=1);

// Retired in v1.1.18. Kept as a tombstone for existing update installations.
http_response_code(404);
header('Cache-Control: no-store');
header('Content-Type: text/plain; charset=utf-8');
echo 'Not Found';
