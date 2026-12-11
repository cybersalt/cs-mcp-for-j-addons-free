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
use Joomla\CMS\User\User;

/** The article editor's Topics field: exactly these topics for one article. */
final class SetArticleTopicsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use AssignmentSupportTrait;

	public function getName(): string { return 'set_cslearningloop_article_topics'; }

	public function getDescription(): string
	{
		return 'Set exactly which CS Learning Loop topics one article is in (the article editor\'s Topics field): '
			. 'topics not listed are removed, missing ones added; [] takes the article out of every topic. Without topic_ids '
			. 'it just returns the article\'s current topics. Needs edit rights on the article in Joomla\'s Articles.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_id' => ['type' => 'integer'],
				'topic_ids'  => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'The complete list. Omit to read.'],
			],
			'required'             => ['article_id'],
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

		$articleId = $this->requirePositiveInt($arguments, 'article_id');
		$current   = $this->cslArticleTopicIds([$articleId])[$articleId] ?? [];

		if (!\array_key_exists('topic_ids', $arguments)) {
			$this->cslRequire($actor, 'view');

			if (!isset($this->cslArticles([$articleId])[$articleId])) {
				throw new \InvalidArgumentException('Article ' . $articleId . ' does not exist.');
			}

			return ToolResult::json(['article_id' => $articleId, 'topics' => array_values($this->cslTopicsById($current))]);
		}

		$this->cslRequire($actor, 'write');

		$article = $this->cslEditableArticle($actor, $articleId);
		$wanted  = $this->cslIdList($arguments, 'topic_ids', false);
		$topics  = $this->cslTopicsById($wanted);
		$missing = array_values(array_diff($wanted, array_keys($topics)));

		if ($missing !== []) {
			throw new \InvalidArgumentException('No such topic: ' . implode(', ', $missing) . '. Nothing was changed.');
		}

		$fieldId = $this->cslFieldId('topics');
		$added   = [];
		$removed = [];

		foreach (array_diff($wanted, $current) as $topicId) {
			if ($this->cslAssign($fieldId, $articleId, $topicId)) {
				$added[] = $topicId;
			}
		}

		foreach (array_diff($current, $wanted) as $topicId) {
			if ($this->cslUnassign($fieldId, $articleId, $topicId) > 0) {
				$removed[] = $topicId;
			}
		}

		if ($added !== [] || $removed !== []) {
			$this->cslCleanCache();
		}

		$warnings = array_values(array_filter(array_map(fn (array $t): ?string => $this->cslUnpublishedWarning($t), $topics)));

		return ToolResult::json(array_filter([
			'ok'       => true,
			'article'  => ['id' => $articleId, 'title' => $article['title']],
			'added'    => $added,
			'removed'  => $removed,
			'topics'   => array_values($this->cslTopicsById($this->cslArticleTopicIds([$articleId])[$articleId] ?? [])),
			'warnings' => $warnings,
		], static fn ($v): bool => $v !== []));
	}
}
