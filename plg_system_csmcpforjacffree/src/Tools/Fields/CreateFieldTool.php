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

final class CreateFieldTool extends AcfToolBase
{
	public function getName(): string { return 'create_acf_field'; }

	public function getDescription(): string
	{
		return 'Creates a custom field of an Advanced Custom Fields type, with every option checked: {"type": "video", "title": "Trailer", "options": {"provider": "Vimeo"}}. Types and options of the free edition; see list_acf_field_types. '
			. 'Needs Access Administration Interface and Create on the component, and Edit State to publish it. update_acf_field changes a field afterwards, its title, group, access and state too.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema([
			'type'            => ['type' => 'string', 'description' => 'The type, such as "map" or "acfvideo".'],
			'name'            => ['type' => 'string', 'description' => 'Name for code and layouts, lower case with hyphens. Default: made from the title.'],
			'context'         => ['type' => 'string', 'description' => 'What it is for: com_content.article (default), com_contact.contact, com_users.user, com_content.categories, …'],
			'only_in_subform' => ['type' => 'boolean', 'description' => 'true for a field that is only used inside a subform (repeatable) field.'],
		] + $this->acfFieldArguments(true), ['type', 'title']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return $this->acfCreateField($arguments, $actor);
	}
}
