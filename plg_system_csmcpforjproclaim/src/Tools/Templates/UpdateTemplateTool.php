<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\UpdateRecordBase;
use Joomla\CMS\User\User;

final class UpdateTemplateTool extends UpdateRecordBase
{
	use TemplateAccessTrait;
	use TemplateCampusTrait;

	public function getName(): string { return 'update_proclaim_template'; }

	protected function type(): string { return 'template'; }

	protected function extraDescription(): string
	{
		return ' Also needs Configure ACL & Options (core.admin) on Proclaim: template settings print HTML on every Proclaim page. '
			. 'The default template (id 1) cannot be unpublished. With campus filtering on, a template shared by all campuses '
			. 'is for Super Users to change; copy it with copy_proclaim_template.';
	}

	/** CwmtemplateController::allowEdit()'s campus rule. */
	protected function preprocessData(array $data, ?array $row, User $actor): array
	{
		if ($row !== null) {
			$this->requireOwnCampus($row, $actor, 'Template ' . (int) $row['id']);

			// CwmtemplateModel::save() refuses this with only a queued message, which would read as saved.
			if ((int) $row['id'] === 1 && (int) ($data['published'] ?? 1) !== 1) {
				throw new \RuntimeException('The default template (id 1) cannot be unpublished, archived or trashed, as in Proclaim. Nothing was saved.');
			}
		}

		return $data;
	}
}
