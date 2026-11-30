<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\UpdateRecordBase;
use Joomla\CMS\User\User;

/** Campus is the message's (CommentAccessTrait); the commenter's e-mail and user id can't be changed. */
final class UpdateCommentTool extends UpdateRecordBase
{
	use CommentAccessTrait;

	public function getName(): string { return 'update_proclaim_comment'; }

	protected function type(): string { return 'comment'; }

	protected function extraDescription(): string
	{
		return ' To approve or hide a comment use set_proclaim_comment_state. ' . $this->visitorNote();
	}

	/** Moving a comment to another message needs that message to be visible too. */
	protected function checkData(array $data, ?array $row, User $actor): void
	{
		if ($row !== null && (int) ($data['study_id'] ?? 0) !== (int) $row['study_id']) {
			if ($this->pcRow('#__bsms_studies', (int) ($data['study_id'] ?? 0)) === null) {
				throw new \InvalidArgumentException('study_id must be the id of an existing message. Nothing was saved.');
			}

			$this->pcRequireCampusAccess($actor, ['study_id' => (int) $data['study_id']], 'Message ' . (int) $data['study_id']);
		}
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->labelVisitorText($shape);
	}
}
