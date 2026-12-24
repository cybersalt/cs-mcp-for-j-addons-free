<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseQuery;

/**
 * Where Failed Login Attempts keeps its data, and which edition it is.
 *
 * The edition is in <variant> of the component's manifest. The Web357 Framework
 * says "free" in both packages.
 */
trait FailedloginsStoreTrait
{
	protected const LOG   = '#__failed_login_attempts_logs';
	protected const IPS   = '#__failed_login_attempts_blocked_ips';
	protected const USERS = '#__failed_login_attempts_blocked_users';

	/** The version the tools were read and tested with. */
	protected const TESTED = '2.7.8';

	/** The columns the tools work with. */
	private const COLUMNS_USED = [
		self::LOG   => ['id', 'ip_address', 'name', 'username', 'password', 'datetime', 'country', 'browser', 'operating_system', 'status', 'where'],
		self::IPS   => ['id', 'ip_address', 'reason', 'created', 'expires', 'attempts', 'last_attempt'],
		self::USERS => ['id', 'user_id', 'username', 'reason', 'created', 'created_by', 'expires', 'attempts', 'last_attempt'],
	];

	private array|false|null $flComponentRow = false;

	/** The component's #__extensions row, or null when it is not installed. */
	protected function flComponent(): ?array
	{
		if ($this->flComponentRow === false) {
			$this->flComponentRow = $this->flExtension('component', 'com_failedloginattempts');
		}

		return $this->flComponentRow;
	}

	protected function flExtension(string $type, string $element, string $folder = ''): ?array
	{
		$db    = $this->db;
		$query = $this->flQuery()
			->select($db->quoteName(['extension_id', 'enabled', 'params', 'manifest_cache', 'ordering']))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote($type))
			->where($db->quoteName('element') . ' = ' . $db->quote($element));
		if ($folder !== '') {
			$query->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
		}

		return $db->setQuery($query)->loadAssoc() ?: null;
	}

	protected function flPluginOn(string $folder, string $element): bool
	{
		return (int) ($this->flExtension('plugin', $element, $folder)['enabled'] ?? 0) === 1;
	}

	/** free, pro or unknown, from a manifest of Failed Login Attempts. */
	protected function flVariant(string $file = JPATH_ADMINISTRATOR . '/components/com_failedloginattempts/failedloginattempts.xml'): string
	{
		$xml = is_file($file) ? (string) file_get_contents($file) : '';

		return preg_match('#<variant>\s*(free|pro)\s*</variant>#i', $xml, $m) ? strtolower($m[1]) : 'unknown';
	}

	protected function flIsPro(): bool
	{
		return $this->flVariant() === 'pro';
	}

	protected function flVersion(): string
	{
		return (string) ((json_decode((string) ($this->flComponent()['manifest_cache'] ?? ''), true) ?: [])['version'] ?? 'unknown');
	}

	/** Are the tables there, with the columns these tools know? */
	protected function flRequireTables(): void
	{
		$prefix = $this->db->getPrefix();
		$tables = $this->db->getTableList();
		foreach ([self::LOG, self::IPS, self::USERS] as $table) {
			if (!in_array($prefix . substr($table, 3), $tables, true)) {
				throw new McpException(-32001, 'The database table ' . $table . ' of Failed Login Attempts is missing. Reinstall the extension to create it again.');
			}
		}
		foreach (self::COLUMNS_USED as $table => $columns) {
			$gone = array_diff($columns, array_keys($this->db->getTableColumns($table)));
			if ($gone !== []) {
				throw new McpException(-32001, 'This version of Failed Login Attempts is not supported yet. These tools were tested with ' . self::TESTED . ', this site has ' . $this->flVersion()
					. ', and ' . $table . ' has no column ' . implode(', ', $gone) . '. Nothing was changed. Look for a newer version of this add-on.');
			}
		}
	}

	protected function flQuery(): DatabaseQuery
	{
		return method_exists($this->db, 'createQuery') ? $this->db->createQuery() : $this->db->getQuery(true);
	}

	protected function flCount(string $table, array $where = []): int
	{
		$query = $this->flQuery()->select('COUNT(*)')->from($this->db->quoteName($table));
		foreach ($where as $condition) {
			$query->where($condition);
		}

		return (int) $this->db->setQuery($query)->loadResult();
	}

	/** Run $work in one database transaction: all of it is saved, or nothing. */
	protected function flAtomic(callable $work): mixed
	{
		$this->db->transactionStart();
		try {
			$result = $work();
			$this->db->transactionCommit();

			return $result;
		} catch (\Throwable $e) {
			try {
				$this->db->transactionRollback();
			} catch (\Throwable) {
			}
			throw $e;
		}
	}

	/** Joomla keeps plugin and component options in these caches. */
	protected function flCleanCache(): void
	{
		foreach (['_system', 'com_plugins'] as $group) {
			foreach (array_unique([JPATH_CACHE, JPATH_ADMINISTRATOR . '/cache', JPATH_SITE . '/cache']) as $base) {
				try {
					Factory::getContainer()->get(CacheControllerFactoryInterface::class)
						->createCacheController('output', ['defaultgroup' => $group, 'cachebase' => $base, 'caching' => true])->clean();
				} catch (\Throwable) {
				}
			}
		}
	}

	// ----------------------------------------------------------------- times

	protected function flZone(): \DateTimeZone
	{
		try {
			return new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC') ?: 'UTC');
		} catch (\Throwable) {
			return new \DateTimeZone('UTC');
		}
	}

	/** Now as "Y-m-d H:i:s": UTC for blocks, the site's time zone for the log. */
	protected function flNow(bool $siteTime = false): string
	{
		return (new \DateTimeImmutable('now', $siteTime ? $this->flZone() : new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
	}

	/** A stored date, or null for none. */
	protected function flDate(?string $date): ?string
	{
		return $date === null || $date === '' || str_starts_with($date, '0000-00-00') ? null : $date;
	}
}
