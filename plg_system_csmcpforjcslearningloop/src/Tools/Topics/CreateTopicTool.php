<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\User\User;

/** Topics → New, and the article editor's Quick Create Topic (which refuses a title that exists). */
final class CreateTopicTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use TopicSupportTrait;

	public function getName(): string { return 'create_cslearningloop_topic'; }

	public function getDescription(): string
	{
		return 'Create a CS Learning Loop topic, saved through its own Topic model. Only title is required; every other '
			. 'field of the topic form can be set too (see get_cslearningloop_topic). Refuses a title that already exists (like '
			. 'Quick Create Topic in the article editor) unless allow_duplicate_title is true, and makes the alias unique. '
			. 'Published by default.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => $this->cslTopicProperties() + [
				'allow_duplicate_title' => ['type' => 'boolean', 'description' => 'Create even when a topic with this title exists. Default false.'],
			],
			'required'             => ['title'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write', 'core.create');

		$data = $this->cslTopicData($arguments, []);

		if (!isset($data['title'])) {
			throw new \InvalidArgumentException('title is required.');
		}

		$db       = $this->db;
		$existing = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['id', 'title', 'state']))
				->from($db->quoteName(self::CSL_TOPICS))
				->where('LOWER(' . $db->quoteName('title') . ') = LOWER(:title)')
				->bind(':title', $data['title'])
		)->loadAssoc();

		if ($existing && !$this->cslBool($arguments, 'allow_duplicate_title', false)) {
			return ToolResult::json([
				'ok'       => false,
				'error'    => 'A topic with this title already exists, so nothing was created (Quick Create Topic refuses it too). '
					. 'Use it, or pass allow_duplicate_title: true.',
				'existing' => $existing,
			], true);
		}

		$alias = $data['alias'] ?? OutputFilter::stringURLSafe($data['title']);

		// A title with nothing URL-safe in it: TopicTable::check() falls back to a date alias.
		if ($alias !== '') {
			$data['alias'] = $this->cslUniqueAlias($alias);
		}

		$data['state']     = $data['state'] ?? 1;
		$data['parent_id'] = $data['parent_id'] ?? 0;
		$data['language']  = $data['language'] ?? '*';
		$data['id']        = 0;

		$row = $this->cslSaveTopic($data, $actor);

		return ToolResult::json(['ok' => true, 'topic' => $this->cslTopicView($row)] + (isset($row['_warning']) ? ['warning' => $row['_warning']] : []));
	}
}
