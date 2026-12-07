<?php
namespace Paheko;

use Paheko\Accounting\Reports;
use Paheko\Accounting\Transactions;
use Paheko\Accounting\Years;

use KD2\Form;

require_once __DIR__ . '/../../_inc.php';

$session->requireAccess($session::SECTION_ACCOUNTING, $session::ACCESS_READ);

$id = Form::getQueryInt('id');

if (!$id) {
	throw new UserException('Missing parameter in URL');
}

$user = Form::getQueryInt('user');
$self_url = sprintf('!acc/transactions/service_user.php?id=%d&user=%d', $id, $user);
$csrf_key = 'su_' . $id;

$form->runIf('unlink', function () use ($id, $session) {
	$session->requireAccess($session::SECTION_ACCOUNTING, $session::ACCESS_WRITE);
	$id_transaction = Form::getPostInt('unlink') ?? 0;
	$t = Transactions::get($id_transaction);
	$t->deleteSubscriptionLink($id);
}, $csrf_key, $self_url);

$criterias = ['subscription' => $id];
$actions = '<button type="submit" name="unlink" value="%d">Dé-lier cette écriture</button>';

$tpl->assign('balance', Reports::getAccountsBalances($criterias));
$tpl->assign('journal', Reports::getJournal($criterias));
$tpl->assign('user_id', $user);
$tpl->assign('service_user_id', $id);
$tpl->assign(compact('actions', 'csrf_key'));

$tpl->display('acc/transactions/service_user.tpl');
