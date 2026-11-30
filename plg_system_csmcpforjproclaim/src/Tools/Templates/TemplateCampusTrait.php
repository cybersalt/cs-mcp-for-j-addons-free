<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmlocationHelper;
use Joomla\CMS\User\User;

/**
 * CwmtemplateController::allowEdit() / CwmtemplatecodeController::allowEdit():
 * with campus filtering on, someone who is not a Super User may only change a
 * record assigned to one of their campuses. Shared ones (no campus) are
 * read-only for them: copy_proclaim_template first.
 */
trait TemplateCampusTrait
{
	protected function requireOwnCampus(array $row, User $actor, string $what): void
	{
		if ($actor->authorise('core.admin') || !CwmlocationHelper::isEnabled()) {
			return;
		}

		$locationId = (int) ($row['location_id'] ?? 0);

		if ($locationId === 0) {
			throw new \RuntimeException('Permission denied: ' . $what . ' is shared by every campus, so only a Super User may change it, as in Proclaim. '
				. 'Copy it (copy_proclaim_template) and change the copy.');
		}

		$accessible = CwmlocationHelper::getUserLocations((int) $actor->id);

		if ($accessible !== [] && !\in_array($locationId, $accessible, true)) {
			throw new \RuntimeException('Permission denied: ' . $what . ' belongs to a campus your account cannot manage.');
		}
	}
}
