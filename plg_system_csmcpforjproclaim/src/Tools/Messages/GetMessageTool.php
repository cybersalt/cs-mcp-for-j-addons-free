<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\GetRecordBase;
use Joomla\CMS\User\User;

final class GetMessageTool extends GetRecordBase
{
	use MessageSupportTrait;

	public function getName(): string { return 'get_proclaim_message'; }

	protected function type(): string { return 'message'; }

	protected function extraDescription(): string
	{
		return ', with its teachers (first = primary), scripture references (readable and parsed), topics (translated '
			. 'names), media files (server, file name or URL, plays, downloads), the series/type/location names and, when '
			. 'published, the site URL. Next: update_proclaim_message, get_proclaim_media_file, suggest_proclaim_message_topics';
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->msgDecorate(parent::decorateItem($shape, $row, $actor), $row, $actor);
	}
}
