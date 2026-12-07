<?php

namespace Paheko;
use KD2\Test;

use Paheko\Entities\Users\User;
use Paheko\Users\Session;
use Paheko\Utils;

paheko_init();

$user = new User;
$user->import([
	'email' => 'test@example.org',
	'nom' => 'lol',
	'id_category' => 1,
]);

$pw = bin2hex(random_bytes(10));
$user->setNewPassword(['password' => $pw, 'password_confirmed' => $pw], false);
$user->save();

$session = Session::getInstance();
$session->login('test@example.org', $pw);

$str = sprintf('<a href="%s">test</a>', WWW_URL);
Test::strictlyEquals($str, PDF::appendCookieToURLs($str));

$str = sprintf('<img src="%s" />', WWW_URL);
$regexp = sprintf('!^<img src="%s\?[a-z]+=[\w-]+&amp;\w+=\w+" />$!', preg_quote(WWW_URL, '!'));
$str = PDF::appendCookieToURLs($str);
Test::assert(preg_match($regexp, $str), $str);

$str = sprintf('<link rel="stylesheet" href="%s" type="text/css" />', WWW_URL);
$regexp = sprintf('!^<link rel="stylesheet" href="%s\?[a-z]+=.*?" type="text/css" />$!', preg_quote(WWW_URL, '!'));
$str = PDF::appendCookieToURLs($str);
Test::assert(preg_match($regexp, $str), $str);
