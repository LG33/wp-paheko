	<dt>Activités et cotisations</dt>
	{if !$services}
	<dd>
		Ce membre n'est actuellement inscrit à aucune activité ou cotisation.
	</dd>
	{else}
	<dd>
		<table class="list auto unobtrusive">
		{foreach from=$services item="service"}
		<tr{if $service.archived || (($service.end_date || $service.duration) && $service.status === -1)} class="disabled"{/if}>
			<td>
				{display_subscription_status subscription=$service}
			</td>
			<td>
				<strong>{$service.label}</strong>
				{if !$service.paid}
					{tag status="red" label="À payer !" small=true}
				{/if}
				{if !$service.archived && ($service.end_date || $service.duration) && $service.expiry_date}
					{if $service.status === -1}
						— terminée depuis {$service.expiry_date|relative_date_count}
					{elseif $service.status === 1}
						— jusqu'au {$service.expiry_date|date_short}
					{/if}
				{/if}
			</td>
		</tr>
		{/foreach}
		</table>
	{/if}
	{if $session->canAccess($session::SECTION_USERS, $session::ACCESS_WRITE) && $user && $user->isHidden()}
		<dd class="help">
			Ce membre est dans une catégorie cachée, il n'est plus possible de l'inscrire à une activité.
		</dd>
	{/if}
