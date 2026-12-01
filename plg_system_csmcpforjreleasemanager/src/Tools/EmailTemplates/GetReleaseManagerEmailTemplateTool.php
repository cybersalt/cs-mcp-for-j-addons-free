<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\EmailTemplates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\ReleaseManagerTrait;
use Joomla\CMS\User\User;

final class GetReleaseManagerEmailTemplateTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'get_release_manager_email_template'; }

	public function getDescription(): string
	{
		return 'Read one Release Manager email template, by id or template_key: subject, HTML body, state and the {placeholders} '
			. 'the body uses (Release Manager fills them in when it sends, e.g. {store_name}, {renewal_url}).';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'id'           => ['type' => 'integer', 'minimum' => 1],
				'template_key' => ['type' => 'string'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($refusal = $this->requireReleaseManager($actor)) {
			return $refusal;
		}

		$row = $this->csrmEmailTemplate($arguments);

		if (\is_string($row)) {
			return ToolResult::error($row);
		}

		preg_match_all('/\{([a-z0-9_]+)\}/i', $row['subject'] . ' ' . $row['body_html'], $m);
		$row['placeholders'] = array_values(array_unique($m[0]));

		return ToolResult::json($row);
	}
}
