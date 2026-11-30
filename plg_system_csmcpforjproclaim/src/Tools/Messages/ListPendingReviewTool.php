<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmcountHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmlocationHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimTypes;
use Joomla\CMS\User\User;

/**
 * Proclaim's review queue: records the REST API (and these tools) saved for
 * someone without Edit State are stored unpublished with params.pending_review
 * (AbstractWritableController::stripProtectedFields()). The control panel
 * counts the messages (CwmcountHelper::getPendingReviewCount(): published = 0
 * and the key in params); the same mark is written on every record type with
 * a params column, so all of them are listed here, grouped by type, through
 * the campus + access filter Proclaim's lists use.
 */
final class ListPendingReviewTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'list_proclaim_pending_review'; }

	public function getDescription(): string
	{
		return 'List everything in Proclaim waiting for review: records saved by someone without Edit State (over the REST API or '
			. 'MCP), which Proclaim keeps unpublished and marked pending_review until someone publishes them. Grouped by type '
			. '(message, media file, topic, server, template, playlist), with ids, titles, who created them and when, and the '
			. 'control panel\'s own count for messages. Publish one with set_proclaim_<type>_state.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50, 'description' => 'Most records listed per type.'],
			],
			'additionalProperties' => false,
		];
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

		if (!$this->pcSeesAllStates($actor)) {
			throw new \RuntimeException('Permission denied: records waiting for review are unpublished, which needs Access Administration Interface (core.manage) on Proclaim to see.');
		}

		$limit  = max(1, min(200, (int) ($arguments['limit'] ?? 50)));
		$db     = $this->db;
		$groups = [];
		$total  = 0;

		foreach (ProclaimTypes::TYPES as $type => $t) {
			$cols = $db->getTableColumns($t['table'], false);

			if (!isset($cols['params'], $cols['published'])) {
				continue;
			}

			$title = $t['title'] !== '' ? $t['title'] : null;
			$query = $db->getQuery(true)
				->select($db->quoteName(['t.id', 't.params']))
				->from($db->quoteName($t['table'], 't'))
				->where($db->quoteName('t.published') . ' = 0')
				->where($db->quoteName('t.params') . ' LIKE ' . $db->quote('%"pending_review"%'))
				->order($db->quoteName('t.id') . ' DESC');

			foreach (['created', 'created_by', 'modified'] as $col) {
				if (isset($cols[$col])) {
					$query->select($db->quoteName('t.' . $col));
				}
			}

			if ($title !== null) {
				$query->select($db->quoteName('t.' . $title, 'title'));
			}

			if ($type === 'mediafile') {
				// No title of its own: its message's (and the campus rule follows the message).
				$query->select($db->quoteName('s.studytitle', 'title'))
					->join('LEFT', $db->quoteName('#__bsms_studies', 's'), $db->quoteName('s.id') . ' = ' . $db->quoteName('t.study_id'));

				if (!$actor->authorise('core.admin') && CwmlocationHelper::isEnabled()) {
					CwmlocationHelper::applySecurityFilter($query, 's');
				}
			}

			// CwmlocationHelper::applySecurityFilter() where the table carries both columns, else the access level alone.
			if (isset($cols['location_id'], $cols['access'])) {
				CwmlocationHelper::applySecurityFilter($query, 't');
			} elseif (isset($cols['access']) && !$actor->authorise('core.admin')) {
				$query->whereIn($db->quoteName('t.access'), $actor->getAuthorisedViewLevels());
			}

			$items = [];

			foreach ($db->setQuery($query)->loadAssocList() ?: [] as $row) {
				// LIKE is a pre-filter; the key must really be set (CwmmessageTable::clearPendingReview()).
				$params = json_decode((string) $row['params'], true);

				if (!\is_array($params) || empty($params['pending_review'])) {
					continue;
				}

				$items[] = [
					'id'         => (int) $row['id'],
					'title'      => isset($row['title']) ? (string) $row['title'] : null,
					'created'    => $row['created'] ?? null,
					'created_by' => isset($row['created_by']) ? (int) $row['created_by'] : null,
					'modified'   => $row['modified'] ?? null,
				];
			}

			if ($items === []) {
				continue;
			}

			$total          += \count($items);
			$groups[$type]   = [
				'label' => $t['label'],
				'count' => \count($items),
				'items' => \array_slice($items, 0, $limit),
			];
		}

		return ToolResult::json([
			'total'                        => $total,
			'by_type'                      => $groups !== [] ? $groups : new \stdClass(),
			'control_panel_message_count'  => CwmcountHelper::getPendingReviewCount('location'),
		]);
	}
}
