<?php
namespace Paheko;

use KD2\Form;

const LOGIN_PROCESS = true;
require_once __DIR__ . '/_inc.php';

$all = Form::getQueryBool('all') ?? false;

$csrf_key = 'logout';

$form->runIf(
	'logout',
	function () use ($session, $all) {
		$session->logout($all);

		if (function_exists('wp_logout')) {
			\wp_logout();
		}
	},
	$csrf_key,
	'!login.php?logout'
);

// Use a POST request so that an attacker cannot logout the user
$tpl->assign(compact('csrf_key'));
$tpl->display('logout.tpl');
