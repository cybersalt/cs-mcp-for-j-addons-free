<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\GetRecordBase;
use Joomla\CMS\User\User;

/** One server: credentials only as "set"/"not set", plus capabilities and the YouTube connection. */
final class GetServerTool extends GetRecordBase
{
	use ServerToolTrait;

	public function getName(): string { return 'get_proclaim_server'; }

	protected function type(): string { return 'server'; }

	protected function extraDescription(): string
	{
		return ': type, params and media defaults with every credential (API keys, client secrets, OAuth and stream tokens) shown only as '
			. '"set" or "not set", which credentials the type has, how many media files use it, what the platform supports and, for YouTube, '
			. 'whether OAuth is connected, today\'s API quota and the admin link a Super User opens in a browser to connect. '
			. 'Next: update_proclaim_server, test_proclaim_server_connection, query_proclaim_server_platform';
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->svDecorate(parent::decorateItem($shape, $row, $actor), $row, $actor);
	}
}
