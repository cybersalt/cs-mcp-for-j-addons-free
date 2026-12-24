<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Fields;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class UpdateFieldTool extends AcfToolBase
{
	public function getName(): string { return 'update_acf_field'; }

	public function getDescription(): string
	{
		return 'Changes an Advanced Custom Fields field: the options of its type, default value, custom CSS and layout override, and its title, label, description, group, categories, access and state. Only what you send changes; one wrong value and nothing is saved. Options as list_acf_field_types gives them for the type. '
			. 'Title, label, group, access and the like can also be changed on any other custom field that has publishing rules. For a field with dates in its rules use this tool, not MCP4J\'s update_custom_field, which moves the dates. '
			. 'Needs Edit on the field (Edit Own is enough for its creator), Edit State for the state, and confirm: true when the change shows values to more people.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema(['field_id' => ['type' => 'integer', 'description' => 'Id of the field (list_acf_fields).'],] + $this->acfFieldArguments(false), ['field_id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return $this->acfUpdateField($arguments, $actor);
	}
}
