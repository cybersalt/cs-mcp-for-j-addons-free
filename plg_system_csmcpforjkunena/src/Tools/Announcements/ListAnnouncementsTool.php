<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Announcements;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

final class ListAnnouncementsTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_announcements'; }

	public function getDescription(): string
	{
		return 'List Kunena\'s forum announcements (the banner announcements, not topics in an Announcements category): title, '
			. 'short and full text, author, created, publish up/down, published, show-date flag. Read-only.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['published_only' => ['type' => 'boolean']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor);

		$rows = $this->db->setQuery(
			'SELECT * FROM ' . $this->db->quoteName('#__kunena_announcement') . (!empty($arguments['published_only']) ? ' WHERE published = 1' : '') . ' ORDER BY ordering, id DESC'
		)->loadAssocList() ?: [];

		return ToolResult::json([
			'count'         => \count($rows),
			'announcements' => array_map(static fn (array $r): array => [
				'id' => (int) $r['id'], 'title' => (string) $r['title'], 'sdescription' => (string) $r['sdescription'], 'description' => (string) $r['description'],
				'created_by' => (int) $r['created_by'], 'created' => (string) $r['created'], 'published' => (int) $r['published'],
				'publish_up' => (string) $r['publish_up'], 'publish_down' => $r['publish_down'] !== '1000-01-01 00:00:00' ? (string) $r['publish_down'] : null,
				'showdate' => (bool) $r['showdate'], 'ordering' => (int) $r['ordering'],
			], $rows),
		]);
	}
}
