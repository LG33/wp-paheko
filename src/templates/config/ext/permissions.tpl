{include file="_head.tpl" title="%s — Permissions"|args:$ext.label current="config"}

{include file="config/_menu.tpl" current="ext"}
{include file="./_nav.tpl" current="permissions" ext=$ext}

{if !$ext.ini.allow_user_restrict || !$ext.restrict_section || !$ext.restrict_level}
	<p class="block error">Cette extension ne permet pas de modifier les permissions d'accès.</p>
{else}
	<form method="post" action="">
		<fieldset>
			<legend>Qui peut accéder à cette extension ?</legend>
			<dl>
				{input type="select_groups" name="restrict" default=$current_permission label="Qui peut accéder à cette extension ?" required=true options=$restrict_options}
			</dl>
		</fieldset>
		<p class="submit">
			{csrf_field key=$csrf_key}
			{button type="submit" class="main" label="Enregistrer" name="save" shape="right"}
		</p>
	</form>
{/if}

{include file="_foot.tpl"}