<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\ListRecordsBase;
use Joomla\CMS\User\User;

final class ListCommentsTool extends ListRecordsBase
{
	use CommentAccessTrait;

	public function getName(): string { return 'list_proclaim_comments'; }

	protected function type(): string { return 'comment'; }

	protected function extraDescription(): string
	{
		return ' Also filters by message (study_id) and campus (location). Moderate with set_proclaim_comment_state. '
			. $this->visitorNote();
	}

	protected function extraProperties(): array
	{
		return [
			'study_id' => ['type' => 'integer', 'description' => 'Only comments on this message.'],
			'location' => ['type' => 'integer', 'description' => 'Only comments on messages of this location (campus).'],
		];
	}

	/** CwmcommentsModel's filter.study_id (set by the REST API) and filter.location. */
	protected function applyExtraFilters(object $model, array $arguments, User $actor): void
	{
		foreach (['study_id', 'location'] as $key) {
			if (!empty($arguments[$key])) {
				$model->setState('filter.' . $key, (int) $arguments[$key]);
			}
		}
	}

	protected function shapeItem(array $row, User $actor, bool $full): array
	{
		$shape = parent::shapeItem($row, $actor, $full);

		if (isset($row['studytitle'])) {
			$visible = $this->pcSeesAllStates($actor)
				|| \in_array((int) ($this->pcRow('#__bsms_studies', (int) ($row['study_id'] ?? 0))['published'] ?? -1), [1, 2], true);
			$shape['message_title'] = $visible ? (string) $row['studytitle'] : null;
		}

		return $this->labelVisitorText($shape);
	}
}
