<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status;

\defined('_JEXEC') or die;

use Joomla\Registry\Registry;

/**
 * Helpers for the tools that act on Proclaim as a whole (settings, health,
 * setup, permissions) rather than on one record. Used next to ProclaimBootTrait.
 */
trait ProclaimAdminTrait
{
	/** Refuse unless the caller sent confirm: true. */
	protected function pcRequireConfirm(array $arguments, string $what): void
	{
		if (($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException($what . ' Nothing was changed. Call again with confirm: true to go ahead'
				. (\array_key_exists('dry_run', $this->getInputSchema()['properties'] ?? []) ? ' (dry_run: true shows what would happen first).' : '.'));
		}
	}

	/**
	 * One action-log entry for a change that is not a record. Proclaim's own
	 * controllers for these screens log nothing, so this reuses its UPDATED key
	 * with the Administration asset as the item.
	 */
	protected function pcAdminLog(string $title, string $what, string $itemlink = 'index.php?option=com_proclaim&task=cwmadmin.edit&id=1'): void
	{
		try {
			\CWM\Component\Proclaim\Administrator\Helper\CwmactionlogHelper::log(
				'COM_PROCLAIM_ACTION_LOG_ITEM_UPDATED',
				$title,
				'admin',
				1,
				['type' => $what, 'itemlink' => $itemlink]
			);
		} catch (\Throwable) {
			// Logging must never turn a change that landed into a reported failure.
		}
	}

	/** #__bsms_admin.params, read fresh (Cwmparams caches it for the request). */
	protected function pcAdminParams(): Registry
	{
		$db = $this->db;

		return new Registry((string) ($db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('params'))
				->from($db->quoteName('#__bsms_admin'))
				->where($db->quoteName('id') . ' = 1')
		)->loadResult() ?: '{}'));
	}

	/** com_proclaim's own params, read fresh (ComponentHelper caches them for the request). */
	protected function pcComponentParams(): Registry
	{
		$db = $this->db;

		return new Registry((string) ($db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('params'))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('element') . ' = ' . $db->quote('com_proclaim'))
				->where($db->quoteName('type') . ' = ' . $db->quote('component'))
		)->loadResult() ?: '{}'));
	}

	/** Server paths out of text Proclaim wrote for its own screens. */
	protected function pcScrubPaths(string $text): string
	{
		$roots = [];

		foreach ([
			'[tmp path]'  => (string) $this->app()->get('tmp_path', ''),
			'[log path]'  => (string) $this->app()->get('log_path', ''),
			'[site root]' => JPATH_ROOT,
		] as $label => $path) {
			if ($path === '') {
				continue;
			}

			$roots[$path]                          = $label;
			$roots[str_replace('\\', '/', $path)]  = $label;
			$roots[str_replace('/', '\\', $path)]  = $label;
		}

		// Longest first, so the tmp path inside the site root keeps its own label.
		uksort($roots, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

		return strtr($text, $roots);
	}

	/** An admin link Proclaim stores as "index.php?..." made absolute to the administrator. */
	protected function pcAdminUrl(?string $link): ?string
	{
		if ($link === null || $link === '') {
			return null;
		}

		if (preg_match('#^https?://#i', $link)) {
			return $link;
		}

		return rtrim(\Joomla\CMS\Uri\Uri::root(), '/') . '/administrator/' . ltrim($link, '/');
	}
}
