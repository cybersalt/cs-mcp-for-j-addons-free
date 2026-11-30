<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\SetRecordStateBase;

/** Campus is the message's (CommentAccessTrait). */
final class SetCommentStateTool extends SetRecordStateBase
{
	use CommentAccessTrait;

	public function getName(): string { return 'set_proclaim_comment_state'; }

	protected function type(): string { return 'comment'; }
}
