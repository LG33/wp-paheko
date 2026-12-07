<!DOCTYPE html>
<html>
<head>
	<meta charset="utf-8" />
	<title>Déconnexion</title>
	{literal}
	<style type="text/css">
	body {
		background: #333;
		color: #fff;
	}
	div { visibility: hidden; }
	</style>
	{/literal}
</head>

<body>
<noscript>
	{literal}
	<style type="text/css">
	div { visibility: visible; }
	</style>
	{/literal}
</noscript>
<div>
	<h1>Cliquez ici pour vous déconnecter :</h1>
	<form method="post" action="">
		{csrf_field key=$csrf_key}
		<input type="submit" name="logout" value="Déconnexion" />
	</form>
</div>

<script type="text/javascript">
document.querySelector('input[name="logout"]').click();
</script>
</body>
</html>