<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Status;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\FieldsHelper;
use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuizHelper;
use Cybersalt\Component\CSLearningLoop\Administrator\Helper\SetupHelper;
use Cybersalt\Component\CSLearningLoop\Administrator\Integrity\IntegrityCheck;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Pro\ProSupportTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The admin dashboard of CS Learning Loop (View/Cslearningloop/HtmlView.php)
 * plus what an admin would otherwise check by hand: versions, plugins, the four
 * Learning fields, the setup wizard and the file integrity check.
 */
final class GetStatusTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use ProSupportTrait;

	public function getName(): string { return 'get_cslearningloop_status'; }

	public function getDescription(): string
	{
		return 'Health and overview of CS Learning Loop: versions, whether its system and fields plugins are on, the '
			. '"Learning" field group and its four article fields (Topics, Show Quiz, Passing Score, Quiz Questions), the setup '
			. 'wizard state and Topics menu item, the admin dashboard tiles (articles in topics, quiz questions, topics, active '
			. 'learners, saved attempts), the file integrity check, and CS Learning Loop Pro when installed (version, essays '
			. 'waiting to be marked, account link). Lists every problem found with what to do. Run this first.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->cslRefuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'view');

		$db       = $this->db;
		$state    = $this->cslState();
		$params   = $this->cslStoredParams();
		$problems = [];

		// The four article fields and the group they sit in.
		$fields = [];

		foreach (self::CSL_FIELDS as $short => $name) {
			$row = $db->setQuery(
				$db->createQuery()
					->select($db->quoteName(['f.id', 'f.type', 'f.state', 'f.group_id']))
					->select($db->quoteName('g.title', 'group_title'))
					->from($db->quoteName('#__fields', 'f'))
					->join('LEFT', $db->quoteName('#__fields_groups', 'g'), $db->quoteName('g.id') . ' = ' . $db->quoteName('f.group_id'))
					->where($db->quoteName('f.name') . ' = :name')
					->where($db->quoteName('f.context') . ' = ' . $db->quote(FieldsHelper::CONTEXT))
					->order($db->quoteName('f.id') . ' ASC')
					->bind(':name', $name),
				0,
				1
			)->loadAssoc();

			if (!$row) {
				$fields[$short] = ['name' => $name, 'missing' => true];
				$problems[]     = 'The "' . $name . '" field is missing. Run repair_cslearningloop_fields.';
				continue;
			}

			$fields[$short] = [
				'name'      => $name,
				'id'        => (int) $row['id'],
				'type'      => (string) $row['type'],
				'published' => (int) $row['state'] === 1,
				'group'     => (int) $row['group_id'] ? ['id' => (int) $row['group_id'], 'title' => (string) ($row['group_title'] ?? '(deleted group)')] : null,
			];

			if ((int) $row['state'] !== 1) {
				$problems[] = 'The "' . $name . '" field is not published, so it is missing from the article editor. Run repair_cslearningloop_fields.';
			}
		}

		if (!$state['component_enabled']) {
			$problems[] = 'The com_cslearningloop component is disabled (System → Manage → Extensions).';
		}

		if (!$state['system_plugin_enabled']) {
			$problems[] = 'The "System - CS Learning" plugin is off: no quiz shows at the end of articles, new questions get no id, and the editor buttons are gone.';
		}

		if (!$state['fields_plugin_enabled']) {
			$problems[] = 'The "Fields - CS Learning Topics" plugin is off: the Topics and Quiz Questions fields cannot render in the article editor.';
		}

		foreach ($state['tables'] as $table => $present) {
			if (!$present) {
				$problems[] = 'The #__' . $table . ' table is missing. Reinstall CS Learning Loop 3.0.0 or later.';
			}
		}

		// Setup wizard.
		$menuItemId = (int) $params->get('topics_menu_item_id', 0);
		$menuItem   = null;

		if ($menuItemId > 0) {
			$menuItem = $db->setQuery(
				$db->createQuery()
					->select($db->quoteName(['id', 'title', 'alias', 'published', 'menutype', 'link']))
					->from($db->quoteName('#__menu'))
					->where($db->quoteName('id') . ' = :id')
					->bind(':id', $menuItemId, ParameterType::INTEGER)
			)->loadAssoc() ?: ['id' => $menuItemId, 'missing' => true];
		}

		$topicsMenuItems = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['id', 'title', 'published', 'menutype']))
				->from($db->quoteName('#__menu'))
				->where($db->quoteName('client_id') . ' = 0')
				->where($db->quoteName('published') . ' >= 0')
				->where($db->quoteName('link') . ' LIKE ' . $db->quote('index.php?option=com_cslearningloop&view=%'))
		)->loadAssocList() ?: [];

		$topicCount = (int) $db->setQuery(
			$db->createQuery()->select('COUNT(*)')->from($db->quoteName(self::CSL_TOPICS))->where($db->quoteName('state') . ' >= 0')
		)->loadResult();

		$setupDone = (bool) $params->get('setup_complete', 0);
		// 3.0.1+: the dashboard's own rule (wizard run, a site menu item, or topics other than the installer's Demo Topic).
		$adminSetupDone = class_exists(SetupHelper::class) ? SetupHelper::isComplete() : null;

		if ($adminSetupDone === false) {
			$problems[] = 'CS Learning Loop\'s dashboard still shows its first-run setup step (no wizard run, no menu item, no topics '
				. 'besides the Demo Topic), and its other admin screens send you back to it. run_cslearningloop_setup_wizard does the setup.';
		} elseif (!$setupDone && $topicsMenuItems === []) {
			$problems[] = 'Setup has not been run and there is no CS Learning Loop menu item, so topic pages have no clean URLs. '
				. 'run_cslearningloop_setup_wizard creates the menu and Topics menu item.';
		}

		// Dashboard tiles, the same counts as the admin dashboard.
		$articles  = 0;
		$questions = 0;

		if ($fields['topics']['id'] ?? 0) {
			$articles = (int) $db->setQuery(
				$db->createQuery()
					->select('COUNT(DISTINCT ' . $db->quoteName('item_id') . ')')
					->from($db->quoteName('#__fields_values'))
					->where($db->quoteName('field_id') . ' = ' . (int) $fields['topics']['id'])
			)->loadResult();
		}

		if ($fields['questions']['id'] ?? 0) {
			$values = $db->setQuery(
				$db->createQuery()
					->select($db->quoteName('fv.value'))
					->from($db->quoteName('#__fields_values', 'fv'))
					->join('INNER', $db->quoteName('#__content', 'a'), $db->quoteName('a.id') . ' = ' . $db->quoteName('fv.item_id'))
					->where($db->quoteName('fv.field_id') . ' = ' . (int) $fields['questions']['id'])
					->where($db->quoteName('a.state') . ' >= 0')
			)->loadColumn() ?: [];

			foreach ($values as $value) {
				$questions += \count(QuizHelper::prepareQuestions(json_decode((string) $value, true)));
			}
		}

		$attempts = ['total' => 0, 'learners' => 0];

		if ($state['tables']['cslearningloop_attempts']) {
			$row = $db->setQuery(
				$db->createQuery()
					->select('COUNT(*) AS ' . $db->quoteName('total') . ', COUNT(DISTINCT ' . $db->quoteName('user_id') . ') AS ' . $db->quoteName('learners'))
					->from($db->quoteName(self::CSL_ATTEMPTS))
			)->loadAssoc();
			$attempts = ['total' => (int) $row['total'], 'learners' => (int) $row['learners']];
		}

		// File check, the dashboard's own.
		$integrity = null;

		if (class_exists(IntegrityCheck::class)) {
			$integrity = IntegrityCheck::run([
				'administrator/components/com_cslearningloop/integrity.json',
				'plugins/system/cslearningloop/integrity.json',
				'plugins/fields/cslearninglooptopics/integrity.json',
			]);

			if ($integrity['status'] === 'problems') {
				$problems[] = 'The file check found missing or empty files (a failed update?). Reinstall the same version of CS Learning Loop.';
			}
		}

		if (!$params->get('quiz_save_attempts', 1)) {
			$problems[] = 'Options → Quiz → Save Quiz Results is off: learners are marked but nothing is saved, so Progress and the learner dashboard stay empty.';
		}

		return ToolResult::json([
			'ok'       => $problems === [],
			'problems' => $problems,
			'versions' => [
				'package'       => $state['package_version'],
				'component'     => $state['version'],
				'system_plugin' => $state['system_plugin_version'],
				'fields_plugin' => $state['fields_plugin_version'],
			],
			'enabled'  => [
				'component'     => $state['component_enabled'],
				'system_plugin' => $state['system_plugin_enabled'],
				'fields_plugin' => $state['fields_plugin_enabled'],
			],
			'pro'      => $this->proState($actor),
			'tables'   => $state['tables'],
			'fields'   => $fields,
			'setup'    => [
				'setup_complete'       => $setupDone,
				'dashboard_setup_done' => $adminSetupDone,
				'learning_area_name'   => (string) $params->get('learning_area_name', ''),
				'learning_area_alias'  => (string) $params->get('learning_area_alias', ''),
				'topics_menu_item'     => $menuItem,
				'site_menu_items'      => $topicsMenuItems,
			],
			'dashboard' => [
				'articles_in_topics' => $articles,
				'quiz_questions'     => $questions,
				'topics'             => $topicCount,
				'active_learners'    => $attempts['learners'],
				'saved_attempts'     => $attempts['total'],
			],
			'integrity' => $integrity,
		]);
	}

	/**
	 * CS Learning Loop Pro: installed version, whether its plugin and
	 * component are on, essays waiting to be marked, and its account link.
	 */
	private function proState(User $actor): array
	{
		$db       = $this->db;
		$element  = 'pkg_cslearninglooppro';
		$manifest = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName('manifest_cache'))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('package'))
				->where($db->quoteName('element') . ' = :element')
				->bind(':element', $element)
		)->loadResult();

		if (!$manifest) {
			return ['installed' => false, 'note' => 'Not installed: the free question types only; no hand-picked topic questions.'];
		}

		$component = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName('enabled'))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('component'))
				->where($db->quoteName('element') . ' = ' . $db->quote(self::CSLP_COMPONENT))
		)->loadResult();

		$waiting = null;

		try {
			// The attempts' pending column counts answers still waiting to be marked (AttemptHelper::countPending).
			$waiting = (int) $db->setQuery(
				$db->createQuery()
					->select('COALESCE(SUM(' . $db->quoteName('pending') . '), 0)')
					->from($db->quoteName(self::CSL_ATTEMPTS))
					->where($db->quoteName('pending') . ' > 0')
			)->loadResult();
		} catch (\Throwable $e) {
			// No pending column: nothing to mark.
		}

		$manage = $component !== null && ($actor->authorise('core.manage', self::CSLP_COMPONENT) || $actor->authorise('core.admin', self::CSLP_COMPONENT));

		return [
			'installed'               => true,
			'version'                 => (string) (json_decode((string) $manifest, true)['version'] ?? ''),
			'on'                      => $this->cslHasPro(),
			'component_enabled'       => $component !== null && (int) $component === 1,
			'question_types'          => $this->cslQuestionTypes(),
			'written_answers_waiting' => $waiting,
			'account_link'            => $manage ? $this->cslProAccountState($actor) : '(needs Access Administration Interface on CS Learning Loop Pro)',
		];
	}
}
