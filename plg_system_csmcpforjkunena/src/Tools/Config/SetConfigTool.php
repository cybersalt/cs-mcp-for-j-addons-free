<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Config;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/**
 * Save Kunena settings the way its Configuration screen does: into
 * com_kunena's params, then KunenaConfig::reset() (which cleans Kunena's
 * configuration cache and Joomla's _system cache).
 *
 * Not KunenaConfig::save(): in 7.1.1 it only writes keys already present in
 * the saved params, so a setting never saved before is silently not saved.
 * Keys must be settings config.xml declares; a list setting must take one of
 * its listed values.
 */
final class SetConfigTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_config'; }

	public function getDescription(): string
	{
		return 'Change Kunena configuration settings (any key get_kunena_config lists): pass {key: value}. Only those keys change; '
			. 'unknown keys and values not in a list setting\'s choices are refused. Kunena\'s caches are cleared after. Returns '
			. 'before and after.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['settings' => ['type' => 'object', 'description' => '{"sendEmails": 0, "holdNewUsersPosts": 3, ...}']],
			'required'             => ['settings'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.admin');

		$settings = (array) ($arguments['settings'] ?? []);

		if ($settings === []) {
			throw new \InvalidArgumentException('settings is empty.');
		}

		$fields = $this->kuConfigFields();
		$params = $this->kuParams();
		$before = [];

		foreach ($settings as $key => $value) {
			if (!isset($fields[$key])) {
				throw new \InvalidArgumentException('"' . $key . '" is not a Kunena setting (see get_kunena_config). Nothing was saved.');
			}

			if ($fields[$key]['options'] && !\is_array($value) && !\array_key_exists((string) (\is_bool($value) ? (int) $value : $value), $fields[$key]['options'])) {
				throw new \InvalidArgumentException('"' . $key . '" must be one of: ' . implode(', ', array_keys($fields[$key]['options'])) . '. Nothing was saved.');
			}

			$before[$key] = $params->get($key, $fields[$key]['default']);
			$params->set($key, \is_bool($value) ? (int) $value : $value);
		}

		$this->db->setQuery(
			'UPDATE ' . $this->db->quoteName('#__extensions') . ' SET params = ' . $this->db->quote($params->toString())
			. " WHERE type = 'component' AND element = 'com_kunena'"
		)->execute();

		$this->kuRun($actor, function (): void {
			\Kunena\Forum\Libraries\Config\KunenaConfig::getInstance()->reset();
			$this->kuClearCache();
		});

		$now     = $this->kuParams();
		$changes = [];
		$bad     = [];

		foreach ($settings as $key => $value) {
			$hide          = \in_array($key, self::$KU_SECRET_SETTINGS, true);
			$changes[$key] = ['from' => $hide ? '[hidden]' : $before[$key], 'to' => $hide ? '[hidden]' : $now->get($key)];

			if (json_encode($now->get($key)) !== json_encode(\is_bool($value) ? (int) $value : $value)) {
				$bad[] = $key;
			}
		}

		return ToolResult::json(['ok' => $bad === [], 'changes' => $changes, 'not_saved' => $bad], $bad !== []);
	}
}
