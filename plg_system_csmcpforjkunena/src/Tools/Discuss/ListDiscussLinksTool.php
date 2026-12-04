<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Discuss;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

final class ListDiscussLinksTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_discuss_links'; }

	public function getDescription(): string
	{
		return 'List Kunena Discuss links (article → forum topic, #__kunenadiscuss) with each article\'s title and state and each '
			. 'topic\'s category, state and post count; flags links to a missing or hidden topic (those article pages can fail). '
			. 'With article_category_id, also lists that category\'s published articles that have NO thread yet. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_category_id' => ['type' => 'integer', 'description' => 'Joomla article category: also list its published articles without a thread.'],
				'article_id'          => ['type' => 'integer', 'description' => 'Only this article.'],
			],
			'additionalProperties' => false,
		];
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

		if (!$this->kuTableExists('kunenadiscuss')) {
			return ToolResult::json(['count' => 0, 'links' => [], 'note' => 'No #__kunenadiscuss table: Kunena Discuss has never run on this site.']);
		}

		$db    = $this->db;
		$where = !empty($arguments['article_id']) ? ' WHERE d.content_id = ' . (int) $arguments['article_id'] : '';
		$rows  = $db->setQuery(
			'SELECT d.content_id, d.thread_id, c.title, c.state, c.catid, t.category_id, t.hold, t.moved_id, t.posts, t.subject, kc.name AS forum_category'
			. ' FROM ' . $db->quoteName('#__kunenadiscuss') . ' d'
			. ' LEFT JOIN ' . $db->quoteName('#__content') . ' c ON c.id = d.content_id'
			. ' LEFT JOIN ' . $db->quoteName('#__kunena_topics') . ' t ON t.id = d.thread_id'
			. ' LEFT JOIN ' . $db->quoteName('#__kunena_categories') . ' kc ON kc.id = t.category_id'
			. $where . ' ORDER BY d.content_id'
		)->loadAssocList() ?: [];

		$links = array_map(function (array $r): array {
			$problem = null;

			if ($r['category_id'] === null) {
				$problem = 'topic missing';
			} elseif ((int) $r['hold'] !== 0 && !(int) $r['moved_id']) {
				$problem = 'topic is ' . $this->kuHoldLabel((int) $r['hold']) . ': the article page can return a 500 error';
			} elseif ($r['title'] === null) {
				$problem = 'article missing';
			}

			return [
				'article'  => ['id' => (int) $r['content_id'], 'title' => $r['title'], 'state' => $r['state'] !== null ? (int) $r['state'] : null, 'catid' => $r['catid'] !== null ? (int) $r['catid'] : null],
				'topic'    => ['id' => (int) $r['thread_id'], 'subject' => $r['subject'], 'category_id' => $r['category_id'] !== null ? (int) $r['category_id'] : null, 'category' => $r['forum_category'], 'posts' => $r['posts'] !== null ? (int) $r['posts'] : null, 'moved_to' => (int) $r['moved_id'] ?: null],
				'problem'  => $problem,
			];
		}, $rows);

		$without = null;

		if (!empty($arguments['article_category_id'])) {
			$without = $db->setQuery(
				'SELECT c.id, c.title, c.publish_up FROM ' . $db->quoteName('#__content') . ' c LEFT JOIN ' . $db->quoteName('#__kunenadiscuss') . ' d ON d.content_id = c.id'
				. ' WHERE c.catid = ' . (int) $arguments['article_category_id'] . ' AND c.state = 1 AND d.content_id IS NULL ORDER BY c.publish_up DESC'
			)->loadAssocList() ?: [];
			$without = array_map(static fn (array $a): array => ['id' => (int) $a['id'], 'title' => (string) $a['title'], 'published' => (string) $a['publish_up']], $without);
		}

		return ToolResult::json([
			'count'                   => \count($links),
			'problems'                => \count(array_filter($links, static fn (array $l): bool => $l['problem'] !== null)),
			'links'                   => $links,
			'articles_without_thread' => $without,
		]);
	}
}
