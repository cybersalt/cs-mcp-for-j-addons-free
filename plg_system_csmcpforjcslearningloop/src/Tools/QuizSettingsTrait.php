<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuizSettings;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactoryInterface;

/**
 * One quiz's own settings (CS Learning Loop 4.1): an article keeps them in the
 * Quiz Settings field, a topic in its params. Both editors use the same form,
 * [admin]/components/com_cslearningloop/forms/quiz_settings.xml, and so does
 * this: the INSTALLED form decides which settings exist, which values they
 * take and how text is filtered, so what is saved here is what the editor
 * would save. An empty value means "follow Options".
 *
 * Needs QuestionSupportTrait (cslImageValue) in the same class.
 */
trait QuizSettingsTrait
{
	/** The switch the editor shows first; set here from whether anything is set. */
	private const CSL_OWN_SETTINGS = 'quiz_own_settings';

	/** Settings a topic has its own columns for (set_cslearningloop_topic_quiz num_questions and order). */
	private const CSL_NOT_FOR_TOPICS = ['quiz_draw', 'quiz_question_order'];

	/** The tools' "settings" argument. */
	protected function cslQuizSettingsSchema(bool $topic): array
	{
		return [
			'type'        => 'object',
			'description' => 'This quiz\'s own settings; null puts one back to the Options default. quiz_mode (test, practice = Show Answer '
				. 'buttons and no score, both), ' . ($topic ? '' : 'quiz_draw (ask this many questions, picked at random), quiz_question_order (sequential, random), ')
				. 'quiz_shuffle_answers ("1"/"0"), quiz_show_intro ("1"/"0": a start screen), quiz_intro_text, quiz_pass_message, '
				. 'quiz_near_message (just under the pass mark), quiz_fail_message (basic HTML; {score}, {pass_mark}, {name}, {quiz}), '
				. 'quiz_pass_image, quiz_fail_image (site path or http(s) URL), quiz_start_text, quiz_submit_text, quiz_retake_text (buttons).',
		];
	}

	/**
	 * The settings as stored after a change.
	 *
	 * @param array<string,mixed> $stored the settings now
	 * @param mixed               $patch  setting => value, or null for the default
	 * @return array<string,string>
	 */
	protected function cslPatchQuizSettings(array $stored, mixed $patch, bool $topic): array
	{
		if (!\is_array($patch) || $patch === [] || array_is_list($patch)) {
			throw new \InvalidArgumentException('settings must be an object with at least one setting to change.');
		}

		$form  = $this->cslQuizSettingsForm($topic);
		$known = array_values(array_diff(array_map(static fn ($f): string => $f->fieldname, array_values($form->getFieldset())), [self::CSL_OWN_SETTINGS]));
		$own   = array_intersect_key($stored, array_flip($known));

		foreach ($patch as $key => $value) {
			$key = (string) $key;

			if (!\in_array($key, $known, true)) {
				throw new \InvalidArgumentException('settings.' . $key . ': not a setting of this quiz. Known: ' . implode(', ', $known) . '. Nothing was changed.');
			}

			if ($value === null) {
				$own[$key] = '';
				continue;
			}

			if (\is_bool($value)) {
				$value = $value ? '1' : '0';
			}

			if (!\is_scalar($value)) {
				throw new \InvalidArgumentException('settings.' . $key . ' must be text or a number. Nothing was changed.');
			}

			$value = trim((string) $value);
			$field = $form->getField($key);

			switch (strtolower((string) $field->type)) {
				case 'list':
					$options = array_map(static fn (\SimpleXMLElement $o): string => (string) $o['value'], $form->getFieldXml($key)->xpath('option'));

					if (!\in_array($value, $options, true)) {
						throw new \InvalidArgumentException('settings.' . $key . ' must be one of ' . implode(', ', array_filter($options, 'strlen')) . ' (or null for the default). Nothing was changed.');
					}
					break;

				case 'number':
					$max = (int) $form->getFieldAttribute($key, 'max', '0');

					if (!ctype_digit($value) || ($max && (int) $value > $max)) {
						throw new \InvalidArgumentException('settings.' . $key . ' must be a whole number from 0 to ' . $max . ' (or null for the default). Nothing was changed.');
					}
					break;

				case 'media':
					$value = $value === '' ? '' : $this->cslImageValue($value, 'settings', $key);
					break;

				default:
					$max = (int) $form->getFieldAttribute($key, 'maxlength', '0') ?: 5000;

					if (mb_strlen($value) > $max) {
						throw new \InvalidArgumentException('settings.' . $key . ' is longer than ' . $max . ' characters. Nothing was changed.');
					}
			}

			$own[$key] = $value;
		}

		// The form's own filters (safe HTML in the messages, plain text on the buttons).
		$own = array_map(static fn ($v): string => trim((string) $v), array_intersect_key((array) $form->filter($own), $own));

		// quiz_draw 0 or empty both mean "all".
		if (($own['quiz_draw'] ?? '') === '0') {
			$own['quiz_draw'] = '';
		}

		return [self::CSL_OWN_SETTINGS => implode('', $own) === '' ? '0' : '1'] + $own;
	}

	/**
	 * A quiz's settings for output: what is set for this quiz, and what counts in the end.
	 *
	 * @return array<string,mixed>
	 */
	protected function cslQuizSettingsView(array $stored, bool $topic): array
	{
		$on  = (int) ($stored[self::CSL_OWN_SETTINGS] ?? 0) === 1;
		$own = array_filter($stored, static fn ($v, $k): bool => str_starts_with((string) $k, 'quiz_') && $k !== self::CSL_OWN_SETTINGS && (string) $v !== '', ARRAY_FILTER_USE_BOTH);
		$s   = QuizSettings::from($stored);

		return array_filter([
			'own'       => $on ? ($own ?: 'none (everything follows Options)') : 'none (everything follows Options)',
			'not_used'  => !$on && $own ? $own : null,
			'in_force'  => array_filter([
				'mode'            => $s->mode,
				'ask'             => $topic ? null : ($s->numQuestions ?: 'all'),
				'question_order'  => $topic ? null : ($s->randomOrder ? 'random' : 'sequential'),
				'shuffle_answers' => $s->shuffleAnswers,
				'start_screen'    => $s->showIntro,
			], static fn ($v): bool => $v !== null),
			'note'      => $s->mode === QuizSettings::TEST ? null : 'In ' . $s->mode . ' mode learners can see every answer before they take the quiz.',
		], static fn ($v): bool => $v !== null);
	}

	/** An article's stored Quiz Settings. */
	protected function cslArticleQuizSettings(int $articleId): array
	{
		return (array) json_decode((string) $this->cslFieldValue($this->cslFieldId('settings'), $articleId), true);
	}

	private function cslQuizSettingsForm(bool $topic): Form
	{
		$file = JPATH_ADMINISTRATOR . '/components/com_cslearningloop/forms/quiz_settings.xml';
		$form = Factory::getContainer()->get(FormFactoryInterface::class)->createForm('csmcpforj.cslearningloop.quizsettings' . ($topic ? '.topic' : ''), []);

		if (!is_file($file) || !$form->loadFile($file)) {
			throw new \RuntimeException('Could not read CS Learning Loop\'s quiz settings form, [site root]/administrator/components/com_cslearningloop/forms/quiz_settings.xml.');
		}

		foreach ($topic ? self::CSL_NOT_FOR_TOPICS : [] as $key) {
			$form->removeField($key);
		}

		return $form;
	}
}
