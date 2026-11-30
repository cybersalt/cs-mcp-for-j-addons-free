<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;

/**
 * Template writes also need core.admin on Proclaim. Stricter than Proclaim on
 * purpose: CwmtemplateController asks only the template section, but a
 * template's params hold raw HTML and layout code (teacher_templatecode,
 * custom texts, the stylesheet) that every Proclaim page prints, and which
 * template code file each page runs. Reads stay as Proclaim's REST API has them.
 */
trait TemplateAccessTrait
{
	protected function requireTypeAccess(User $actor, bool $write): void
	{
		if ($write) {
			$this->pcRequireAdmin($actor, 'Changing a template (its settings print HTML on every Proclaim page)');
		}
	}
}
