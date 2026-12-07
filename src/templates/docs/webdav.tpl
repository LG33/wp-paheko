{include file="_head.tpl" title="Accéder aux documents avec une application" current="docs"}

<div class="help block">
	<h3>NextCloud</h3>
	<p>
		NextCloud permet de synchroniser les fichiers de Paheko sur votre mobile, tablette ou ordinateur&nbsp;: même si la connexion internet ne fonctionne plus, vous avez toujours accès aux fichiers, le logiciel synchronisera les changements plus tard. C'est équivalent à Dropbox, Google Drive, ou OneDrive.
	</p>
	<p>
		Indiquez cette adresse au lancement de l'application&nbsp;:<br />
		{copy_button label=$www_url}
	</p>
	<p>
		{linkbutton shape="download" label="Téléchargement des applications NextCloud Files" target="_blank" href="https://nextcloud.com/fr/installer/"}
	</p>
</div>

<div class="help block">
	<h3>OpenCloud ou ownCloud</h3>
	{if $logged_user.otp_secret}
		<p class="alert block">
			Vous avez activé la double authentification, vous devez donc utiliser un mot de passe spécifique pour ces applications.<br />
			{linkbutton href="!me/security_apps.php" label="Gérer les mots de passe pour applications" shape="menu" target="_blank"}
		</p>
	{/if}
	<p>
		Ces applications permettent de synchroniser les fichiers de Paheko sur votre mobile, tablette ou ordinateur&nbsp;: même si la connexion internet ne fonctionne plus, vous avez toujours accès aux fichiers, le logiciel synchronisera les changements plus tard. C'est équivalent à Dropbox, Google Drive, ou OneDrive.
	</p>
	<p>
		Indiquez cette adresse au lancement de l'application&nbsp;:<br />
		{copy_button label=$www_url}
	</p>
	<p>
	{if $logged_user.otp_secret}
		Utilisez votre identifiant habituel et un mot de passe d'application.
	{else}
		Utilisez votre identifiant et mot de passe habituels pour vous connecter.
	{/if}
	</p>
	<p>
		{linkbutton shape="download" label="Téléchargement des applications ownCloud" target="_blank" href="https://owncloud.com/mobile-apps/"}<br />
		{linkbutton shape="download" label="Téléchargement des applications OpenCloud" target="_blank" href="https://opencloud.eu/en/product/download-apps"}
	</p>
</div>


<div class="help block">
	<h3>Autre application WebDAV</h3>
	{if $logged_user.otp_secret}
		<p class="alert block">
			Vous avez activé la double authentification, vous devez donc utiliser un mot de passe spécifique pour ces applications.<br />
			{linkbutton href="!me/security_apps.php" label="Gérer les mots de passe pour applications" shape="menu" target="_blank"}
		</p>
	{/if}
	<p>
		Le protocole WebDAV vous permet d'accéder aux fichiers directement depuis un ordinateur ou un smartphone, simplement comme s'ils étaient sur une clé USB branchée à l'ordinateur (partage distant).
	</p>
	<p>
		Vous aurez besoin d'indiquer l'adresse suivante dans votre application WebDAV&nbsp;:<br />
		{copy_button label=$dir->webdav_root_url()}
	</p>
	<p>
	{if $logged_user.otp_secret}
		Utilisez votre identifiant habituel et un mot de passe d'application.
	{else}
		Utilisez votre identifiant et mot de passe habituels pour vous connecter.
	{/if}
	</p>
	<p>
		{linkbutton shape="help" href=HELP_PATTERN_URL|args:"webdav" label="Aide détaillée sur la mise en place d'une application WebDAV" target="_blank"}
	</p>
</div>

{include file="_foot.tpl"}