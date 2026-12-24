<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class UpdatePopupTool extends EngageboxToolBase
{
	public function getName(): string { return 'update_engagebox_popup'; }

	public function getDescription(): string
	{
		return 'Changes an EngageBox popup: name, content, look, position, trigger (page load or on demand), animations, close button, CSS and JavaScript. Only what you send changes. '
			. 'Replaced content is gone, so read the popup first with get_engagebox_popup. The state is set with set_engagebox_popup_state, where it shows with set_engagebox_display_conditions. Taking a published popup out of test mode needs the Edit State permission as well.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema(['id' => ['type' => 'integer', 'description' => 'Popup id.']] + $this->ebFieldsSchema($this->ebBaseFields()) + ['confirm' => $this->ebAskSchema()], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.edit');
		$row = $this->ebRow($this->ebInt($arguments['id'], 'id', 1));
		if (array_diff_key($arguments, ['id' => 1, 'confirm' => 1]) === []) {
			$this->ebBad('Say what to change.');
		}
		if (($arguments['name'] ?? null) === $row['name']) {
			unset($arguments['name']); // the same name again is no change
		}
		if (isset($arguments['content']) && !in_array($row['boxtype'], ['', 'custom'], true)) {
			$this->ebBad($this->ebName($row) . ' is of the type ' . $this->ebShow($row['boxtype']) . ', which does not show content. Its own texts are set with set_engagebox_popup_content of MCP for EngageBox Pro.');
		}
		$fields = $this->ebBaseFields();
		$before = $this->ebReadFields($fields, $row, $row['params']);
		$tested = (int) $row['testmode'] === 1;
		$this->ebApplyFields($arguments, $fields, $row, $row['params']);
		if ($tested && (int) $row['testmode'] !== 1 && (int) $row['published'] === 1) {
			$this->ebRequire($actor, 'core.edit.state'); // from now on visitors see it
		}
		$row   = $this->ebSave($arguments, $row);
		$after = $this->ebReadFields($fields, $row, $row['params']);

		return ToolResult::json(['ok' => true, 'id' => (int) $row['id'], 'changed' => $this->ebChanged($before, $after) ?: new \stdClass()] + $this->ebAdvice($row));
	}

	public function getSettingsArguments(): array { return array_keys($this->ebBaseFields()); }
}
