{if $nav}
	<nav class="calendar-nav">
		{foreach from=$nav item="link"}
			{linkbutton label=$link.label shape=$link.shape href=$link.href class=$link.class title=$link.title}
		{/foreach}
	</nav>
{/if}

<table class="calendar weeks-{$calendar|count}">
	<thead>
		<tr>
			<th>Lundi</th>
			<th>Mardi</th>
			<th>Mercredi</th>
			<th>Jeudi</th>
			<th>Vendredi</th>
			<th>Samedi</th>
			<th>Dimanche</th>
		</tr>
	</thead>
	<tbody>
		{foreach from=$calendar item="week"}
			<tr>
				{foreach from=$week item="day"}
				<td class="{$day.class}" data-date="{$day.date|strftime:'%Y-%m-%d'}">
					<h3>
						{$day.date|strftime:'%d'}
						{if $day.observance}
							<small data-emoji="{$day.observance.emoji}">
								<span>
								{if $day.observance.url}
									{link href=$day.observance.url label=$day.observance.label}
								{else}
									{$day.observance.label}
								{/if}
								</span>
							</small>
						{/if}
					</h3>
					{if $day.text !== null}
						{$day.text|trim|escape|nl2br}
					{elseif $day.html}
						{$day.text|raw}
					{else}
						<ul>
							{if $day.holiday}
								<li class="holiday">{$day.holiday}</li>
							{/if}
							{if isset($day.events) && is_array($day.events)}
								{foreach from=$day.events item="event"}
								<li class="{$event.class}"{if $event.hue} style="--hue: {$event.hue}"{/if}>
									{if $event.start}<b>{$event.start}</b>{/if}
									{if $event.url}
										{link href=$event.url target=$event.target label=$event.title}
									{else}
										{$event.title}
									{/if}
									{if $event.end}<b>⇢ {$event.end}</b>{/if}
									{if $event.subtitle}<em>{$event.subtitle}</em>{/if}
								</li>
								{/foreach}
							{/if}
						</ul>
					{/if}
				</td>
				{/foreach}
			</tr>
		{/foreach}
	</tbody>
</table>

{if $css}
	<link rel="stylesheet" type="text/css" href="{$admin_uri}static/styles/calendar.css?{$version_hash}" />
{/if}