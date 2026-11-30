<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\ListRecordsBase;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\User\User;

/**
 * Messages through Proclaim's admin list model (campus filter, ordering
 * whitelist), selecting what the REST API's list selects
 * (SermonsController::LIST_SELECT), plus the filters the admin model has no
 * state for: topic, scripture, pending review and language.
 */
final class ListMessagesTool extends ListRecordsBase
{
	use MessageSupportTrait;

	/** SermonsController::LIST_SELECT, plus the columns the field list names. */
	private const LIST_SELECT = [
		'study.id', 'study.published', 'study.studydate', 'study.studytitle', 'study.studyintro', 'study.alias',
		'study.ordering', 'study.hits', 'study.language', 'study.access', 'study.publish_up', 'study.publish_down',
		'study.params', 'study.checked_out', 'study.checked_out_time',
		'study.studynumber', 'study.messagetype', 'study.location_id',
	];

	public function getName(): string { return 'list_proclaim_messages'; }

	protected function type(): string { return 'message'; }

	protected function extraDescription(): string
	{
		return ' Also: topic (topic id), scripture ("Romans 8", "1 Cor 13": messages with a reference in that book and '
			. 'inside those chapters, the way Proclaim\'s site filter matches), pending_review (true: only records saved '
			. 'for review by someone without Edit State). For a site visitor\'s view of messages on a passage, use '
			. 'search_proclaim_messages_by_scripture.';
	}

	protected function extraProperties(): array
	{
		return [
			'topic'          => ['type' => 'integer', 'description' => 'Only messages tagged with this topic id (list_proclaim_topics).'],
			'scripture'      => ['type' => 'string', 'description' => 'A book, or a book and chapters: "Romans", "Rom 8", "Romans 8-9". Parsed by Proclaim\'s own scripture parser.'],
			'pending_review' => ['type' => 'boolean', 'description' => 'true: only messages waiting for review; false: none of them.'],
		];
	}

	protected function applyExtraFilters(object $model, array $arguments, User $actor): void
	{
		$model->setState('list.select', implode(', ', self::LIST_SELECT));

		$db    = $this->db;
		$where = [];

		if (!empty($arguments['topic'])) {
			$topic   = (int) $arguments['topic'];
			$where[] = 'EXISTS (' . $db->getQuery(true)
				->select('1')
				->from($db->quoteName('#__bsms_studytopics', 'mcpst'))
				->where($db->quoteName('mcpst.study_id') . ' = ' . $db->quoteName('study.id'))
				->where($db->quoteName('mcpst.topic_id') . ' = ' . $topic) . ')';
		}

		if (isset($arguments['scripture']) && trim((string) $arguments['scripture']) !== '') {
			[$book, $from, $to] = $this->msgParseScripture((string) $arguments['scripture']);
			$where[] = $this->msgScriptureExists($book, $from, $to);
		}

		if (\array_key_exists('pending_review', $arguments) && $arguments['pending_review'] !== null) {
			// CwmcountHelper::getPendingReviewCount(): unpublished and carrying the key.
			$where[] = (bool) $arguments['pending_review']
				? '(' . $db->quoteName('study.published') . ' = 0 AND ' . $db->quoteName('study.params') . ' LIKE ' . $db->quote('%"pending_review"%') . ')'
				: 'NOT (' . $db->quoteName('study.published') . ' = 0 AND COALESCE(' . $db->quoteName('study.params') . ', ' . $db->quote('') . ') LIKE ' . $db->quote('%"pending_review"%') . ')';
		}

		// The admin model accepts filter.language into its state but never applies it.
		if (!empty($arguments['language'])) {
			$where[] = $db->quoteName('study.language') . ' = ' . $db->quote(preg_replace('/[^A-Za-z0-9_*\-]/', '', (string) $arguments['language']));
		}

		if ($where === []) {
			return;
		}

		// The base sets these right after this hook. Set the same values first, so
		// the query built (and extended) here is the one getItems() and getTotal()
		// reuse: ListModel keeps its query while the store id is unchanged.
		if (!empty($arguments['ordering'])) {
			$model->setState('list.ordering', (string) $arguments['ordering']);
		}

		if (!empty($arguments['direction'])) {
			$model->setState('list.direction', strtolower((string) $arguments['direction']) === 'desc' ? 'DESC' : 'ASC');
		}

		$model->setState('list.limit', $this->pcLimit($arguments));
		$model->setState('list.start', $this->pcOffset($arguments));

		$query = \Closure::bind(static fn (object $m): object => $m->_getListQuery(), null, ListModel::class)($model);

		foreach ($where as $condition) {
			$query->where($condition);
		}
	}

	/** The list query's joined names and totals, which the field list alone leaves out. */
	protected function shapeItem(array $row, User $actor, bool $full): array
	{
		$shape = parent::shapeItem($row, $actor, $full);

		if ($full) {
			return $shape;
		}

		$shape['teacher_name']      = $row['teachername'] ?? null;
		$shape['series_name']       = $row['series_text'] ?? null;
		$shape['message_type_name'] = isset($row['messageType']) ? Text::_((string) $row['messageType']) : null;
		$shape['location_name']     = $row['location_text'] ?? null;
		$shape['total_plays']       = (int) ($row['totalplays'] ?? 0);
		$shape['total_downloads']   = (int) ($row['totaldownloads'] ?? 0);
		$shape['pending_review']    = (int) ($row['published'] ?? 1) === 0 && str_contains((string) ($row['params'] ?? ''), '"pending_review"');

		return $shape;
	}
}
