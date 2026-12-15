<?php
declare(strict_types=1);
$root=dirname(__DIR__, 2); $config=is_file($root.'/config.php')?require $root.'/config.php':[];
if (!is_array($config)) $config=[];
require_once $root.'/core/BlueskyOAuthMetadata.php';
try {$meta=Tomos\BlueskyOAuthMetadata::membersClientMetadata($config);}
catch (Throwable $e) {http_response_code(503);header('Content-Type: application/json; charset=utf-8');echo '{"error":"metadata_unavailable"}';exit;}
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: public, max-age=300');header('X-Content-Type-Options: nosniff');
echo json_encode($meta,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
