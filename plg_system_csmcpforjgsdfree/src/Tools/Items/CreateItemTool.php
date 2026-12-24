<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\GsdToolBase;
use Joomla\CMS\User\User;

final class CreateItemTool extends GsdToolBase
{
	public function getName(): string { return 'create_gsd_item'; }

	public function getDescription(): string
	{
		return 'Creates a Google Structured Data item that adds article markup (Article, NewsArticle, BlogPosting or TechArticle) to Joomla articles. Without fields it takes headline, description, image, author and dates from the article, as a new item in Google Structured Data does. '
			. 'It starts unpublished. Without rules it is for every article. A published item that prints an email address, login name or telephone number (such as user.email) needs confirm: true. Example for one category: {"title": "News", "fields": {"type": "NewsArticle"}, "rules": {"category": {"show": "only", "ids": [8], "children": "also"}}}. Other content types and integrations: create_gsd_pro_item of the Pro add-on.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->gsSchema(['state' => ['type' => 'string', 'enum' => ['unpublished', 'published'], 'description' => 'Default unpublished. published needs the Edit State permission.']] + $this->gsItemSchema(), ['title']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		if (!isset($this->gsIntegrations()['content'])) {
			$this->gsBad('The integration content is switched off. set_gsd_integration switches it on.');
		}

		return ToolResult::json($this->gsCreate($arguments, $actor, 'article', 'content', 'article'));
	}
}
