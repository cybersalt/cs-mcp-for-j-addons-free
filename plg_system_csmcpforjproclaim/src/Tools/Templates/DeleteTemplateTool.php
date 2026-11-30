<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\DeleteRecordBase;

final class DeleteTemplateTool extends DeleteRecordBase
{
	use TemplateAccessTrait;

	public function getName(): string { return 'delete_proclaim_template'; }

	protected function type(): string { return 'template'; }

	protected function extraDescription(): string
	{
		return ' Also needs Configure ACL & Options (core.admin) on Proclaim: template settings print HTML on every Proclaim page.';
	}
}
