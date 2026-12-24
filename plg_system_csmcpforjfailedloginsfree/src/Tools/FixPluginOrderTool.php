<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class FixPluginOrderTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.admin'];

	private const FIRST = ['failedloginattempts', 'ldap', 'joomla', 'gmail', 'cookie'];

	public function getName(): string { return 'fix_failedlogins_plugin_order'; }

	public function getDescription(): string
	{
		return 'Put Joomla\'s sign-in plugins in the order Failed Login Attempts asks for, like the "Fix ordering" button in its options: its own plugin first, then LDAP, Joomla, Gmail and Cookie, all other sign-in plugins after them, in the order they have now. Without confirm: true it only shows the present and the new order. Also needs Edit State on Joomla\'s plugins.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(['confirm' => ['type' => 'boolean', 'description' => 'true to change the order.']]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->flRequire('core.manage', 'com_plugins');
		$this->flRequire('core.edit.state', 'com_plugins');
		$old = $this->plugins();
		if (!isset($old['failedloginattempts'])) {
			throw $this->flBad('The plugin Authentication - Failed Login Attempts is missing. Reinstall the extension.');
		}
		$now   = array_map(static fn ($p) => (int) $p['ordering'], $old);
		$known = array_values(array_intersect(self::FIRST, array_keys($old)));
		$names = array_merge($known, array_values(array_diff(array_keys($old), $known)));
		// Joomla sorts by this number only, so two plugins must not share one.
		if ($names === array_keys($now) && count(array_unique($now)) === count($now)) {
			return ToolResult::json(['ok' => true, 'changed' => false, 'order' => $now, 'note' => 'The order is right already.']);
		}
		$new = array_combine($names, range(1, count($names)));
		$this->flNeedConfirm($arguments, ['The sign-in plugins would run in this order: ' . implode(', ', array_keys($new)) . '. Now: ' . implode(', ', array_keys($now)) . '.']);
		$db = $this->db;
		$this->flAtomic(function () use ($db, $old, $new): void {
			foreach ($new as $element => $ordering) {
				$db->setQuery($this->flQuery()->update($db->quoteName('#__extensions'))->set($db->quoteName('ordering') . ' = ' . $ordering)
					->where($db->quoteName('extension_id') . ' = ' . (int) $old[$element]['extension_id']))->execute();
			}
			foreach ($this->plugins() as $element => $plugin) {
				if ((int) $plugin['ordering'] !== $new[$element]) {
					throw new \RuntimeException('the database did not keep the order. Nothing was changed.');
				}
			}
		});
		$this->flCleanCache();

		return ToolResult::json(['ok' => true, 'changed' => true, 'order' => $new, 'before' => $now]);
	}

	private function plugins(): array
	{
		$db = $this->db;

		return $db->setQuery($this->flQuery()->select($db->quoteName(['extension_id', 'element', 'ordering']))->from($db->quoteName('#__extensions'))
			->where([$db->quoteName('type') . " = 'plugin'", $db->quoteName('folder') . " = 'authentication'"])->order($db->quoteName(['ordering', 'extension_id'])))->loadAssocList('element') ?: [];
	}
}
