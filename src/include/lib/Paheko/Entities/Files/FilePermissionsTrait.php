<?php

namespace Paheko\Entities\Files;

use Paheko\Config;
use Paheko\Users\Session;
use Paheko\Template;
use Paheko\UserException;
use Paheko\Web\Web;
use Paheko\Entities\Web\Page;

trait FilePermissionsTrait
{
	protected bool $_is_public;
	protected int $_page_status;

	public function validateCanRead(?Session $session = null): void
	{
		if (!$this->canRead($session)) {
			header('HTTP/1.1 403 Forbidden', true, 403);
			throw new UserException('Vous n\'avez pas accès à ce fichier.', 403);
		}
	}

	public function isPublic(?Session $session = null): bool
	{
		if (isset($this->_is_public)) {
			return $this->_is_public;
		}

		$context = $this->context();

		// Some config files are public
		if ($context === self::CONTEXT_CONFIG) {
			$file = array_search($this->path, Config::FILES);

			$this->_is_public = $file && in_array($file, Config::FILES_PUBLIC, true);
		}
		// Files served by website are always public, unless they're private or draft
		elseif ($context === self::CONTEXT_WEB) {
			$uri = basename($this->parent);
			$this->_page_status ??= Web::getStatusByURI($uri);
			$this->_is_public = ($this->_page_status === Page::STATUS_ONLINE);
		}
		else {
			$this->_is_public = false;
		}

		return $this->_is_public;
	}

	public function canRead(?Session $session = null): bool
	{

		$session ??= Session::getInstance();

		// Some web attachments and config files are always public
		if ($this->isPublic($session)) {
			return true;
		}

		// Check for private web pages that we are logged-in
		// _page_status should be filled by isPublic if this file is linked to a web page
		if (isset($this->_page_status)
			&& $this->_page_status === Page::STATUS_PRIVATE)
		{
			return $session->isLogged();
		}

		return $session->checkFilePermission($this->path, 'read');
	}

	public function canShare(?Session $session = null): bool
	{
		if ($this->isDir()) {
			return false; // TODO: allow to share folders
		}

		$session ??= Session::getInstance();

		if (!$session->isLogged()) {
			return false;
		}

		return $session->checkFilePermission($this->path, 'share');
	}

	public function canWrite(?Session $session = null): bool
	{
		$session ??= Session::getInstance();

		if (!$session->isLogged()) {
			return false;
		}

		return $session->checkFilePermission($this->path, 'write');
	}

	public function canDelete(?Session $session = null): bool
	{
		$session ??= Session::getInstance();

		if (!$session->isLogged()) {
			return false;
		}

		// Deny delete of directories in web context
		if ($this->isDir() && $this->context() == self::CONTEXT_WEB) {
			return false;
		}

		return $session->checkFilePermission($this->path, 'delete');
	}

	public function canMoveToTrash(?Session $session = null): bool
	{
		$session ??= Session::getInstance();

		if (!$session->isLogged()) {
			return false;
		}

		return $session->checkFilePermission($this->path, 'trash');
	}

	public function canMoveTo(string $destination, ?Session $session = null): bool
	{
		return $this->canMove($session) && self::canCreate($destination, $session);
	}

	public function canMove(?Session $session = null): bool
	{
		$session ??= Session::getInstance();

		if (!$session->isLogged()) {
			return false;
		}

		return $session->checkFilePermission($this->path, 'move');
	}

	public function canCopyTo(string $destination, ?Session $session = null): bool
	{
		$session ??= Session::getInstance();

		if (!$session->isLogged()) {
			return false;
		}

		return $this->canRead() && self::canCreate($destination, $session);
	}

	public function canCreateDirHere(?Session $session = null)
	{
		if (!$this->isDir()) {
			return false;
		}

		return self::canCreateDir($this->path . '/example', $session);
	}

	static public function canCreateDir(string $path, ?Session $session = null)
	{
		$session ??= Session::getInstance();

		if (!$session->isLogged()) {
			return false;
		}

		return $session->checkFilePermission($path, 'mkdir');
	}

	public function canCreateHere(?Session $session = null): bool
	{
		if (!$this->isDir()) {
			return false;
		}

		$session ??= Session::getInstance();

		if (!$session->isLogged()) {
			return false;
		}

		return $session->checkFilePermission($this->path, 'create');
	}

	public function canRename(?Session $session = null): bool
	{
		return self::canCreate($this->parent ?? '', $session);
	}

	static public function canCreate(string $path, ?Session $session = null): bool
	{
		$session ??= Session::getInstance();

		if (!$session->isLogged()) {
			return false;
		}

		$path = rtrim($path, '/') . '/';

		return $session->checkFilePermission($path, 'create');
	}
}
