<?php
/**
 * @package     MCP for CS Kunena SEO
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class CheckTopicsTool extends AbstractTool
{
	use KunenaSeoSupportTrait;

	public function getName(): string { return 'check_kunena_seo_topics'; }

	public function getDescription(): string
	{
		return 'Run the check_kunena_seo_page topic check on the newest approved topics (or a category\'s), one page at '
			. 'a time with a pause between, and summarise: how many pass, the problems found and which topics have '
			. 'them. Members-only topics answer 401/403 to a guest and are listed as not public, not as failures. '
			. 'limit 1-25, default 10.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'limit'       => ['type' => 'integer', 'description' => 'How many topics, 1-25. Default 10.'],
				'category_id' => ['type' => 'integer', 'description' => 'Only topics in this area.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->ksRequireManage($actor);

		$this->refuseUnknownArguments($arguments);

		if ($error = $this->ksCheck()) {
			return $error;
		}

		$limit = max(1, min(25, (int) ($arguments['limit'] ?? 10)));
		$query = $this->db->getQuery(true)
			->select($this->db->quoteName(['id', 'subject']))
			->from($this->db->quoteName('#__kunena_topics'))
			->where($this->db->quoteName('hold') . ' = 0')
			->where($this->db->quoteName('moved_id') . ' = 0')
			->order($this->db->quoteName('first_post_time') . ' DESC');

		if (!empty($arguments['category_id'])) {
			$query->where($this->db->quoteName('category_id') . ' = ' . (int) $arguments['category_id']);
		}

		$topics  = $this->db->setQuery($query, 0, $limit)->loadAssocList();
		$root    = $this->ksSiteRoot();
		$results = [];
		$tally   = [];
		$passed  = 0;
		$private = 0;

		foreach ($topics as $i => $topic) {
			if ($i > 0) {
				usleep(500_000);
			}

			$address = $this->ksTopicAddress((int) $topic['id']);

			try {
				$check = $this->ksInspect($this->ksFetch($root . '/' . $address), 'topic');
			} catch (\Throwable $e) {
				$results[] = ['topic_id' => (int) $topic['id'], 'error' => $this->exceptionTextForClient($e, $actor)];
				continue;
			}

			if ($check['status'] !== 200) {
				$private++;
				// No subject or address: a guest can't open it (members-only area,
				// unpublished area, or an error), and its subject may be private.
				$results[] = ['topic_id' => (int) $topic['id'], 'status' => $check['status'], 'not_public' => true];
				continue;
			}

			if ($check['ok']) {
				$passed++;
			}

			foreach ($check['issues'] as $issue) {
				$tally[$issue][] = (int) $topic['id'];
			}

			$results[] = [
				'topic_id'  => (int) $topic['id'],
				'subject'   => $topic['subject'],
				'url'       => $check['url'],
				'status'    => $check['status'],
				'canonical' => $check['canonical'],
				'ok'        => $check['ok'],
				'issues'    => $check['issues'],
			];
		}

		$problems = [];

		foreach ($tally as $issue => $ids) {
			$problems[] = ['issue' => $issue, 'topics' => $ids];
		}

		return ToolResult::json([
			'checked'    => \count($results),
			'passed'     => $passed,
			'not_public' => $private,
			'problems'   => $problems,
			'topics'     => $results,
		]);
	}
}
