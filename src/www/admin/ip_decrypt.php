<?php

namespace Paheko;

require_once __DIR__ . '/_inc.php';

$ip = Utils::decryptIP($_GET['ip']);

header('Content-Type: application/json');
echo json_encode(compact('ip'));
