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
use Joomla\Database\ParameterType;

/**
 * The Articles screen's drag-and-drop order, saved by CS Learning Loop's
 * own ArticlesModel::saveOrder() into #__cslearningloop_article_order. That order
 * is independent of Joomla's article ordering; topic pages (Options → Sort By
 * "CS Learning order"), topic quizzes in sequential mode and the picker use it.
 */
final class SetArticleOrderTool extends AbstractTool
{
	use CsLearningLoopBootTrait;

	public function getName(): string { return 'set_cslearningloop_article_order'; }

	public function getDescription(): string
	{
		return 'Set CS Learning Loop\'s own article order (the Articles screen\'s drag and drop; separate from Joomla\'s '
			. 'article ordering). Pass article ids first to last; they get positions start_at, start_at+1, … (default 1), the '
			. 'same numbering the screen sends. Topic pages sorted by "CS Learning order", sequential topic quizzes and the '
			. 'question picker follow it. Articles not listed keep their positions.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'start_at'    => ['type' => 'integer', 'description' => 'Position of the first article. Default 1.'],
			],
			'required'             => ['article_ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write');

		$ids      = $this->cslIdList($arguments, 'article_ids');
		$articles = $this->cslArticles($ids);
		$missing  = array_values(array_diff($ids, array_keys($articles)));

		if ($missing !== []) {
			throw new \InvalidArgumentException('No such article: ' . implode(', ', $missing) . '. Nothing was reordered.');
		}

		$start = $this->cslInt($arguments, 'start_at', 1, 1, 1000000);
		$order = range($start, $start + \count($ids) - 1);

		/** @var \Cybersalt\Component\CSLearningLoop\Administrator\Model\ArticlesModel $model */
		$model = $this->getModel(self::CSL_COMPONENT, 'Articles');
		$model->saveOrder($ids, $order);

		$this->cslCleanCache();

		$db     = $this->db;
		$stored = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['article_id', 'ordering']))
				->from($db->quoteName(self::CSL_ORDER))
				->whereIn($db->quoteName('article_id'), $ids, ParameterType::INTEGER)
		)->loadAssocList('article_id', 'ordering') ?: [];

		$out = [];

		foreach ($ids as $i => $id) {
			$out[] = ['id' => $id, 'title' => $articles[$id]['title'], 'ordering' => (int) ($stored[$id] ?? 0), 'verified' => (int) ($stored[$id] ?? -1) === $order[$i]];
		}

		return ToolResult::json(['ok' => !\in_array(false, array_column($out, 'verified'), true), 'order' => $out]);
	}
}
