<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\SetRecordStateBase;

final class SetMessageStateTool extends SetRecordStateBase
{
	public function getName(): string { return 'set_proclaim_message_state'; }

	protected function type(): string { return 'message'; }
}
