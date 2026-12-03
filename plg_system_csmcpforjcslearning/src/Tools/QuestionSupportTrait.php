<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools;

\defined('_JEXEC') or die;

use CSLearning\Component\CSLearning\Administrator\Helper\QuizHelper;
use Joomla\CMS\Filter\InputFilter;
use Joomla\Database\ParameterType;
use Joomla\String\StringHelper;

/**
 * Reading, checking and writing an article's quiz questions.
 *
 * ---------------------------------------------------------------------------
 * THE STORED SHAPE IS THE SUBFORM'S
 * ---------------------------------------------------------------------------
 *
 * The Quiz Questions field is a repeatable subform (plugins/system/cslearning/
 * forms/quiz_question.xml). Joomla stores it as one JSON object whose keys are
 * "cslearning-quiz-questions0", "…1", in display order, each row holding
 * question_id, question_type, question_text, question_image, option_a–d,
 * correct_answer, correct_answers (Multiple Choice, 3.0.0), correct_answer_text
 * and explanation. Writes keep that shape exactly, so the article editor opens
 * a question written here the same as one typed in.
 *
 * ---------------------------------------------------------------------------
 * EACH TYPE'S ANSWER, AS QuizGrader MARKS IT
 * ---------------------------------------------------------------------------
 *
 *   multiple_choice  correct_answers: every right letter; the learner must tick
 *                    exactly these. correct_answer keeps the first, as the
 *                    editor script does for older code.
 *   best_answer      correct_answer: one letter.
 *   true_false       correct_answer: "true" or "false"; options are unused.
 *   fill_blank       correct_answer_text, compared trimmed and case-insensitive.
 *
 * A right answer must point at an option that has text, or the learner could
 * never pick it. Text goes through Joomla's default form filter (no HTML), as
 * the subform's textarea and text fields have no filter of their own.
 *
 * CS Continuous Learning Pro adds question types whose data lives in pro_*
 * keys (CSL_PRO_KEYS). They can be written only while Pro is on, and whether
 * one is complete is what Pro's own type says (QuizHelper::prepareQuestions
 * leaves incomplete ones out).
 */
trait QuestionSupportTrait
{
	private const CSL_ROW_PREFIX = 'cslearning-quiz-questions';

	private const CSL_TYPES = ['multiple_choice', 'true_false', 'best_answer', 'fill_blank'];

	/** CS Continuous Learning Pro's fields, by whether they give the answer away. */
	private const CSL_PRO_KEYS = [
		'pro_items', 'pro_pairs', 'pro_number', 'pro_tolerance', 'pro_unit', 'pro_model_answer',
		'pro_image_a', 'pro_image_b', 'pro_image_c', 'pro_image_d', 'pro_hotspot_image', 'pro_hotspot_area',
	];

	private const CSL_PRO_PUBLIC_KEYS = ['pro_unit', 'pro_image_a', 'pro_image_b', 'pro_image_c', 'pro_image_d', 'pro_hotspot_image'];

	/** What each Pro type needs, for error messages. */
	private const CSL_PRO_NEEDS = [
		'ordering'      => 'pro_items: at least two items, one per line (or a list), in the right order',
		'matching'      => 'pro_pairs: at least two pairs, one "Left = Right" per line (or a list of {left, right})',
		'numeric'       => 'pro_number: the right number; optional pro_tolerance (give or take) and pro_unit',
		'image_answers' => 'option_a–option_d as captions with pro_image_a–pro_image_d pictures (at least two), and correct_answers',
		'essay'         => 'only question_text; optional pro_model_answer (what a good answer covers, shown to whoever marks it)',
		'hotspot'       => 'pro_hotspot_image (the picture) and pro_hotspot_area "x,y,w,h" in percent of the picture',
	];

	private const CSL_LETTERS = ['a', 'b', 'c', 'd'];

	/** Keys a question may be given. */
	private const CSL_QUESTION_KEYS = [
		'question_type', 'question_text', 'question_image', 'option_a', 'option_b', 'option_c', 'option_d',
		'correct_answer', 'correct_answers', 'correct_answer_text', 'explanation',
	];

	private const CSL_MAX_TEXT = 5000;

	/** The subform sets no maximum; this only stops a runaway call. QuizGrader marks up to 500 per quiz. */
	private const CSL_MAX_QUESTIONS = 200;

	/**
	 * The stored rows of an article, in order (row keys dropped).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function cslStoredQuestions(int $articleId): array
	{
		$value = $this->cslFieldValue($this->cslFieldId('questions'), $articleId);
		$rows  = json_decode((string) $value, true);

		if (!\is_array($rows)) {
			return [];
		}

		return array_values(array_filter($rows, 'is_array'));
	}

	/**
	 * The stored rows after every row has a question id (CS Learning's own
	 * numbering), so a write can address each question by id.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function cslNumberedQuestions(int $articleId): array
	{
		QuizHelper::assignQuestionIds($this->db, $articleId);

		return $this->cslStoredQuestions($articleId);
	}

	/** Position (0-based) of a question id in the rows, or an exception listing the ids. */
	protected function cslQuestionIndex(array $rows, string $questionId, int $articleId): int
	{
		foreach ($rows as $i => $row) {
			if ((string) ($row['question_id'] ?? '') === $questionId) {
				return $i;
			}
		}

		throw new \InvalidArgumentException('Article ' . $articleId . ' has no question "' . $questionId . '". Its question ids: '
			. (implode(', ', array_map(static fn (array $r): string => (string) ($r['question_id'] ?? ''), $rows)) ?: 'none') . '.');
	}

	/**
	 * Store the rows as the subform would, give new rows a question id through
	 * CS Learning's own QuizHelper, and return the stored rows.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 * @return array<int,array<string,mixed>>
	 */
	protected function cslWriteQuestions(int $articleId, array $rows): array
	{
		$rows = array_values($rows);

		if (\count($rows) > self::CSL_MAX_QUESTIONS) {
			throw new \InvalidArgumentException('These tools keep an article to ' . self::CSL_MAX_QUESTIONS . ' questions; this would make '
				. \count($rows) . '. Nothing was saved.');
		}

		$fieldId = $this->cslFieldId('questions');

		if ($rows === []) {
			$this->cslSetFieldValue($fieldId, $articleId, null);

			return [];
		}

		$keyed = [];

		foreach ($rows as $i => $row) {
			$keyed[self::CSL_ROW_PREFIX . $i] = $row;
		}

		$this->cslSetFieldValue($fieldId, $articleId, (string) json_encode($keyed));
		QuizHelper::assignQuestionIds($this->db, $articleId);
		$this->cslCleanCache();

		return $this->cslStoredQuestions($articleId);
	}

	/**
	 * A question for output. The answer key only when $answers is true.
	 *
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	protected function cslQuestionView(array $row, int $position, bool $answers): array
	{
		$type = (string) ($row['question_type'] ?? '');
		$type = $type === '' ? 'multiple_choice' : $type;
		$pro  = !\in_array($type, self::CSL_TYPES, true);

		$out = [
			'position'      => $position,
			'question_id'   => (string) ($row['question_id'] ?? ''),
			'question_type' => $type,
			'question_text' => (string) ($row['question_text'] ?? ''),
		];

		if ((string) ($row['question_image'] ?? '') !== '') {
			$out['question_image'] = (string) $row['question_image'];
		}

		if ($type === 'multiple_choice' || $type === 'best_answer' || $type === 'image_answers') {
			foreach (self::CSL_LETTERS as $l) {
				$out['option_' . $l] = (string) ($row['option_' . $l] ?? '');
			}
		}

		if ($pro) {
			if (!\in_array($type, $this->cslQuestionTypes(), true)) {
				$out['pro_note'] = 'A CS Continuous Learning Pro question type; Pro is not on, so quizzes leave it out.';
			}

			foreach (self::CSL_PRO_KEYS as $key) {
				if (($answers || \in_array($key, self::CSL_PRO_PUBLIC_KEYS, true)) && (string) ($row[$key] ?? '') !== '') {
					$out[$key] = (string) $row[$key];
				}
			}
		}

		if (!$answers) {
			return $out;
		}

		if ($type === 'image_answers') {
			$out['correct_answers'] = $this->cslTickedAnswers($row);
			$out['explanation']     = (string) ($row['explanation'] ?? '');

			return $out;
		}

		if ($pro) {
			$out['explanation'] = (string) ($row['explanation'] ?? '');

			return $out;
		}

		switch ($type) {
			case 'multiple_choice':
				$out['correct_answers'] = $this->cslTickedAnswers($row);
				break;
			case 'fill_blank':
				$out['correct_answer_text'] = (string) ($row['correct_answer_text'] ?? '');
				break;
			default:
				$out['correct_answer'] = (string) ($row['correct_answer'] ?? '');
		}

		$out['explanation'] = (string) ($row['explanation'] ?? '');

		return $out;
	}

	/** Multiple Choice's right letters, falling back to correct_answer for rows saved before 3.0.0. */
	protected function cslTickedAnswers(array $row): array
	{
		$ticked = $row['correct_answers'] ?? [];
		$ticked = \is_array($ticked) ? $ticked : explode(',', (string) $ticked);
		$ticked = array_values(array_filter(array_map(static fn ($l): string => strtolower(trim((string) $l)), $ticked), static fn (string $l): bool => $l !== ''));

		if ($ticked === [] && \in_array((string) ($row['correct_answer'] ?? ''), self::CSL_LETTERS, true)) {
			$ticked = [(string) $row['correct_answer']];
		}

		$ticked = array_values(array_unique(array_intersect($ticked, self::CSL_LETTERS)));
		sort($ticked);

		return $ticked;
	}

	/**
	 * Check one question and shape it the way the subform stores it. $base is
	 * the stored row when updating (only the given keys change).
	 *
	 * @param array<string,mixed>      $input
	 * @param array<string,mixed>|null $base
	 * @return array<string,mixed>
	 */
	protected function cslNormaliseQuestion(array $input, ?array $base, string $label): array
	{
		$unknown = array_diff(array_keys($input), array_merge(self::CSL_QUESTION_KEYS, self::CSL_PRO_KEYS, ['question_id']));

		if ($unknown !== []) {
			throw new \InvalidArgumentException($label . ': unknown key ' . implode(', ', $unknown) . '. A question takes: '
				. implode(', ', self::CSL_QUESTION_KEYS) . ', and for CS Continuous Learning Pro types ' . implode(', ', self::CSL_PRO_KEYS) . '.');
		}

		$row = $base ?? [];

		foreach (array_merge(self::CSL_QUESTION_KEYS, self::CSL_PRO_KEYS) as $key) {
			if (\array_key_exists($key, $input)) {
				$row[$key] = $input[$key];
			}
		}

		$type = (string) ($row['question_type'] ?? 'multiple_choice');

		if (!\in_array($type, self::CSL_TYPES, true)) {
			if (isset(self::CSL_PRO_NEEDS[$type])) {
				$this->cslRequirePro($label . ': a ' . $type . ' question');
			}

			if (!\in_array($type, $this->cslQuestionTypes(), true)) {
				throw new \InvalidArgumentException($label . ': question_type must be one of ' . implode(', ', $this->cslQuestionTypes()) . '; got ' . json_encode($type) . '.');
			}
		}

		$filter = InputFilter::getInstance();
		$clean  = function (string $key, int $max = self::CSL_MAX_TEXT) use (&$row, $filter, $label): string {
			$value = $row[$key] ?? '';

			if (!\is_scalar($value) || \is_bool($value)) {
				throw new \InvalidArgumentException($label . ': ' . $key . ' must be text.');
			}

			$value = trim((string) $filter->clean((string) $value, 'string'));

			if (mb_strlen($value) > $max) {
				throw new \InvalidArgumentException($label . ': ' . $key . ' is ' . mb_strlen($value) . ' characters; at most ' . $max . '.');
			}

			return $value;
		};

		$out = [
			'question_id'         => \is_scalar($row['question_id'] ?? null) ? (string) $row['question_id'] : '',
			'question_type'       => $type,
			'question_text'       => $clean('question_text'),
			'question_image'      => $this->cslImageValue($row['question_image'] ?? '', $label),
			'option_a'            => $clean('option_a', 1000),
			'option_b'            => $clean('option_b', 1000),
			'option_c'            => $clean('option_c', 1000),
			'option_d'            => $clean('option_d', 1000),
			'correct_answer'      => '',
			'correct_answer_text' => '',
			'explanation'         => $clean('explanation'),
		];

		if ($out['question_text'] === '') {
			throw new \InvalidArgumentException($label . ': question_text is required (a question without text is never shown).');
		}

		$withText = array_values(array_filter(self::CSL_LETTERS, static fn (string $l): bool => $out['option_' . $l] !== ''));

		switch ($type) {
			case 'multiple_choice':
				// The given list, else one given correct_answer, else what is stored.
				if (\array_key_exists('correct_answers', $input)) {
					$given = \is_string($input['correct_answers']) ? explode(',', $input['correct_answers']) : $input['correct_answers'];

					if (!\is_array($given)) {
						throw new \InvalidArgumentException($label . ': correct_answers must be a list of letters, e.g. ["a","c"].');
					}

					foreach ($given as $l) {
						if (!\is_string($l) || !\in_array(strtolower(trim($l)), self::CSL_LETTERS, true)) {
							throw new \InvalidArgumentException($label . ': correct_answers takes only the letters a, b, c, d; got ' . json_encode($l) . '.');
						}
					}

					$letters = $this->cslTickedAnswers(['correct_answers' => $given]);
				} elseif (\array_key_exists('correct_answer', $input)) {
					$letters = $this->cslTickedAnswers(['correct_answer' => strtolower(trim((string) $input['correct_answer']))]);
				} else {
					$letters = $this->cslTickedAnswers($row);
				}

				if (\count($withText) < 2) {
					throw new \InvalidArgumentException($label . ': Multiple Choice needs at least two options with text (option_a–option_d).');
				}

				if ($letters === []) {
					throw new \InvalidArgumentException($label . ': Multiple Choice needs correct_answers, every right letter, e.g. ["a","c"]. '
						. 'Learners must tick exactly these.');
				}

				foreach ($letters as $l) {
					if ($out['option_' . $l] === '') {
						throw new \InvalidArgumentException($label . ': correct_answers includes "' . $l . '" but option_' . $l . ' has no text, so no learner could tick it.');
					}
				}

				$out['correct_answer']  = $letters[0];
				$out['correct_answers'] = $letters;
				break;

			case 'best_answer':
				$letter = strtolower(trim((string) ($row['correct_answer'] ?? '')));

				if (\count($withText) < 2) {
					throw new \InvalidArgumentException($label . ': Best Answer needs at least two options with text (option_a–option_d).');
				}

				if (!\in_array($letter, self::CSL_LETTERS, true) || $out['option_' . $letter] === '') {
					throw new \InvalidArgumentException($label . ': Best Answer needs correct_answer, the letter of one option that has text ('
						. implode(', ', $withText) . ').');
				}

				$out['correct_answer'] = $letter;
				break;

			case 'true_false':
				$value = $row['correct_answer'] ?? '';
				$value = \is_bool($value) ? ($value ? 'true' : 'false') : strtolower(trim((string) $value));

				if (!\in_array($value, ['true', 'false'], true)) {
					throw new \InvalidArgumentException($label . ': True / False needs correct_answer "true" or "false".');
				}

				$out['correct_answer'] = $value;

				foreach (self::CSL_LETTERS as $l) {
					$out['option_' . $l] = '';
				}
				break;

			case 'fill_blank':
				$out['correct_answer_text'] = $clean('correct_answer_text', 500);

				if ($out['correct_answer_text'] === '') {
					throw new \InvalidArgumentException($label . ': Fill in the Blank needs correct_answer_text (matched without regard to case or extra spaces).');
				}

				foreach (self::CSL_LETTERS as $l) {
					$out['option_' . $l] = '';
				}
				break;

			default:
				$out = $this->cslNormaliseProQuestion($type, $row, $input, $out, $label);
		}

		return $out;
	}

	/**
	 * A CS Continuous Learning Pro question: its pro_* fields, then Pro's own
	 * type decides whether it is complete.
	 *
	 * @param array<string,mixed> $row   the question with the given keys applied
	 * @param array<string,mixed> $input what was given
	 * @param array<string,mixed> $out   the common fields, already checked
	 * @return array<string,mixed>
	 */
	private function cslNormaliseProQuestion(string $type, array $row, array $input, array $out, string $label): array
	{
		$filter = InputFilter::getInstance();
		// Lists are written one item per line, as the editor's textareas hold them.
		foreach (['pro_items', 'pro_pairs'] as $key) {
			if (\is_array($row[$key] ?? null)) {
				$row[$key] = implode("\n", array_map(static function ($item) use ($key, $label): string {
					if ($key === 'pro_pairs' && \is_array($item)) {
						return trim((string) ($item['left'] ?? '')) . ' = ' . trim((string) ($item['right'] ?? ''));
					}

					if (!\is_scalar($item)) {
						throw new \InvalidArgumentException($label . ': ' . $key . ' items must be text.');
					}

					return trim((string) $item);
				}, $row[$key]));
			}
		}

		foreach (self::CSL_PRO_KEYS as $key) {
			if (str_starts_with($key, 'pro_image_') || $key === 'pro_hotspot_image') {
				$out[$key] = $this->cslImageValue($row[$key] ?? '', $label, $key);
				continue;
			}

			$value = $row[$key] ?? '';

			if (!\is_scalar($value) || \is_bool($value)) {
				throw new \InvalidArgumentException($label . ': ' . $key . ' must be text.');
			}

			$value = trim((string) $filter->clean((string) $value, 'string'));
			$max   = \in_array($key, ['pro_items', 'pro_pairs', 'pro_model_answer'], true) ? self::CSL_MAX_TEXT : 100;

			if (mb_strlen($value) > $max) {
				throw new \InvalidArgumentException($label . ': ' . $key . ' is ' . mb_strlen($value) . ' characters; at most ' . $max . '.');
			}

			$out[$key] = $value;
		}

		if ($type === 'image_answers') {
			$letters = \array_key_exists('correct_answers', $input) || \array_key_exists('correct_answer', $input) || isset($row['correct_answers'])
				? $this->cslTickedAnswers(['correct_answers' => $input['correct_answers'] ?? $row['correct_answers'] ?? [], 'correct_answer' => strtolower(trim((string) ($input['correct_answer'] ?? $row['correct_answer'] ?? '')))])
				: [];

			foreach ($letters as $l) {
				if ($out['option_' . $l] === '' || $out['pro_image_' . $l] === '') {
					throw new \InvalidArgumentException($label . ': correct_answers includes "' . $l . '" but option_' . $l . ' or pro_image_' . $l . ' is empty.');
				}
			}

			if ($letters === []) {
				throw new \InvalidArgumentException($label . ': Pictures as answers needs correct_answers, every right letter, e.g. ["a"].');
			}

			$out['correct_answer']  = $letters[0];
			$out['correct_answers'] = $letters;
		} else {
			foreach (self::CSL_LETTERS as $l) {
				$out['option_' . $l] = '';
			}
		}

		// Pro's own type has the last word (QuizHelper leaves incomplete questions out).
		$check = $out + ['question_id' => 'chk000000000'];

		if (QuizHelper::prepareQuestions([$check], 0) === []) {
			throw new \InvalidArgumentException($label . ': this ' . $type . ' question is not complete, so quizzes would leave it out. It needs '
				. (self::CSL_PRO_NEEDS[$type] ?? 'the fields of its type') . '.');
		}

		return $out;
	}

	/**
	 * A media-field value: a site-relative path (optionally with Joomla's
	 * "#joomlaImage://…" suffix) or an http(s) URL. Anything else is refused;
	 * QuizHelper would drop it at render time anyway.
	 */
	protected function cslImageValue(mixed $value, string $label, string $key = 'question_image'): string
	{
		if ($value === null || $value === '') {
			return '';
		}

		if (!\is_string($value)) {
			throw new \InvalidArgumentException($label . ': ' . $key . ' must be text (a path such as images/quiz/x.jpg).');
		}

		$value = trim($value);
		$path  = trim(explode('#', $value, 2)[0]);

		if ($path === '') {
			return '';
		}

		$ok = !preg_match('/["\'<>\\\\\r\n\t]/', $path) && (preg_match('#^https?://#i', $path)
			|| (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $path) && !str_starts_with($path, '//') && !str_contains($path, '..')));

		if (!$ok) {
			throw new \InvalidArgumentException($label . ': ' . $key . ' must be a site path (images/…) or an http(s) URL.');
		}

		return $value;
	}

	/** The key QuizHelper gives a stored row: its question_id, or a hash for an unsaved pre-3.0 row. */
	protected function cslQuestionKey(array $row): string
	{
		$prepared = QuizHelper::prepareQuestions([$row], 0);

		return (string) ($prepared[0]['key'] ?? '');
	}

	/** Lower-cased, space-collapsed text, as CS Learning compares questions for repeats. */
	protected function cslNormalText(string $text): string
	{
		return StringHelper::strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
	}

	/**
	 * Take "article id:key" refs out of every topic's picks.
	 *
	 * @param string[] $refs
	 * @return int[] topic ids changed
	 */
	protected function cslRemovePicks(array $refs): array
	{
		if ($refs === []) {
			return [];
		}

		$db      = $this->db;
		$changed = [];
		$rows    = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['id', 'quiz_questions']))
				->from($db->quoteName(self::CSL_TOPICS))
				->where($db->quoteName('quiz_questions') . ' IS NOT NULL')
				->where($db->quoteName('quiz_questions') . ' NOT IN (' . $db->quote('') . ', ' . $db->quote('[]') . ')')
		)->loadObjectList() ?: [];

		foreach ($rows as $topic) {
			$picks = $this->cslPicks($topic->quiz_questions);
			$left  = array_values(array_diff($picks, $refs));

			if (\count($left) !== \count($picks)) {
				$json = (string) json_encode($left);
				$id   = (int) $topic->id;
				$db->setQuery(
					$db->createQuery()
						->update($db->quoteName(self::CSL_TOPICS))
						->set($db->quoteName('quiz_questions') . ' = :q')
						->where($db->quoteName('id') . ' = :id')
						->bind(':q', $json)
						->bind(':id', $id, ParameterType::INTEGER)
				)->execute();
				$changed[] = $id;
			}
		}

		return $changed;
	}

	// -----------------------------------------------------------------------
	// "Paste All Questions" (media/js/article-edit.js parseQuestions, ported)
	// -----------------------------------------------------------------------

	/**
	 * Parse the article editor's paste format into question inputs. Blocks
	 * start with "Question Type: …"; options are "A) …"; "Answer: A, C" (or one
	 * "Answer:" line per letter), "Answer: some text" for Fill in the Blank,
	 * "Explanation: …" (may run over several lines). "A) True / B) False"
	 * becomes a True / False question. Text without any "Question Type:" line is
	 * read as one Multiple Choice question.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function cslParsePaste(string $text): array
	{
		$text      = str_replace(["\r\n", "\r"], "\n", $text);
		$blocks    = preg_split('/(?=^\s*Question\s*Type\s*:)/im', $text) ?: [];
		$questions = [];

		foreach ($blocks as $block) {
			if (!preg_match('/^\s*Question\s*Type\s*:\s*(.+)$/im', $block, $m)) {
				continue;
			}

			$q = $this->cslParseBlock((string) preg_replace('/^\s*Question\s*Type\s*:.*$/im', '', $block, 1), $this->cslDetectType($m[1]));

			if ($q['question_text'] !== '') {
				$questions[] = $q;
			}
		}

		if ($questions === [] && trim($text) !== '') {
			$single = $this->cslParseBlock($text, 'multiple_choice');

			if ($single['question_text'] !== '') {
				$questions[] = $single;
			}
		}

		return $questions;
	}

	private function cslDetectType(string $label): string
	{
		$s = strtolower(trim($label));

		if (str_contains($s, 'true') || str_contains($s, 'false')) {
			return 'true_false';
		}

		if (str_contains($s, 'best')) {
			return 'best_answer';
		}

		if (str_contains($s, 'fill') || str_contains($s, 'blank')) {
			return 'fill_blank';
		}

		return 'multiple_choice';
	}

	/** @return array<string,mixed> */
	private function cslParseBlock(string $block, string $type): array
	{
		$options       = [];
		$answer        = '';
		$answers       = [];
		$answerText    = '';
		$explanation   = '';
		$questionLines = [];
		$inQuestion    = true;
		$inExplanation = false;

		foreach (explode("\n", $block) as $line) {
			$line = trim($line);

			if ($line === '') {
				continue;
			}

			$isOpt     = preg_match('/^([a-d])\)\s*(.+)/i', $line, $opt);
			$isAnsList = preg_match('/^answers?:\s*([a-d](?:\s*(?:,|&|\band\b)\s*[a-d])+)\s*$/i', $line, $ansList);
			$isLetter  = preg_match('/^answers?:\s*([a-d])(?:\)|\s|$)/i', $line, $ansLetter);
			$isAnsText = preg_match('/^answer:\s*(.+)/i', $line, $ansText);
			$isExp     = preg_match('/^explanation:\s*(.*)/i', $line, $exp);

			if ($isAnsList && $type !== 'fill_blank') {
				foreach (preg_split('/[,&]/', (string) preg_replace('/\band\b/i', ',', $ansList[1])) as $l) {
					$l = strtolower(trim($l));

					if ($l !== '' && !\in_array($l, $answers, true)) {
						$answers[] = $l;
					}
				}

				$answer        = $answers[0] ?? '';
				$inQuestion    = false;
				$inExplanation = false;
			} elseif ($isLetter && $type !== 'fill_blank') {
				$letter = strtolower($ansLetter[1]);

				if (!\in_array($letter, $answers, true)) {
					$answers[] = $letter;
				}

				$answer        = $answer !== '' ? $answer : $letter;
				$inQuestion    = false;
				$inExplanation = false;
			} elseif ($isExp) {
				$explanation   = $exp[1];
				$inQuestion    = false;
				$inExplanation = true;
			} elseif ($inExplanation) {
				$explanation .= ' ' . $line;
			} elseif ($isOpt) {
				$options[strtolower($opt[1])] = $opt[2];
				$inQuestion                   = false;
			} elseif ($isAnsText && ($type === 'fill_blank' || $options === [])) {
				$value = trim($ansText[1]);

				if (preg_match('/^(true|false)$/i', $value) && $type === 'true_false') {
					$answer = strtolower($value);
				} else {
					$answerText = $value;
					$type       = 'fill_blank';
				}

				$inQuestion    = false;
				$inExplanation = false;
			} elseif ($inQuestion) {
				$questionLines[] = $line;
			}
		}

		// "A) True / B) False" options turn into a true/false question.
		if (!empty($options['a']) && !empty($options['b']) && empty($options['c']) && empty($options['d'])) {
			$a = strtolower($options['a']);
			$b = strtolower($options['b']);

			if (($a === 'true' && $b === 'false') || ($a === 'false' && $b === 'true')) {
				$type    = 'true_false';
				$answer  = $answer === 'a' ? $a : ($answer === 'b' ? $b : $answer);
				$options = [];
			}
		}

		$q = [
			'question_type' => $type,
			'question_text' => implode(' ', $questionLines),
			'explanation'   => trim($explanation),
		];

		foreach (self::CSL_LETTERS as $l) {
			if (isset($options[$l])) {
				$q['option_' . $l] = $options[$l];
			}
		}

		if ($type === 'fill_blank') {
			$q['correct_answer_text'] = $answerText;
		} elseif ($type === 'multiple_choice') {
			$q['correct_answers'] = $answers;
		} else {
			$q['correct_answer'] = $answer;
		}

		return $q;
	}
}
