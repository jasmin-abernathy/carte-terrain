<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/private/map_config.php';
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
echo 'window.CarteTerrainConfig = '.json_encode(terrain_config(),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_THROW_ON_ERROR).';';
