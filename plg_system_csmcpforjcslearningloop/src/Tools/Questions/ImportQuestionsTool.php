<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuestionSupportTrait;
use Joomla\CMS\User\User;

/**
 * The article editor's "Paste All Questions" button, with its text format
 * parsed the way media/js/article-edit.js parses it (QuestionSupportTrait::
 * cslParsePaste), then checked like any other new question.
 */
final class ImportQuestionsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;
	use QuestionInputTrait;

	public function getName(): string { return 'import_cslearningloop_quiz_questions'; }

	public function getDescription(): string
	{
		return 'Add quiz questions to an article from text in the article editor\'s "Paste All Questions" format: blocks '
			. 'starting "Question Type: Multiple Choice | Best Answer | True or False | Fill in the Blank", then the question, '
			. 'options "A) …" to "D) …", "Answer: A, C" (or "Answer: B", or "Answer: some text" for fill in the blank) and '
			. 'optional "Explanation: …". mode append (default) adds them; replace swaps all of the article\'s questions '
			. '(removing replaced ones from topic picks). dry_run shows what would be imported. All-or-nothing. Needs edit '
			. 'rights on the article.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_id' => ['type' => 'integer'],
				'text'       => ['type' => 'string', 'description' => 'The questions in the Paste All Questions format.'],
				'mode'       => ['type' => 'string', 'enum' => ['append', 'replace']],
				'dry_run'    => ['type' => 'boolean'],
			],
			'required'             => ['article_id', 'text'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write');

		$articleId = $this->requirePositiveInt($arguments, 'article_id');
		$article   = $this->cslEditableArticle($actor, $articleId, 'questions');
		$text      = (string) ($arguments['text'] ?? '');
		$dryRun    = $this->cslBool($arguments, 'dry_run', false);
		$mode      = (string) ($arguments['mode'] ?? 'append');

		if (!\in_array($mode, ['append', 'replace'], true)) {
			throw new \InvalidArgumentException('mode must be append or replace.');
		}

		if (\strlen($text) > 500000) {
			throw new \InvalidArgumentException('text is over 500 KB; import it in parts.');
		}

		$parsed = $this->cslParsePaste($text);

		if ($parsed === []) {
			throw new \InvalidArgumentException('No question found in the text. Each block needs a question line, e.g. '
				. "\"Question Type: Multiple Choice\\nWhich are fruits?\\nA) Apple\\nB) Carrot\\nC) Banana\\nAnswer: A, C\". Nothing was saved.");
		}

		// A dry run reads the rows as stored: numbering them (assignQuestionIds) would write.
		$rows = $dryRun ? $this->cslStoredQuestions($articleId) : $this->cslNumberedQuestions($articleId);
		$new  = $this->cslCheckNewQuestions($parsed, $mode === 'replace' ? [] : $rows);

		if ($dryRun) {
			return ToolResult::json([
				'ok'        => true,
				'dry_run'   => true,
				'mode'      => $mode,
				'would_add' => array_map(fn (array $r, int $i): array => $this->cslQuestionView($r, $i + 1, true), $new, array_keys($new)),
				'would_remove' => $mode === 'replace' ? \count($rows) : 0,
			]);
		}

		$replaced = $mode === 'replace' ? $rows : [];
		$stored   = $this->cslWriteQuestions($articleId, $mode === 'replace' ? $new : array_merge($rows, $new), $actor);
		$topics   = $this->cslRemovePicks(array_map(static fn (array $r): string => $articleId . ':' . $r['question_id'], $replaced));
		$offset   = $mode === 'replace' ? 0 : \count($rows);
		$imported = [];

		foreach (\array_slice($stored, $offset) as $i => $row) {
			$imported[] = $this->cslQuestionView($row, $offset + $i + 1, true);
		}

		return ToolResult::json(array_filter([
			'ok'                   => true,
			'article'              => ['id' => $articleId, 'title' => $article['title']],
			'mode'                 => $mode,
			'imported'             => $imported,
			'replaced'             => \count($replaced),
			'unpicked_from_topics' => $topics,
			'total_questions'      => \count($stored),
		], static fn ($v): bool => $v !== [] && $v !== 0));
	}
}
