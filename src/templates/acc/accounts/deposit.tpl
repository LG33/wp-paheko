{include file="_head.tpl" title="Dépôt en banque : %s — %s"|args:$account.code:$account.label current="acc/accounts"}

{include file="acc/_year_select.tpl"}

<form method="get" action="">
	<input type="hidden" name="id" value="{$account.id}" />
	<nav class="actions">
		<dl class="filter">
			<dt>Filtrer&nbsp;:</dt>
			{input type="checkbox" name="ignored" value=1 label="Lignes ignorées" default=$show_ignored onchange="this.form.submit();" present=false}

			{if $has_transactions_from_other_years}
				{input type="checkbox" name="all_years" value=1 label="Tous les exercices" default=$all_years onchange="this.form.submit();" present=false}
			{/if}
		</dl>
		<noscript><input type="submit" /></noscript>
	</nav>
</form>


{if $_GET.msg === 'IGNORED'}
<p class="confirm block">
	Les lignes ont bien été ignorées.
</p>
{/if}

{form_errors}

{if $missing_balance > 0}
<p class="alert block">
	Il existe une différence de {$missing_balance|raw|money_currency} entre la liste des écritures à déposer
	et le solde du compte.<br />
	Il y a peut-être des chèques de l'exercice précédent qui n'ont pas été déposés&nbsp;?
</p>
{/if}

{if !$journal->count()}
	<p class="alert block">Il n'y a aucune écriture qui nécessiterait un dépôt.
	</p>
{else}
	<p class="help">
		Cocher les cases correspondant aux montants à déposer.
	</p>

	<form method="post" action="" data-focus="1">
		{include file="common/dynamic_list_head.tpl" check=true list=$journal use_buttons=true}

		{foreach from=$journal->iterate() item="line"}
				<tr{if $line.ignored} class="disabled"{/if}>
					<td class="check">
						{input type="checkbox" name="deposit[%d]"|args:$line.id_line value="1" data-debit=$line.debit|abs data-credit=$line.credit default=$line.checked}
					</td>
					{if $journal->hasColumn('ignored')}
						<td class="icon">{if $line.ignored}{icon shape="eye-off" title="Cachée"}{/if}</td>
					{/if}
					<td class="num"><a href="{$admin_url}acc/transactions/details.php?id={$line.id}">{$line.id}</a></td>
					<td>{$line.date|date_short}</td>
					{if $journal->hasColumn('year_label')}
						<td>{$line.year_label}</td>
					{/if}
					<td>{$line.reference}</td>
					<td>{$line.line_reference}</td>
					<th scope="row">{$line.label}</th>
					<td class="money">{$line.debit|raw|money}</td>
					{if $journal->hasColumn('running_sum')}
						<td class="money">{if $line.running_sum > 0}-{/if}{$line.running_sum|abs|raw|money:false}</td>
					{/if}
					<td></td>
				</tr>
			{/foreach}
			</tbody>
		</table>

		<p class="help">
			<mark id="lines_count">0</mark> lignes sélectionnées<br />
			Total des montants : <mark id="lines_total">0</mark>
		</p>

		<p class="submit">
			{csrf_field key=$csrf_key}
			{button type="submit" name="create" label="Renseigner le dépôt" class="main" shape="right"}
			{button type="submit" class="minor" name="mark" label="Ignorer les lignes sélectionnées" shape="eye-off" value=1}
		</p>
	</form>
	{literal}
	<script type="text/javascript">
	function recalculateTotal() {
		var total = 0;
		var count = 0;

		$('tbody input[type=checkbox]:checked').forEach(e => {
			var v = e.getAttribute('data-debit') || e.getAttribute('data-credit');
			v = parseInt(v, 10);

			if (total < 0) {
				total = 0;
			}

			if (count < 0) {
				count = 0;
			}

			total += e.checked ? v : -v;
			count += e.checked ? 1 : -1;
		});

		$('#lines_total').innerText = g.formatMoney(total);
		$('#lines_count').innerText = count;
	}

	$('tbody input[type=checkbox]').forEach(e => {
		e.addEventListener('change', recalculateTotal);
	});

	$('#f_all').addEventListener('change', recalculateTotal);

	recalculateTotal();
	</script>
	{/literal}
{/if}

{include file="_foot.tpl"}