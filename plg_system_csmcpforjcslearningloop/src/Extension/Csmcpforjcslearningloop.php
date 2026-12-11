<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * CS Learning Loop MCP add-on. Built against CS Learning Loop
 * 3.0.0 (2026-12-02) on Joomla 5.4.10 and 6.1.4; needs 3.0.0 or later.
 * 1.2.0 checked against 3.0.1 and CS Learning Loop Pro 1.0.0.
 *
 * WHY THIS ADD-ON IS FREE. CS Learning Loop is free, so MCP access to it
 * is free too.
 *
 * ---------------------------------------------------------------------------
 * FOUR FACTS SHAPED EVERY TOOL HERE
 * ---------------------------------------------------------------------------
 *
 *   1. THE ARTICLES ARE JOOMLA'S. Topics live in #__cslearningloop_topics, but an
 *      article's topics, its Show Quiz switch, its pass mark and its questions
 *      are four custom fields on com_content.article (FieldsHelper). Changing
 *      any of them is changing the article, so it needs com_content's edit
 *      right on that article as well as CS Learning's write permission, the
 *      same rule the Articles screen's batch applies (PermissionHelper).
 *
 *   2. THE ANSWER KEY NEVER LEAVES THE ADMIN SIDE. Since 3.0.0 the page gets
 *      questions without answers and the server marks them (QuizGrader).
 *      Tools return correct answers and explanations only to someone who may
 *      edit that article or holds cslearningloop.write; preview_cslearningloop_quiz
 *      returns exactly what a visitor's page gets.
 *
 *   3. QUESTIONS HAVE FIXED IDS. Saved attempts and a topic's picked questions
 *      refer to "article id:question id". Every write keeps ids, gives new
 *      questions one through QuizHelper::assignQuestionIds(), and removes the
 *      picks of a deleted question.
 *
 *   4. THE EXTENSION'S OWN CODE DECIDES. Topic saves go through its TopicModel,
 *      article order through its ArticlesModel, marking through QuizGrader,
 *      the topic draw through the site ArticlesModel, field repair through
 *      FieldsHelper. Where its code needs the visitor's identity (what a
 *      learner can see), the tool runs it as that visitor and puts the MCP
 *      user back afterwards.
 *
 * ---------------------------------------------------------------------------
 * WHAT WE DELIBERATELY DO NOT BUILD
 * ---------------------------------------------------------------------------
 *
 *   - No permission editing: core MCP for J's set_component_permission does it.
 *   - No plugin settings: core get_plugin_params / set_plugin_params do it.
 *   - No quiz-taking that saves an attempt: it would invent results for a
 *     real person. check_cslearningloop_quiz_answers marks without saving.
 */
final class Csmcpforjcslearningloop extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Status and setup.
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Status\GetStatusTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Status\RepairFieldsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Options\GetOptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Options\SetOptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Options\RunSetupWizardTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Options\SetTopicsFieldGroupTool::class,

		// Topics.
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics\ListTopicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics\GetTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics\CreateTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics\UpdateTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics\SetTopicStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics\DeleteTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Topics\ReorderTopicsTool::class,

		// Articles in topics.
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Articles\ListArticlesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Articles\AssignTopicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Articles\UnassignTopicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Articles\SetArticleTopicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Articles\SetArticleOrderTool::class,

		// Article quiz questions.
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions\StartQuizBuilderTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions\GetArticleQuizTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions\SetArticleQuizSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions\AddQuestionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions\UpdateQuestionTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions\DeleteQuestionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions\ReorderQuestionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions\ImportQuestionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Questions\ListQuestionsTool::class,

		// Topic quizzes and marking.
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Quiz\GetTopicQuizTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Quiz\SetTopicQuizTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Quiz\PreviewQuizTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Quiz\CheckAnswersTool::class,

		// Attempts and progress.
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts\ListAttemptsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts\GetAttemptTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts\DeleteAttemptsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts\GetLearnerProgressTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts\GetQuizStatsTool::class,

		// CS Learning Loop Pro's own screens: Written Answers, Link your account.
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Pro\ListWrittenAnswersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Pro\MarkWrittenAnswersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Pro\SetProAccountLinkTool::class,

		// Support.
		\Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Support\SendSupportRequestTool::class,
	];

	public static function getSubscribedEvents(): array
	{
		/*
		 * Runs on EVERY request. RegisterToolsEvent lives in com_csmcpforj; a bare
		 * ::EVENT_NAME access would autoload it and fatal the whole site (front end
		 * and administrator) when MCP for J is not installed. class_exists()
		 * returns false instead. Do not "simplify" this.
		 */
		if (!class_exists(RegisterToolsEvent::class)) {
			return [];
		}

		return [RegisterToolsEvent::EVENT_NAME => 'onRegisterTools'];
	}

	public function onRegisterTools(RegisterToolsEvent $event): void
	{
		$registry = $event->getRegistry();
		$db       = $this->getDatabase();

		foreach (self::TOOLS as $toolClass) {
			$registry->register(new $toolClass($db));
		}

		// MCP prompts arrived in MCP for J 2.17.0; older cores have neither the method nor the interface.
		if (method_exists($registry, 'registerPrompt')
			&& interface_exists(\Cybersalt\Component\Csmcpforj\Administrator\MCP\PromptInterface::class)) {
			$registry->registerPrompt(new \Cybersalt\Plugin\System\Csmcpforjcslearningloop\Prompts\CreateQuizPrompt());
		}
	}

	public static function getToolClasses(): array
	{
		return self::TOOLS;
	}
}
