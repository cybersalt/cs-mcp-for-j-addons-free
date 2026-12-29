<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class SetStateTool extends EasycustomcodeToolBase
{
	protected const WHEN_OFF = true;

	public function getName(): string { return 'set_easycustomcode_state'; }

	public function getDescription(): string
	{
		return 'Switch codes on or off. Asks for a yes and says which code starts or stops, in which place and on which pages. Switching off also works when a code has broken the site\'s pages, or when the component is switched off: the tools do not go through those pages. With confirm: true it is done in one call. On the free edition the next published code of the same type and position starts when the first one stops; the question then says which, and how to switch both off at once.';
	}

	public function getInputSchema(): array
	{
		return $this->ecSchema([
			'ids'       => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 50],
			'published' => ['type' => 'boolean', 'description' => 'true = on, false = off.'],
			'confirm'   => ['type' => 'boolean', 'default' => false],
		], ['ids', 'published']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$ids    = $this->ecIds($arguments);
		$on     = $this->ecBool($arguments, 'published') ?? throw $this->ecBad('published is missing.');
		$before = $this->ecRows();
		$after  = $before;
		$change = [];
		if ($on) {
			$this->ecRequireOn();
		}
		foreach ($ids as $id) {
			if ($this->ecRow($before, $id)['published'] !== (int) $on) {
				$after[$id]['published'] = (int) $on;
				$change[]                = $id;
			}
		}
		if ($change === []) {
			return ToolResult::json(['done' => 'Nothing to do: ' . (count($ids) === 1 ? 'it was' : 'they were all') . ' switched ' . ($on ? 'on' : 'off') . ' already.']);
		}
		$db   = $this->db;
		$done = $this->ecApply($arguments, $before, $after, function () use ($db, $change, $on): array {
			$db->setQuery($this->ecQuery()->update($db->quoteName('#__easycustomcode_assets'))->set($db->quoteName('published') . ' = ' . (int) $on)
				->where($db->quoteName('id') . ' IN (' . implode(',', $change) . ')'))->execute();

			return [];
		});

		return ToolResult::json(['done' => 'Switched ' . ($on ? 'on' : 'off') . ': asset ' . implode(', ', $change) . '.', 'assets' => array_map(fn ($id) => $this->ecView($done['rows'][$id], $done['running']), $change)] + $this->ecOutcome($done));
	}
}
