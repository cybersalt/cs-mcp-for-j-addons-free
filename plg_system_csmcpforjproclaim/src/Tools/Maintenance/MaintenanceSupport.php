<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance;

\defined('_JEXEC') or die;

use Joomla\CMS\Session\Session;

/**
 * What the maintenance tools (Proclaim's Admin Center, Backup, Assets and image
 * tools) share: the confirm gate, the action-log line, and server paths shown
 * as [site root]/... . Used next to ProclaimBootTrait, never instead of it.
 */
trait MaintenanceSupport
{
	/** Where Proclaim keeps its backups (Cwmbackup::exportdb(2), CwmbackupController::finalizeExportXHR()). */
	protected function mtBackupDir(): string
	{
		return JPATH_SITE . '/media/com_proclaim/backup';
	}

	protected function mtConfirmed(array $arguments): bool
	{
		return ($arguments['confirm'] ?? false) === true;
	}

	/** The JSON-schema entry every acting tool declares. */
	protected function mtConfirmProperty(string $what): array
	{
		return ['type' => 'boolean', 'description' => 'true to ' . $what . '. Without it the tool only previews what would happen.'];
	}

	/**
	 * Proclaim writes no action-log entry for its Admin Center tools; MCP for
	 * Proclaim writes one per run, under its own key (the plugin's language file is
	 * loaded on every admin page, so the Action Logs screen can read it).
	 */
	protected function mtLog(string $what): void
	{
		try {
			\CWM\Component\Proclaim\Administrator\Helper\CwmactionlogHelper::log(
				// Proclaim's own key: User Actions Log loads only com_proclaim's language for these rows.
				'COM_PROCLAIM_ACTION_LOG_ITEM_UPDATED',
				$what,
				'admin',
				0
			);
		} catch (\Throwable) {
			// A missing log line must not turn a finished job into a reported failure.
		}
	}

	/** An absolute server path as [site root]/..., so no tool ever returns where the site lives on disk. */
	protected function mtRelative(string $path): string
	{
		$path = str_replace('\\', '/', $path);
		$root = rtrim(str_replace('\\', '/', JPATH_ROOT), '/');

		if ($root !== '' && str_starts_with($path, $root)) {
			return '[site root]' . substr($path, \strlen($root));
		}

		return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:/#', $path) ? '[outside the site]/' . basename($path) : $path;
	}

	/** Every string in a nested result, with absolute paths turned into [site root]/... */
	protected function mtRelativeAll(mixed $value): mixed
	{
		if (\is_string($value)) {
			$root = rtrim(str_replace('\\', '/', JPATH_ROOT), '/');

			return $root === '' ? $value : str_replace([rtrim(JPATH_ROOT, '/\\'), $root], '[site root]', $value);
		}

		if (\is_array($value)) {
			foreach ($value as $k => $v) {
				$value[$k] = $this->mtRelativeAll($v);
			}
		}

		return $value;
	}

	/**
	 * Some Proclaim helpers (convertPI(), playerByMediaType()) still call
	 * Session::checkToken() themselves. MCP for J has already authenticated the
	 * request with the user's API token, so the form token is put on the input the
	 * way Proclaim's own admin page would send it.
	 */
	protected function mtSatisfyFormToken(): void
	{
		try {
			$this->app()->getInput()->set(Session::getFormToken(), '1');
			$this->app()->getInput()->get->set(Session::getFormToken(), '1');
			$this->app()->getInput()->post->set(Session::getFormToken(), '1');
		} catch (\Throwable) {
		}
	}

	/** Text out of a Proclaim HTML result (the converters return a table), one line per row. */
	protected function mtHtmlLines(string $html): array
	{
		$text = preg_replace('#<\s*(br|/tr|/p|/li|/div)\s*/?>#i', "\n", $html) ?? $html;
		$text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

		return array_values(array_filter(array_map('trim', explode("\n", $text)), static fn (string $l): bool => $l !== ''));
	}
}
