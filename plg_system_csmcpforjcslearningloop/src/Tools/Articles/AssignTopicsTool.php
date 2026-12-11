<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Articles;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics\TopicSupportTrait;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\User\User;
use Joomla\String\StringHelper;

/**
 * The Articles screen's Batch → "Add to topic", including its "Create new
 * topic" choice with a description that can double as the meta description.
 * The new topic is saved through the Topic model (the batch inserts the row
 * by hand; the model also fills created/modified and checks the row).
 */
final class AssignTopicsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use TopicSupportTrait;
	use AssignmentSupportTrait;

	public function getName(): string { return 'assign_cslearningloop_topics'; }

	public function getDescription(): string
	{
		return 'Add articles to a CS Learning Loop topic (the Articles screen\'s batch "add"). Give topic_id, or '
			. 'new_topic_title (plus optional new_topic_description and use_description_as_meta) to create the topic first, '
			. 'as the batch\'s "Create new topic" does. Articles already in the topic are left alone. Only articles you may '
			. 'edit in Joomla\'s Articles are changed; others are listed as refused.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_ids'             => ['type' => 'array', 'items' => ['type' => 'integer']],
				'topic_id'                => ['type' => 'integer', 'description' => 'An existing topic.'],
				'new_topic_title'         => ['type' => 'string', 'description' => 'Create this topic and add the articles to it (instead of topic_id).'],
				'new_topic_description'   => ['type' => 'string', 'description' => 'Description for the new topic (HTML, filtered).'],
				'use_description_as_meta' => ['type' => 'boolean', 'description' => 'Also use the description, without HTML, as the new topic\'s meta description (first 300 characters).'],
			],
			'required'             => ['article_ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		// Not idempotent: with new_topic_title a second call refuses or creates another topic.
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write');

		$ids     = $this->cslIdList($arguments, 'article_ids');
		$hasId   = isset($arguments['topic_id']);
		$newName = trim((string) ($arguments['new_topic_title'] ?? ''));

		if ($hasId === ($newName !== '')) {
			throw new \InvalidArgumentException('Give either topic_id or new_topic_title, not both and not neither.');
		}

		$split   = $this->cslSplitEditable($actor, $ids);
		$fieldId = $this->cslFieldId('topics');

		if ($split['allowed'] === []) {
			return ToolResult::json([
				'ok'      => false,
				'error'   => 'None of these articles can be changed by you; nothing was done.',
				'refused' => $split['refused'],
				'missing' => $split['missing'],
			], true);
		}

		$created = null;

		if ($newName !== '') {
			$this->cslRequire($actor, 'core.create');

			$data = $this->cslTopicData(array_filter([
				'title'       => $newName,
				'description' => $arguments['new_topic_description'] ?? null,
			], static fn ($v): bool => $v !== null), []);

			if ($this->cslBool($arguments, 'use_description_as_meta', false) && ($data['description'] ?? '') !== '') {
				$data['metadesc'] = StringHelper::substr(trim(strip_tags($data['description'])), 0, 300);
			}

			$alias = OutputFilter::stringURLSafe($data['title']);

			if ($alias !== '') {
				$data['alias'] = $this->cslUniqueAlias($alias);
			}

			$data += ['id' => 0, 'state' => 1, 'parent_id' => 0, 'language' => '*'];
			$row     = $this->cslSaveTopic($data, $actor);
			$topic   = ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'state' => (int) $row['state']];
			$created = $topic;
		} else {
			$topicId = $this->requirePositiveInt($arguments, 'topic_id');
			$topic   = $this->cslTopicsById([$topicId])[$topicId] ?? null;

			if ($topic === null) {
				throw new \InvalidArgumentException('Topic ' . $topicId . ' does not exist. Nothing was changed.');
			}
		}

		$added   = [];
		$already = [];

		foreach (array_keys($split['allowed']) as $articleId) {
			if ($this->cslAssign($fieldId, $articleId, $topic['id'])) {
				$added[] = $articleId;
			} else {
				$already[] = $articleId;
			}
		}

		$this->cslCleanCache();

		return ToolResult::json(array_filter([
			'ok'             => true,
			'topic'          => $topic,
			'created_topic'  => $created !== null,
			'added'          => $added,
			'already_in'     => $already,
			'refused'        => $split['refused'],
			'missing'        => $split['missing'],
			'warning'        => $this->cslUnpublishedWarning($topic),
		], static fn ($v): bool => $v !== null && $v !== []));
	}
}
