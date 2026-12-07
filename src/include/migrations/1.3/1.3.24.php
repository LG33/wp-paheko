<?php

namespace Paheko;

use Paheko\Users\DynamicFields;

$db->beginSchemaUpdate();

$db->import(__DIR__ . '/1.3.24.sql');

// Add new has_password column
DynamicFields::getInstance()->rebuild();

$db->exec('UPDATE users SET has_password = (password IS NOT NULL);');

$db->commitSchemaUpdate();
