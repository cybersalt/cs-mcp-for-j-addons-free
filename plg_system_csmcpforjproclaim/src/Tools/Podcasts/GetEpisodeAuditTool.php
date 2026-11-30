<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The Episode Number Audit screen (view=cwmepisodeaudit, a submenu item open to
 * core.manage): CwmepisodeauditModel::getDuplicates(), every series with more
 * than one message sharing an episode number. Messages outside the user's
 * campus are left out.
 */
final class GetEpisodeAuditTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'get_proclaim_episode_audit'; }

	public function getDescription(): string
	{
		return 'List duplicate episode numbers: every series where two or more messages share the same episode number (studynumber), as '
			. 'Proclaim\'s Episode Number Audit screen shows them. Podcast apps sort and number episodes by it, so duplicates confuse '
			. 'listeners. Returns series, the shared number and the messages. Fix with update_proclaim_message (studynumber).';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [],'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$groups = $this->pcModel('Cwmepisodeaudit')->getDuplicates();
		$levels = $actor->authorise('core.admin') ? null : $actor->getAuthorisedViewLevels();
		$out    = [];

		foreach ($groups as $group) {
			$ids      = array_map('intval', explode(',', (string) $group->message_ids));
			$messages = $this->db->setQuery(
				$this->db->getQuery(true)
					->select($this->db->quoteName(['id', 'studytitle', 'studydate', 'published', 'access']))
					->from($this->db->quoteName('#__bsms_studies'))
					->whereIn($this->db->quoteName('id'), $ids, ParameterType::INTEGER)
					->order($this->db->quoteName('id'))
			)->loadAssocList() ?: [];

			$messages = array_values(array_filter($messages, static fn (array $m): bool => $levels === null || \in_array((int) $m['access'], $levels)));

			if (\count($messages) < 2) {
				continue;
			}

			$out[] = [
				'series_id'   => (int) $group->series_id,
				'series'      => (string) $group->series_text,
				'studynumber' => (string) $group->studynumber,
				'messages'    => array_map(fn (array $m): array => [
					'id'    => (int) $m['id'],
					'title' => (string) $m['studytitle'],
					'date'  => (string) $m['studydate'],
					'state' => $this->pcStateName((int) $m['published']),
				], $messages),
			];
		}

		return ToolResult::json([
			'duplicates' => \count($out),
			'groups'     => $out,
			'next'       => $out === [] ? 'No duplicate episode numbers.' : 'Give each message its own number with update_proclaim_message (fields.studynumber).',
		]);
	}
}
