<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\GetRecordBase;
use Joomla\CMS\User\User;

final class GetCommentTool extends GetRecordBase
{
	use CommentAccessTrait;

	public function getName(): string { return 'get_proclaim_comment'; }

	protected function type(): string { return 'comment'; }

	protected function extraDescription(): string
	{
		return ' (never the commenter\'s e-mail address or user id), with the message it is on. ' . rtrim($this->visitorNote(), '.');
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		$study = $this->pcRow('#__bsms_studies', (int) $row['study_id']);

		// Without Access Administration Interface only published and archived messages are visible (as in the REST API).
		if ($study !== null && ($this->pcSeesAllStates($actor) || \in_array((int) $study['published'], [1, 2], true))) {
			$shape['message'] = ['id' => (int) $study['id'], 'title' => (string) $study['studytitle']];
		}

		$shape = $this->labelVisitorText($shape);
		$shape['note'] = $this->visitorNote();

		return $shape;
	}
}
