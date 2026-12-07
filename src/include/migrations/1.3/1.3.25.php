<?php

namespace Paheko;

use Paheko\Users\DynamicFields;
use Paheko\Users\Users;

$db->beginSchemaUpdate();

// Fix phone numbers stored in users table
$db->createFunction('normalize_phone_number', [Utils::class, 'normalizePhoneNumber']);

$df = DynamicFields::getInstance();
foreach ($df->fieldsByType('tel') as $field) {
	try {
		$db->exec(sprintf('UPDATE users SET %s = normalize_phone_number(%1$s) WHERE %1$s IS NOT NULL;', $db->quoteIdentifier($field->name)));
	}
	catch (\KD2\DB\DB_Exception $e) {
		// Ignore duplicate phone numbers when phone number is the login field
		if (false !== strpos($e->getMessage(), 'UNIQUE constraint failed')) {
			continue;
		}

		throw $e;
	}
}

$ok = false;

// Fix subscriptions created by POS plugin that didn't have an expiry date
if ($db->hasTable('plugin_pos_tabs_items')
	&& $db->test('plugins', 'name = \'caisse\' AND enabled = 1')) {
	$sql = 'SELECT sub.*, s.end_date, s.duration
		FROM services_users sub
		INNER JOIN services s ON sub.id_service = s.id
		INNER JOIN plugin_pos_tabs_items ti ON ti.id_subscription = sub.id
		WHERE sub.expiry_date IS NULL AND sub.date IS NOT NULL
			AND (s.end_date IS NOT NULL OR s.duration IS NOT NULL);';

	foreach ($db->iterate($sql) as $row) {
		if ($row->end_date) {
			$db->update('services_users', ['expiry_date' => $row->end_date], 'id = ' . $row->id);
		}
		else {
			$db->preparedQuery(sprintf('UPDATE services_users SET expiry_date = date(date, \'+%d days\') WHERE id = %d;', $row->duration, $row->id));
		}
	}
}

// Fix lines that were marked as deposited even though the matching deposit transaction was deleted
$db->exec('
	UPDATE acc_transactions_lines SET status = (status & ~4)
	WHERE status & 4 AND NOT (status & 8)
	AND id_transaction NOT IN (
		SELECT DISTINCT id
		FROM (SELECT l.id_transaction AS id
			FROM acc_transactions_links l
			INNER JOIN acc_transactions t ON t.id = l.id_transaction
			WHERE (t.status & 32)
			UNION ALL
			SELECT l.id_related AS id
			FROM acc_transactions_links l
			INNER JOIN acc_transactions t ON t.id = l.id_transaction
			WHERE (t.status & 32)
		)
	)
	AND id_transaction IN (SELECT id FROM acc_transactions WHERE date >= \'2026-09-01\');
');

// Fix users with no number
foreach ($db->iterate('SELECT id FROM users WHERE numero IS NULL OR numero = \'\';') as $row) {
	$db->preparedQuery('UPDATE users SET numero = ? WHERE id = ?;', Users::getNewNumber(), $row->id);
}

// Encrypt IP addresses
$db->createFunction('encrypt_ip', [Utils::class, 'getEncryptedIP']);
$db->exec('UPDATE logs SET ip_address = encrypt_ip(ip_address) WHERE ip_address IS NOT NULL;');

$db->commitSchemaUpdate();
