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
 * Kunena 7 keeps its whole configuration in com_kunena's params, described by
 * administrator/components/com_kunena/config.xml (every tab of Kunena's
 * Configuration screen). A setting never saved uses config.xml's default.
 */
final class GetConfigTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'get_kunena_config'; }

	public function getDescription(): string
	{
		return 'Read Kunena\'s configuration (every setting of its Configuration screen): each key\'s saved value or the default '
			. 'Kunena uses when it was never saved, with its tab, label and type. Filter by key text or tab. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'search' => ['type' => 'string', 'description' => 'Key or label contains.'],
				'tab'    => ['type' => 'string', 'description' => 'Fieldset name, e.g. "general", "users", "posting".'],
				'keys'   => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Only these keys.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.admin');

		$params  = $this->kuParams()->toArray();
		$fields  = $this->kuConfigFields();
		$search  = mb_strtolower(trim((string) ($arguments['search'] ?? '')));
		$keys    = array_map('strval', (array) ($arguments['keys'] ?? []));
		$secret  = self::$KU_SECRET_SETTINGS;
		$out     = [];

		foreach ($fields as $name => $f) {
			if ($keys && !\in_array($name, $keys, true)) {
				continue;
			}

			if (!empty($arguments['tab']) && $f['tab'] !== $arguments['tab']) {
				continue;
			}

			if ($search !== '' && !str_contains(mb_strtolower($name . ' ' . $f['label']), $search)) {
				continue;
			}

			$saved = \array_key_exists($name, $params);
			$value = $saved ? $params[$name] : $f['default'];

			if (\in_array($name, $secret, true) && $value !== '' && $value !== null) {
				$value = '[set, hidden]';
			}

			$out[$name] = ['value' => $value, 'saved' => $saved, 'tab' => $f['tab'], 'label' => $f['label'], 'type' => $f['type']] + ($f['options'] ? ['options' => $f['options']] : []);
		}

		return ToolResult::json(['count' => \count($out), 'settings' => $out]);
	}
}
