<?php
/**
 * @package     MCP for JLogs
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;

/**
 * The options of JLogs: one JSON text in the component's row in #__extensions. Its list
 * and its options screen use the same values while nothing was saved yet.
 */
trait JlogsOptionsTrait
{
	protected const COLUMNS = [
		'show_file_size_col'           => 'Show the column with the file size.',
		'show_file_last_modified_col'  => 'Show the column with the date of the last change.',
		'show_empty_file_contents_col' => 'Show the column to empty a file. The button in it works in the Pro edition.',
		'show_delete_file_col'         => 'Show the column to delete a file. The button in it works in the Pro edition.',
	];

	protected const ORDERS = ['last_modified_asc', 'last_modified_desc', 'filesize_asc', 'filesize_desc', 'filename_asc', 'filename_desc'];

	protected const DATE_FORMAT = 'Y-m-d H:i:s T';

	/** What is saved now. Refuses text that is not a JSON object. */
	protected function jlStored(bool $lock = false): array
	{
		$db     = $this->db;
		$sql    = 'SELECT ' . $db->quoteName('params') . ' FROM ' . $db->quoteName('#__extensions') . ' WHERE ' . $db->quoteName('extension_id') . ' = ' . (int) $this->jlComponent()['extension_id'];
		$text   = trim((string) $db->setQuery($sql . ($lock ? ' FOR UPDATE' : ''))->loadResult());
		$stored = $text === '' ? [] : json_decode($text, true);
		if (!is_array($stored)) {
			throw $this->jlBad('The saved options of JLogs are damaged (not valid JSON). Open its options in the Joomla administrator and save them once.');
		}

		return $stored;
	}

	/** The options as JLogs applies them, and which were never saved. */
	protected function jlOptions(): array
	{
		$stored = $this->jlStored();
		$get    = static fn (string $key, string $default) => is_scalar($stored[$key] ?? null) && $stored[$key] !== '' ? (string) $stored[$key] : $default;
		$out    = [];
		foreach (array_keys(self::COLUMNS) as $key) {
			$out[$key] = is_bool($stored[$key] ?? null) ? $stored[$key] : (bool) $get($key, '1');
		}
		$sorting            = $get('sorting', 'last_modified_desc');
		$out['sorting']     = in_array($sorting, self::ORDERS, true) ? $sorting : 'last_modified_desc';
		$out['date_format'] = $get('last_modified_datetime_date_format', self::DATE_FORMAT);
		$unset              = array_values(array_filter([...array_keys(self::COLUMNS), 'sorting'], static fn ($key) => !array_key_exists($key, $stored)));
		if (!array_key_exists('last_modified_datetime_date_format', $stored)) {
			$unset[] = 'date_format';
		}

		return $out + ($unset !== [] ? ['never_saved' => $unset] : []);
	}

	/** Change these options and leave all others as they are. Reads them back. */
	protected function jlSaveOptions(array $changes): void
	{
		$db = $this->db;
		$db->transactionStart();
		try {
			$text = (string) json_encode(array_replace($this->jlStored(true), $changes), JSON_THROW_ON_ERROR);
			if (strlen($text) > 65535) {
				throw $this->jlBad('With this change the options of JLogs no longer fit in their database column.');
			}
			$db->setQuery('UPDATE ' . $db->quoteName('#__extensions') . ' SET ' . $db->quoteName('params') . ' = ' . $db->quote($text)
				. ' WHERE ' . $db->quoteName('extension_id') . ' = ' . (int) $this->jlComponent()['extension_id'])->execute();
			$now = $this->jlStored();
			foreach ($changes as $key => $value) {
				if (($now[$key] ?? null) !== $value) {
					throw new \RuntimeException('The database did not keep ' . $key . ' as sent. Nothing was changed.');
				}
			}
			$db->transactionCommit();
		} catch (\Throwable $e) {
			try {
				$db->transactionRollback();
			} catch (\Throwable) {
			}
			throw $e;
		}
		foreach (array_unique([JPATH_CACHE, JPATH_ADMINISTRATOR . '/cache', JPATH_SITE . '/cache']) as $base) {
			try {
				Factory::getContainer()->get(CacheControllerFactoryInterface::class)
					->createCacheController('output', ['defaultgroup' => '_system', 'cachebase' => $base, 'caching' => true])->clean();
			} catch (\Throwable) {
			}
		}
	}
}
