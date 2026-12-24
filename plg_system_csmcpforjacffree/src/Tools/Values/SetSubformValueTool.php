<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Values;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class SetSubformValueTool extends AcfToolBase
{
	public function getName(): string { return 'set_acf_subform_value'; }

	public function getDescription(): string
	{
		return 'Fills in one row of a subform (repeatable) field that has Advanced Custom Fields fields inside, on one article, contact, user or category. Adds a row, changes values in it, or removes it: {"field_id": 9, "item_id": 12, "row": 2, "values": {"trailer": "https://vimeo.com/76979871"}}. Removing a row, or entries of a list in it, needs confirm: true. '
			. 'Needs Edit on the item (Edit Own is enough for its author) and Edit Custom Field Value on the field.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema($this->acfSubformArguments(), ['field_id', 'item_id', 'row']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return $this->acfSetSubformValue($arguments, $actor);
	}

	/** Values belong to items: what counts is the right to the item and the field. */
	protected function acfGate(User $actor): void {}
}
