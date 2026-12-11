<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Pro;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\AttemptHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts\AttemptSupportTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The Written Answers screen's Right / Wrong buttons (ReviewController::mark):
 * only an answer still waiting can be marked, once; then the attempt's score,
 * pending count and result are worked out again by AttemptHelper::recalculate.
 */
final class MarkWrittenAnswersTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use AttemptSupportTrait;
	use ProSupportTrait;

	private const MAX_MARKS = 100;

	public function getName(): string { return 'mark_cslearningloop_written_answers'; }

	public function getDescription(): string
	{
		return 'Mark learners\' essay answers right or wrong, as the Right / Wrong buttons on CS Learning Loop Pro\'s Written '
			. 'Answers screen do. Each mark names attempt_id and answer_n from list_cslearningloop_written_answers and a verdict; up to '
			. '100 per call, each saved or refused on its own. Only an answer still waiting can be marked, and only once (the screen '
			. 'has no undo). The attempt\'s score and passed / not passed are then worked out again, so the learner\'s dashboard '
			. 'changes. Needs CS Learning Loop Pro\'s Access Administration Interface and Mark Written Answers permissions.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'marks' => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'attempt_id' => ['type' => 'integer'],
							'answer_n'   => ['type' => 'integer', 'description' => 'The answer\'s number in the attempt, as list_cslearningloop_written_answers gives it (1 = first).'],
							'verdict'    => ['type' => 'string', 'enum' => ['right', 'wrong']],
						],
						'required'             => ['attempt_id', 'answer_n', 'verdict'],
						'additionalProperties' => false,
					],
				],
			],
			'required'             => ['marks'],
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
		if ($error = $this->cslCheck() ?? $this->cslAttemptsCheck()) {
			return $error;
		}

		$this->cslRefuseUnknownArguments($arguments, true);
		$this->cslRequireProComponent('Marking written answers');
		$this->cslRequireProAccess($actor, 'cslearninglooppro.review');

		if (!method_exists(AttemptHelper::class, 'recalculate')) {
			throw new \RuntimeException('This CS Learning Loop has no AttemptHelper::recalculate(), which marking needs to work the score out again. Update CS Learning Loop. Nothing was saved.');
		}

		$marks = $arguments['marks'] ?? null;

		if (!\is_array($marks) || $marks === [] || !array_is_list($marks)) {
			throw new \InvalidArgumentException('Nothing was saved. marks must be a non-empty list of {attempt_id, answer_n, verdict}.');
		}

		if (\count($marks) > self::MAX_MARKS) {
			throw new \InvalidArgumentException('Nothing was saved. At most ' . self::MAX_MARKS . ' marks per call; got ' . \count($marks) . '.');
		}

		$db       = $this->db;
		$now      = Factory::getDate()->toSql();
		$results  = [];
		$attempts = [];

		foreach ($marks as $i => $mark) {
			$result = ['mark' => $i + 1];

			try {
				if (!\is_array($mark) || array_diff(array_keys($mark), ['attempt_id', 'answer_n', 'verdict']) !== []) {
					throw new \InvalidArgumentException('each mark has exactly attempt_id, answer_n and verdict.');
				}

				$attemptId = $this->requirePositiveInt($mark, 'attempt_id');
				$n         = $this->requirePositiveInt($mark, 'answer_n') - 1;
				$verdict   = $mark['verdict'] ?? null;

				if (!\in_array($verdict, ['right', 'wrong'], true)) {
					throw new \InvalidArgumentException('verdict must be "right" or "wrong".');
				}

				$result += ['attempt_id' => $attemptId, 'answer_n' => $n + 1, 'verdict' => $verdict];

				// Read fresh each time: an earlier mark in this call may have changed the same attempt.
				$row = $db->setQuery(
					$db->createQuery()
						->select($db->quoteName(['id', 'answers']))
						->from($db->quoteName(self::CSL_ATTEMPTS))
						->where($db->quoteName('id') . ' = :id')
						->bind(':id', $attemptId, ParameterType::INTEGER)
				)->loadObject();

				$answers = $row ? json_decode((string) $row->answers, true) : null;

				if (!\is_array($answers) || !\is_array($answers[$n] ?? null) || !\array_key_exists('correct', $answers[$n]) || $answers[$n]['correct'] !== null) {
					throw new \InvalidArgumentException('that answer has already been marked or does not exist (list_cslearningloop_written_answers lists the ones waiting).');
				}

				$answers[$n]['correct']     = $verdict === 'right';
				$answers[$n]['reviewed_by'] = (int) $actor->id;
				$answers[$n]['reviewed']    = $now;

				$update = (object) ['id' => $attemptId, 'answers' => json_encode($answers)];
				$db->updateObject(self::CSL_ATTEMPTS, $update, 'id');
				AttemptHelper::recalculate($db, $attemptId);

				$result['saved']      = true;
				$attempts[$attemptId] = true;
			} catch (\InvalidArgumentException $e) {
				$result['saved'] = false;
				$result['error'] = $e->getMessage();
			}

			$results[] = $result;
		}

		// The attempts as they stand now: score, pending, passed.
		$after = [];

		if ($attempts !== []) {
			foreach ($db->setQuery(
				$db->createQuery()
					->select($db->quoteName(['id', 'score', 'total', 'percentage', 'pending', 'passed']))
					->from($db->quoteName(self::CSL_ATTEMPTS))
					->whereIn($db->quoteName('id'), array_keys($attempts), ParameterType::INTEGER)
			)->loadAssocList() ?: [] as $a) {
				$after[] = [
					'attempt_id'    => (int) $a['id'],
					'score'         => (int) $a['score'],
					'total'         => (int) $a['total'],
					'percentage'    => (float) $a['percentage'],
					'still_waiting' => (int) $a['pending'],
					'passed'        => (int) $a['passed'] === 1,
				];
			}
		}

		$saved = \count(array_filter($results, static fn (array $r): bool => $r['saved']));

		return ToolResult::json([
			'ok'       => $saved === \count($results),
			'saved'    => $saved,
			'refused'  => \count($results) - $saved,
			'marks'    => $results,
			'attempts' => $after,
		], $saved === 0);
	}
}
