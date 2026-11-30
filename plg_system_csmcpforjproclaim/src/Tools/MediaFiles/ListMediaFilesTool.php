<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\ListRecordsBase;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

final class ListMediaFilesTool extends ListRecordsBase
{
	use MediaFileSupportTrait;

	public function getName(): string { return 'list_proclaim_media_files'; }

	protected function type(): string { return 'mediafile'; }

	protected function extraDescription(): string
	{
		return ' Also: year (created that year), restricted (true: files whose own, message\'s or series\' access level '
			. 'guests do not have; Proclaim\'s list filter for what to move into protected storage). Each item has its '
			. 'file name or URL, server type and whether it is in protected storage.';
	}

	protected function extraProperties(): array
	{
		return [
			'year'       => ['type' => 'integer', 'description' => 'Created in this year (Proclaim\'s filter.mediaYears).'],
			'restricted' => ['type' => 'boolean', 'description' => 'Only files guests may not see (Proclaim\'s filter.restricted).'],
		];
	}

	protected function applyExtraFilters(object $model, array $arguments, User $actor): void
	{
		if (!empty($arguments['year'])) {
			$model->setState('filter.mediaYears', (int) $arguments['year']);
		}

		if (!empty($arguments['restricted'])) {
			$model->setState('filter.restricted', 1);
		}
	}

	protected function shapeItem(array $row, User $actor, bool $full): array
	{
		$shape = parent::shapeItem($row, $actor, $full);

		if ($full) {
			return $shape;
		}

		$params = $row['params'] instanceof Registry ? $row['params'] : new Registry((string) ($row['params'] ?? ''));

		$shape['server_type'] = $row['serverType'] ?? null;
		$shape['filename']    = (string) $params->get('filename', '');
		$shape['mime_type']   = (string) $params->get('mime_type', '');
		$shape['protected']   = $this->mfIsProtected($params);

		return $shape;
	}
}
