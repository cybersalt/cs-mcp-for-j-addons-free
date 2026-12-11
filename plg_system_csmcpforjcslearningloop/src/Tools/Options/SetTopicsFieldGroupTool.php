<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Options;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\FieldsHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The topic form's "Field Group" setting (TopicModel::updateTopicsFieldGroup):
 * which article field group (editor tab) the Topics field sits in. It is one
 * site-wide setting, stored on the field, even though the topic form shows it.
 */
final class SetTopicsFieldGroupTool extends AbstractTool
{
	use CsLearningLoopBootTrait;

	public function getName(): string { return 'set_cslearningloop_topics_field_group'; }

	public function getDescription(): string
	{
		return 'Move the Topics field to another article field group, i.e. the tab it shows on in the article editor (the '
			. 'topic form\'s "Field Group" setting; one setting for the whole site). Without group_id it lists the article field '
			. 'groups and where the four Learning fields sit now. CS Learning Loop moves a field back to "Learning" only '
			. 'when its group is deleted.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'group_id' => ['type' => 'integer', 'description' => 'Article field group id. Omit to list the groups.'],
			],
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

		$writes = isset($arguments['group_id']);

		// Permission first, before anything is read.
		if ($writes) {
			$this->cslRequire($actor, 'write', 'core.edit');

			// Moving a field to another group is editing that field in Content → Fields (FieldController::allowEdit).
			if (!$actor->authorise('core.edit', 'com_content.field.' . $this->cslFieldId('topics'))) {
				throw new \RuntimeException('Moving the Topics field to another group is editing it in Content → Fields, which needs Edit permission '
					. 'on that field (core.edit on com_content.field). Nothing was changed.');
			}
		} else {
			$this->cslRequire($actor, 'view');
		}

		$db     = $this->db;
		$groups = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName(['id', 'title', 'state']))
				->from($db->quoteName('#__fields_groups'))
				->where($db->quoteName('context') . ' = ' . $db->quote(FieldsHelper::CONTEXT))
				->order($db->quoteName('title') . ' ASC')
		)->loadAssocList('id') ?: [];

		$where = [];

		foreach (self::CSL_FIELDS as $name) {
			$where[$name] = (int) $db->setQuery(
				$db->createQuery()->select($db->quoteName('group_id'))->from($db->quoteName('#__fields'))
					->where($db->quoteName('name') . ' = :name')
					->where($db->quoteName('context') . ' = ' . $db->quote(FieldsHelper::CONTEXT))
					->order($db->quoteName('id') . ' ASC')
					->bind(':name', $name),
				0,
				1
			)->loadResult();
		}

		if (!$writes) {
			return ToolResult::json(['groups' => array_values($groups), 'learning_fields_group' => $where]);
		}

		$groupId = $this->requirePositiveInt($arguments, 'group_id');

		if (!isset($groups[$groupId])) {
			throw new \InvalidArgumentException('Field group ' . $groupId . ' is not an article field group. Groups: '
				. json_encode(array_values($groups)) . '.');
		}

		$fieldId = $this->cslFieldId('topics');

		$db->setQuery(
			$db->createQuery()
				->update($db->quoteName('#__fields'))
				->set($db->quoteName('group_id') . ' = :gid')
				->where($db->quoteName('id') . ' = :fid')
				->bind(':gid', $groupId, ParameterType::INTEGER)
				->bind(':fid', $fieldId, ParameterType::INTEGER)
		)->execute();

		return ToolResult::json([
			'ok'     => true,
			'field'  => 'cslearningloop-topics',
			'before' => $where['cslearningloop-topics'] ? ($groups[$where['cslearningloop-topics']] ?? ['id' => $where['cslearningloop-topics']]) : null,
			'after'  => $groups[$groupId],
		]);
	}
}
