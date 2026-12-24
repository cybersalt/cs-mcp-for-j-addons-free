<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Mapping;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\GsdToolBase;
use Joomla\CMS\User\User;

final class ListContentTypesTool extends GsdToolBase
{
	public function getName(): string { return 'list_gsd_content_types'; }

	public function getDescription(): string
	{
		return 'Lists the content types this edition of Google Structured Data offers (article; with Pro also product, event, recipe, FAQ and so on). With type it gives that type\'s fields: what each one takes, which are required and what a new item starts with; that differs per integration.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->gsSchema([
			'type'        => ['type' => 'string', 'description' => 'A content type, such as article.'],
			'integration' => ['type' => 'string', 'description' => 'What a new item starts with for this integration. Default content (Joomla articles).'],
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$types = $this->gsTypes();
		if (!isset($arguments['type'])) {
			return ToolResult::json([
				'edition' => $this->gsEdition(),
				'types'   => array_map(fn ($t) => ['type' => $t, 'label' => $this->gsTypeLabel($t)], $types),
				'fields'  => 'Send type to see the fields of one.',
			]);
		}
		$type   = $this->gsEnum($arguments['type'], 'type', $types);
		$plugin = isset($arguments['integration']) ? $this->gsEnum($arguments['integration'], 'integration', array_keys($this->gsIntegrations()), 'Only integrations that are on have sources.') : 'content';
		$fields = array_map(fn ($def) => $this->gsDescribeField($def, $this->gsSources($plugin)), $this->gsTypeFields($type) ?? []);
		if (isset($fields['inLanguage']['takes']['fixed'])) {
			$fields['inLanguage']['takes']['fixed'] .= '. That list holds countries; for a language use custom, such as {"custom": "en"}';
		}

		return ToolResult::json([
			'type'   => $type,
			'label'  => $this->gsTypeLabel($type),
			'fields' => $fields,
			'about'  => 'A field that takes an object gets its value one way: {"source": …}, {"custom": …}, {"fixed": …}, {"off": true} or {"unset": true}. With "unset" Google Structured Data uses what the integration has under that name, if anything.',
			'integration' => $plugin,
		]);
	}
}
