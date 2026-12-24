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

final class SetValueTool extends AcfToolBase
{
	public function getName(): string { return 'set_acf_value'; }

	public function getDescription(): string
	{
		return 'Fills in a field of Advanced Custom Fields on one article, contact, user or category, checked and stored in the format of its type. list_acf_field_types says how the value of each type looks, list_acf_value_choices what the field offers. "" empties it. Taking entries out of a list, such as markers or articles, or changing them needs confirm: true. '
			. 'Examples: a map {"field_id": 7, "item_id": 12, "value": [{"latitude": 49.28, "longitude": -123.12, "label": "Office"}]}; a link {"value": {"url": "https://example.com", "text": "Read more"}}. '
			. 'Needs Edit on the item (Edit Own is enough for its author) and Edit Custom Field Value on the field.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema(['field_id' => ['type' => 'integer', 'description' => 'Id of the field (list_acf_fields).'],'item_id' => ['type' => 'integer', 'description' => 'Id of the article, contact, user or category the field is on.'],'value' => ['description' => 'The new value; replaces the one there is.'], 'confirm' => $this->acfConfirmSchema('which entries of a list would go')], ['field_id', 'item_id', 'value']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return $this->acfSetValue($arguments, $actor);
	}

	/** Values belong to items: what counts is the right to the item and the field. */
	protected function acfGate(User $actor): void {}
}
