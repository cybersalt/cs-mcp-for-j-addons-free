<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Types;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class SetFieldTypeStateTool extends AcfToolBase
{
	public function getName(): string { return 'set_acf_field_type_state'; }

	public function getDescription(): string
	{
		return 'Switches the plugin of one Advanced Custom Fields type on or off. Off means nobody can add or edit such fields, and existing ones show nothing. Their values stay, and show again once it is on. Needs Access Administration Interface and Edit State on Plugins, and confirm: true for a type that has fields. The PHP type is for Super Users only, both ways.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema([
			'type'    => ['type' => 'string', 'description' => 'The type, such as "map" or "acfvideo".'],
			'enabled' => ['type' => 'boolean'],
			'confirm' => $this->acfConfirmSchema('which fields would stop or start showing'),
		], ['type', 'enabled']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->acfRequirePlugins($actor, 'core.edit.state');
		$type = $this->acfType($arguments['type']);
		$want = $this->acfBool($arguments['enabled'], 'enabled');
		$is   = $this->acfAllTypes()[$type] ?? null;
		if (isset($arguments['confirm'])) {
			$this->acfBool($arguments['confirm'], 'confirm');
		}
		if ($is === null) {
			$this->acfBad("The plugin of the field type $type is not installed on this site." . ($this->acfIsProType($type) ? ' It comes with the Pro edition.' : ''));
		}
		if ($type === 'acfphp') {
			$this->acfRequireSuperUser($actor, 'Fields of this type run PHP code, so the type is switched on and off by Super Users.');
		}
		if ($is === $want) {
			return ToolResult::json(['ok' => true, 'changed' => false, 'type' => $type, 'enabled' => $is]);
		}
		$db     = $this->db;
		$fields = $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'title', 'state', 'default_value']))->from($db->quoteName('#__fields'))
			->where($db->quoteName('type') . ' = ' . $db->quote($type)))->loadAssocList() ?: [];
		if (!$want && $fields !== []) {
			$this->acfAsk('This site has ' . $this->acfCount(count($fields), 'field') . " of the type $type. Without the plugin " . (count($fields) === 1 ? 'it shows' : 'they show') . ' nothing and cannot be edited, until it is switched on again.');
		} elseif ($want) {
			$show = array_filter($fields, fn ($f) => (int) $f['state'] === 1 && ((string) $f['default_value'] !== '' || $this->acfFilledCount((int) $f['id']) > 0));
			if ($show !== []) {
				$this->acfAsk('This site has ' . $this->acfCount(count($show), 'published field') . " of the type $type with something in " . (count($show) === 1 ? 'it' : 'them') . '. Switching the type on makes ' . (count($show) === 1 ? 'it' : 'them') . ' show on the site.');
			}
		}
		$this->acfAskAll($arguments);
		$error = $this->acfSavePlugin('fields', $type, ['enabled' => $want]);
		$now   = $this->acfAllTypes()[$type] ?? null;
		if ($error !== '' || $now !== $want) {
			return ToolResult::error('The plugin was not switched. ' . $error);
		}

		return ToolResult::json(['ok' => true, 'changed' => true, 'type' => $type, 'enabled' => $now]);
	}

	protected function acfNeedsEnabled(): bool { return false; }

	protected function acfGate(User $actor): void
	{
		$this->acfRequirePlugins($actor, 'core.edit.state');
	}
}
