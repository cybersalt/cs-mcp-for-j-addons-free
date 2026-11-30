<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MessageTypes;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\CreateRecordBase;

final class CreateMessageTypeTool extends CreateRecordBase
{
	public function getName(): string { return 'create_proclaim_message_type'; }

	protected function type(): string { return 'messagetype'; }
}
