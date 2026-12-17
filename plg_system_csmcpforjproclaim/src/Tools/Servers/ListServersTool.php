<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\ListRecordsBase;
use Joomla\CMS\User\User;

final class ListServersTool extends ListRecordsBase
{
	use ServerToolTrait;

	public function getName(): string { return 'list_proclaim_servers'; }

	protected function type(): string { return 'server'; }

	protected function extraDescription(): string
	{
		return ' Credentials are never listed; each server\'s connection lists which credentials are filled in, by name only, '
			. 'like the Connection column on Proclaim\'s Servers list (Proclaim 10.7.16+), and get_proclaim_server shows whether each '
			. 'one is set. type filters by server type key (list_proclaim_server_types).';
	}

	protected function extraProperties(): array
	{
		return ['location' => ['type' => 'integer', 'description' => 'Filter by location (campus) id.']];
	}

	/**
	 * The Servers list's Connection column (10.7.16, CwmserversModel::
	 * getConnectionBadges() → CWMAddon::getConnectionBadges()): the names of the
	 * credentials filled in, never their values. Not for read rule "api"
	 * accounts, which don't see a server's settings.
	 */
	protected function shapeItem(array $row, User $actor, bool $full): array
	{
		$shape = parent::shapeItem($row, $actor, $full);

		if ($full || !$this->pcSeesAllStates($actor)) {
			return $shape;
		}

		$addon = $this->svAddon(strtolower((string) ($row['type'] ?? '')));

		if ($addon === null || !method_exists($addon, 'getConnectionBadges')) {
			return $shape;
		}

		$params = json_decode((string) ($this->pcRow('#__bsms_servers', (int) $row['id'])['params'] ?? ''), true);

		try {
			$keys = (array) $addon->getConnectionBadges(\is_array($params) ? $params : []);
		} catch (\Throwable) {
			$keys = [];
		}

		$shape['connection'] = array_values(array_map(static fn ($key): string => strip_tags(\Joomla\CMS\Language\Text::_((string) $key)), $keys));

		return $shape;
	}

	protected function applyExtraFilters(object $model, array $arguments, User $actor): void
	{
		if (!empty($arguments['location'])) {
			$model->setState('filter.location', (int) $arguments['location']);
		}
	}
}
