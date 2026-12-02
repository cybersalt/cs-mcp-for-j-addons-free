<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\Questions;

\defined('_JEXEC') or die;

/** The question input schema and the all-or-nothing check of a batch of new questions. */
trait QuestionInputTrait
{
	/** JSON schema of one question (keys as stored by the Quiz Questions subform). */
	protected function cslQuestionSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'question_type'       => ['type' => 'string', 'enum' => ['multiple_choice', 'true_false', 'best_answer', 'fill_blank'], 'description' => 'Default multiple_choice.'],
				'question_text'       => ['type' => 'string'],
				'question_image'      => ['type' => 'string', 'description' => 'Optional image path, e.g. images/quiz/q1.png.'],
				'option_a'            => ['type' => 'string'],
				'option_b'            => ['type' => 'string'],
				'option_c'            => ['type' => 'string'],
				'option_d'            => ['type' => 'string'],
				'correct_answers'     => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['a', 'b', 'c', 'd']], 'description' => 'multiple_choice: every right letter.'],
				'correct_answer'      => ['type' => 'string', 'description' => 'best_answer: one letter a-d. true_false: "true" or "false".'],
				'correct_answer_text' => ['type' => 'string', 'description' => 'fill_blank: the expected answer.'],
				'explanation'         => ['type' => 'string', 'description' => 'Shown after answering (when Options → Show Correct Answers is on).'],
			],
			'required'             => ['question_text'],
			'additionalProperties' => false,
		];
	}

	/**
	 * Check every new question; refuse the lot when any is wrong, and refuse a
	 * question whose text is already in the article or earlier in the batch.
	 *
	 * @param array<int,mixed>                 $input
	 * @param array<int,array<string,mixed>>   $existing stored rows
	 * @return array<int,array<string,mixed>>  rows ready to store (no question_id yet)
	 */
	protected function cslCheckNewQuestions(array $input, array $existing): array
	{
		$seen = [];

		foreach ($existing as $i => $row) {
			$seen[$this->cslNormalText((string) ($row['question_text'] ?? ''))] = 'question ' . ($i + 1) . ' of the article';
		}

		$errors = [];
		$rows   = [];

		foreach (array_values($input) as $n => $question) {
			$label = 'question ' . ($n + 1);

			if (!\is_array($question)) {
				$errors[] = $label . ': must be an object.';
				continue;
			}

			unset($question['question_id']);

			try {
				$row  = $this->cslNormaliseQuestion($question, null, $label);
				$text = $this->cslNormalText($row['question_text']);

				if (isset($seen[$text])) {
					throw new \InvalidArgumentException($label . ': same text as ' . $seen[$text] . '; the quiz would ask it only once.');
				}

				$seen[$text]       = 'new ' . $label;
				$row['question_id'] = '';
				$rows[]            = $row;
			} catch (\InvalidArgumentException $e) {
				$errors[] = $e->getMessage();
			}
		}

		if ($errors !== []) {
			throw new \InvalidArgumentException('Nothing was saved. ' . implode(' | ', $errors));
		}

		return $rows;
	}
}
