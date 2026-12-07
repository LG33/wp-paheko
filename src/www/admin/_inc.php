<?php

namespace Paheko;

use Paheko\Users\Session;

require_once __DIR__ . '/../../include/init.php';

/**
 * @deprecated use $_POST[$key] ?? null instead
 */
function f($key)
{
	return \KD2\Form::get($key);
}

/**
 * @deprecated Use $_GET[$key] ?? null instead
 */
function qg($key)
{
	return isset($_GET[$key]) ? $_GET[$key] : null;
}

function redirectToWordPressLogin(): void
{
	if (!function_exists('wp_login_url') || !function_exists('home_url') || !function_exists('wp_redirect')) {
		return;
	}

	$redirect_to = \home_url(\wp_unslash($_SERVER['REQUEST_URI'] ?? '/'));
	\wp_redirect(\wp_login_url($redirect_to));
	exit;
}

$tpl = Template::getInstance();

$form = new Form;
$tpl->assign_by_ref('form', $form);

$session = Session::getInstance();
$config = Config::getInstance();

if (!defined('Paheko\LOGIN_PROCESS'))
{
	if (!$session->isLogged()) {
		redirectToWordPressLogin();

		if ($session->isOTPRequired()) {
			Utils::redirect(ADMIN_URL . 'login_otp.php');
		}
		else {
			Utils::redirect(ADMIN_URL . 'login.php');
		}
	}

	$user = $session->user();

	if (!$user) {
		throw new \LogicException('No user object in session!');
	}

	if ($user->isOTPRequired()
		&& !defined('Paheko\OTP_PROCESS')) {
		Utils::redirect(ADMIN_URL . 'me/security_otp.php');
	}

	$tpl->assign('current', '');

	$tpl->assign('plugins_menu', Extensions::listMenu($session));
}

// Make sure we allow frames to work
header('X-Frame-Options: SAMEORIGIN', true);
