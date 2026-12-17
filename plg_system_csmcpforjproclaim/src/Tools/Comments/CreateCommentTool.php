<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\CreateRecordBase;
use Joomla\CMS\Date\Date;
use Joomla\CMS\User\User;

/**
 * Posts a comment as the MCP user through CwmcommentModel (its form needs
 * study_id and comment_date). The name shown is the account's name and
 * CwmcommentTable::check() records the account as user_id, so a comment
 * can't be posted in someone else's name.
 */
final class CreateCommentTool extends CreateRecordBase
{
	use CommentAccessTrait;

	public function getName(): string { return 'create_proclaim_comment'; }

	protected function type(): string { return 'comment'; }

	protected function extraDescription(): string
	{
		return ' The comment is posted as your account: its name is your account name (full_name cannot be set), the date is '
			. 'now unless comment_date is given. Fields: study_id (the message), comment_text, optional published, language.';
	}

	protected function preprocessData(array $data, ?array $row, User $actor): array
	{
		if (\array_key_exists('full_name', $data)) {
			throw new \InvalidArgumentException('full_name cannot be set: the comment is posted as your account (' . $actor->name . '). Nothing was saved.');
		}

		$data['full_name'] = mb_substr((string) $actor->name, 0, 50);

		if (empty($data['comment_date'])) {
			$data['comment_date'] = (new Date())->toSql();
		}

		// The column has no default; the site's storecomment() posts '*' too.
		if (empty($data['language'])) {
			$data['language'] = '*';
		}

		return $data;
	}

	/** The message must exist and be one the account may see (CwmcommentsModel's study filter). */
	protected function checkData(array $data, ?array $row, User $actor): void
	{
		$studyId = (int) ($data['study_id'] ?? 0);
		$study   = $studyId > 0 ? $this->pcRow('#__bsms_studies', $studyId) : null;

		if ($study === null) {
			throw new \InvalidArgumentException('study_id must be the id of an existing message. Nothing was saved.');
		}

		// The message's own row, so its access level and campus are checked.
		$this->pcRequireCampusAccess($actor, $study, 'Message ' . $studyId);
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->labelVisitorText($shape);
	}
}
