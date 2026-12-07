<?php

namespace Paheko\Users;

use Paheko\DB;
use Paheko\Entities\Users\Category;
use Paheko\Entities\Users\User;
use KD2\DB\EntityManager as EM;

class Categories
{
	const HIDDEN_ONLY = 1;
	const WITHOUT_HIDDEN = 0;

	static public function get(int $id): ?Category
	{
		return EM::findOneById(Category::class, $id);
	}

	static protected function getHiddenClause(?int $hidden = null): string
	{
		if (self::HIDDEN_ONLY === $hidden) {
			return 'AND hidden = 1';
		}
		elseif (self::WITHOUT_HIDDEN === $hidden) {
			return 'AND hidden = 0';
		}

		return '';
	}

	static public function listAssoc(?int $hidden = null): array
	{
		return DB::getInstance()->getAssoc(sprintf('SELECT id, name FROM %s WHERE 1 %s ORDER BY name COLLATE U_NOCASE;',
			Category::TABLE, self::getHiddenClause($hidden)
		));
	}

	/**
	 * Return a list of categories that have less or same permissions as the logged user
	 */
	static public function listAssocSafe(Session $session, bool $allow_config = true): array
	{
		$conditions = '';

		// Admins can put people everywhere, because they can also change categories
		if (!$session->canAccess(Session::SECTION_CONFIG, Session::ACCESS_ADMIN)) {
			$perms = $session->user()->getPermissions();

			foreach ($perms as $section => $level) {
				// Don't match login permission if logged-in user doesn't exist
				if ($section === 'connect' && \Paheko\LOCAL_LOGIN && !$session->user()->exists()) {
					continue;
				}

				$conditions .= sprintf(' AND perm_%s <= %d', $section, $level);
			}
		}

		if (!$allow_config) {
			$conditions .= ' AND perm_config = 0';
		}

		$sql = sprintf('SELECT id, name FROM %s WHERE 1 %s ORDER BY name COLLATE U_NOCASE;',
			Category::TABLE,
			$conditions
		);

		return DB::getInstance()->getAssoc($sql);
	}

	static public function listAssocWithStats(?int $hidden = null): array
	{
		$db = DB::getInstance();

		$categories = [0 => (object) [
			'label' => 'Toutes, sauf cachées',
			'count' => $db->count(User::TABLE, 'id_category NOT IN (SELECT id FROM users_categories WHERE hidden = 1)'),
		]];

		if ($hidden !== self::WITHOUT_HIDDEN) {
			$categories[-1] = (object) [
				'label' => 'Toutes, même cachées',
				'count' => $db->count(User::TABLE),
			];
		}

		return $categories + $db->getGrouped(sprintf(
			'SELECT id, name AS label, (SELECT COUNT(*) FROM %s WHERE %1$s.id_category = %s.id) AS count, hidden
			FROM %2$s
			WHERE 1 %s
			ORDER BY name COLLATE U_NOCASE;',
			User::TABLE,
			Category::TABLE,
			self::getHiddenClause($hidden)
		));
	}

	static public function listWithStats(?int $hidden = null): array
	{
		return DB::getInstance()->getGrouped(sprintf('SELECT c.id, c.*,
			(SELECT COUNT(*) FROM users WHERE id_category = c.id) AS count
			FROM %s c WHERE 1 %s ORDER BY c.name COLLATE U_NOCASE;',
			Category::TABLE, self::getHiddenClause($hidden)
		));
	}

	static public function getPermissionsOptions(): array
	{
		$key = fn($s, $a) => sprintf('%s_%s',
			constant(Session::class . '::SECTION_' . strtoupper($s)),
			constant(Session::class . '::ACCESS_' . strtoupper($a))
		);

		return [
			$key('connect', 'read') => 'Tous les membres pouvant se connecter',
			$key('config', 'admin') => 'Seulement les membres ayant accès à la configuration',
			'Les membres ayant accès à la gestion des membres…' => [
				$key('users', 'read') => '… en lecture',
				$key('users', 'write') => '… en lecture et écriture',
				$key('users', 'admin') => '… en administration',
			],
			'Les membres ayant accès à la comptabilité…' => [
				$key('accounting', 'read') => '… en lecture',
				$key('accounting', 'write') => '… en lecture et écriture',
				$key('accounting', 'admin') => '… en administration',
			],
			'Les membres ayant accès aux documents…' => [
				$key('documents', 'read') => '… en lecture',
				$key('documents', 'write') => '… en lecture et écriture',
				$key('documents', 'admin') => '… en administration',
			],
			'Les membres ayant accès à la gestion du site web…' => [
				$key('web', 'read') => '… en lecture',
				$key('web', 'write') => '… en lecture et écriture',
				$key('web', 'admin') => '… en administration',
			],
		];
	}

	static public function isPermissionValid(string $section, int $level): bool
	{
		if (!in_array($section, Session::SECTIONS, true)) {
			return false;
		}

		if (!in_array($level, Session::ACCESS_LEVELS, true)) {
			return false;
		}

		if (!array_key_exists($level, Category::PERMISSIONS[$section]['options'])) {
			return false;
		}

		return true;
	}
}
