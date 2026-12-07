<?php
namespace Paheko;

use Paheko\DB;
use Paheko\Users\Session;
use Paheko\Accounting\Charts;
use Paheko\Accounting\Transactions;
use Paheko\Accounting\Years;
use Paheko\Entities\Accounting\Account;
use Paheko\Entities\Accounting\Chart;
use KD2\Form;

require_once __DIR__ . '/../../_inc.php';

$session = Session::getInstance();
$session->requireAccess($session::SECTION_ACCOUNTING, $session::ACCESS_ADMIN);

// This form is only for noobs, people who know how to create an accounting chart
// will have to create their bank accounts manually
if (Charts::hasCustomCharts()) {
	Utils::redirect('!acc/years/new.php');
}

$csrf_key = 'first_setup';
$step = Form::getPostInt('step') ?? (Form::getQueryInt('step') ?? 1);
$back_url = '!acc/years/first_setup.php?step=' . ($step - 1);

$accounts = null;
$appropriation_account = null;
$selected_chart_code = null;
$year = Years::create();
$official_charts = Charts::OFFICIAL_CHARTS;

// Install and assign bundled chart
if ($chart_code = Form::getPostString('chart')) {
	$id_chart = Charts::getOrInstall($chart_code);
	$year->id_chart = $id_chart;
	$session->set('first_setup_id_chart', $id_chart);
}
// Assign already existing user-create chart
elseif ($id_chart = $session->get('first_setup_id_chart')) {
	$year->id_chart = (int) $id_chart;
	$selected_chart_code = $year->chart()->country_code();
}

// Find appropriation account
if ($year->id_chart) {
	$appropriation_account = $year->chart()->accounts()->getSingleAccountForType(Account::TYPE_APPROPRIATION_RESULT);
}

// Save accounts
$form->runIf(Form::getPostInt('step') === 4, function () use ($session) {
	$accounts = Form::getPostArray('accounts');
	$accounts = Utils::array_transpose($accounts);
	$session->set('first_setup_accounts', $accounts);
});

$accounts = $session->get('first_setup_accounts');

// Save year dates
if (($start = Form::getPostString('start_date'))
	&& ($end = Form::getPostString('end_date'))) {
	$session->set('first_setup_start_date', $start);
	$session->set('first_setup_end_date', $end);
}

if ($start_date = $session->get('first_setup_start_date')) {
	$year->importForm([
		'start_date' => $start_date,
		'end_date'   => $session->get('first_setup_end_date'),
	]);
}

$session->save();

$form->runIf('save', function () use ($year, $appropriation_account, $accounts, &$step, $session) {
	if (empty($year->id_chart)) {
		$step = 2;
		throw new UserException('Aucun plan comptable n\'a été sélectionné');
	}

	$db = DB::getInstance();

	$db->begin();

	$year->label = sprintf('Exercice %s', $year->label_years());
	$year->save();

	// Create bank accounts
	foreach ($accounts ?? [] as $row) {
		if (empty($row['label'])) {
			continue;
		}

		$account = new Account;
		$account->bookmark = true;
		$account->user = true;
		$account->id_chart = $year->id_chart;
		$account->type = $account::TYPE_BANK;
		$account->code = $account->getNumberBase() . $account->getNewNumberAvailable();
		$account->import(['label' => $row['label'] ?? '']);
		$account->save();

		if (trim($row['balance'] ?? '')) {
			$t = $account->createOpeningBalance($year, Utils::moneyToInteger($row['balance']));
			$t->id_creator = Session::getUserId();
			$t->save();
		}
	}

	// Result appropriation
	$result = abs(Utils::moneyToInteger(Form::getPostInt('result') ?? 0));

	if ($result && $appropriation_account) {
		$result = !Form::getPostBool('negative') ? $result : $result * -1;
		$t = $appropriation_account->createOpeningBalance($year, $result, 'Report du résultat de l\'exercice précédent');
		$t->id_creator = Session::getUserId();
		$t->save();
	}

	$db->commit();

	$session->set('first_setup_start_date', null);
	$session->set('first_setup_end_date', null);
	$session->set('first_setup_accounts', null);
	$session->set('first_setup_id_chart', null);
	$session->save();
}, $csrf_key, '!acc/years/?msg=WELCOME');


if ($step === 2) {
	$tpl->assign('countries', Chart::COUNTRY_LIST);
	$tpl->assign('charts_per_country', Charts::listByCountryFirstSetup());
}
elseif ($step === 3 && empty($accounts)) {
	$accounts = [['label' => 'Compte courant', 'balance' => 0]];
}

$tpl->assign('method', $step !== 4 ? 'get' : 'post');
$tpl->assign(compact('csrf_key', 'step', 'year', 'back_url', 'appropriation_account', 'accounts', 'official_charts', 'selected_chart_code'));

$tpl->display('acc/years/first_setup.tpl');
