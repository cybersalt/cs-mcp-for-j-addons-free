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

final class GetFieldTool extends AcfToolBase
{
	public function getName(): string { return 'get_acf_field'; }

	public function getDescription(): string
	{
		return 'Shows one Advanced Custom Fields field in full: the options of its type in the shape update_acf_field takes, default value, custom CSS, layout override, categories, access, and what keeps it from working.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema(['field_id' => ['type' => 'integer', 'description' => 'Id of the field (list_acf_fields).'],], ['field_id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		return ToolResult::json(['field' => $this->acfFieldFull($actor, $this->acfRequireField($actor, $arguments['field_id']))]);
	}
}
