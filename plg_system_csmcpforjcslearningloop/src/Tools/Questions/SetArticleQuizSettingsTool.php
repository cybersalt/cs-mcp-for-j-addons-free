<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuizHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuestionSupportTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\QuizSettingsTrait;
use Joomla\CMS\User\User;

/** The article's "Show Quiz at End of Article", "Quiz Passing Score (%)" and "Quiz Settings" fields. */
final class SetArticleQuizSettingsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use QuestionSupportTrait;
	use QuizSettingsTrait;

	public function getName(): string { return 'set_cslearningloop_article_quiz_settings'; }

	public function getDescription(): string
	{
		return 'Switch an article\'s end-of-article quiz on or off (Show Quiz) and set its pass mark (Passing Score, 0-100; '
			. '-1 goes back to the Options default), and give the quiz its own settings (practice mode, number of questions, '
			. 'random order, start screen, result messages, button texts …) instead of the Options defaults. Pass at least one. '
			. 'Needs edit rights on the article in Joomla\'s Articles.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_id'    => ['type' => 'integer'],
				'show_quiz'     => ['type' => 'boolean'],
				'passing_score' => ['type' => 'integer', 'description' => '0-100, or -1 for the Options default.'],
				'settings'      => $this->cslQuizSettingsSchema(false),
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
		$this->cslRequire($actor, 'write');

		$articleId = $this->requirePositiveInt($arguments, 'article_id');
		if (!\array_key_exists('show_quiz', $arguments) && !\array_key_exists('passing_score', $arguments) && !\array_key_exists('settings', $arguments)) {
			throw new \InvalidArgumentException('Pass show_quiz, passing_score or settings.');
		}

		// The article editor's rules for exactly the fields being changed.
		$article = $this->cslEditableArticle($actor, $articleId, ...array_keys(array_filter([
			'show'     => \array_key_exists('show_quiz', $arguments),
			'score'    => \array_key_exists('passing_score', $arguments),
			'settings' => \array_key_exists('settings', $arguments),
		])));

		$showId  = $this->cslFieldId('show');
		$scoreId = $this->cslFieldId('score');
		$before  = ['show_quiz' => $this->cslFieldValue($showId, $articleId) === '1', 'passing_score' => $this->cslFieldValue($scoreId, $articleId)];

		// Check every value before writing any, so a bad one can't leave half a change behind.
		$settings = \array_key_exists('settings', $arguments) ? $this->cslPatchQuizSettings($this->cslArticleQuizSettings($articleId), $arguments['settings'], false) : null;
		$score = \array_key_exists('passing_score', $arguments) ? $arguments['passing_score'] : false;
		$show  = \array_key_exists('show_quiz', $arguments) ? ($this->cslBool($arguments, 'show_quiz', false) ? '1' : '0') : null;

		if ($score !== false && $score !== null) {
			try {
				$score = $this->cslInt($arguments, 'passing_score', -1, -1, 100);
			} catch (\InvalidArgumentException $e) {
				throw new \InvalidArgumentException('passing_score must be 0-100, or -1 for the Options default. Nothing was changed.');
			}
		}

		if ($score !== false) {
			$this->cslSetFieldValue($scoreId, $articleId, ($score === null || $score === -1) ? null : (string) $score);
		}

		if ($show !== null) {
			$this->cslSetFieldValue($showId, $articleId, $show);
		}

		if ($settings !== null) {
			$this->cslSetFieldValue($this->cslFieldId('settings'), $articleId, (string) json_encode($settings));
		}

		$this->cslTouchArticle($articleId, $actor);
		$this->cslCleanCache();

		$score = $this->cslFieldValue($scoreId, $articleId);
		$after = ['show_quiz' => $this->cslFieldValue($showId, $articleId) === '1', 'passing_score' => $score];
		$rows  = QuizHelper::prepareQuestions(json_decode((string) $this->cslFieldValue($this->cslFieldId('questions'), $articleId), true), $articleId);

		return ToolResult::json(array_filter([
			'ok'      => true,
			'article' => ['id' => $articleId, 'title' => $article['title']],
			'before'  => $before,
			'after'   => ['show_quiz' => $after['show_quiz'], 'passing_score' => ($score === null || $score === '') ? 'options default (' . QuizHelper::passingScore() . ')' : (int) $score],
			'settings' => $settings === null ? null : $this->cslQuizSettingsView($this->cslArticleQuizSettings($articleId), false),
			'note'    => $after['show_quiz'] && $rows === [] ? 'Show Quiz is on but the article has no questions yet, so nothing shows until questions are added.' : null,
		], static fn ($v): bool => $v !== null));
	}
}
