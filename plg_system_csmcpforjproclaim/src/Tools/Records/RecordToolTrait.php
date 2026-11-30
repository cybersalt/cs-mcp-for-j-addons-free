<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimTypes;
use Joomla\CMS\User\User;

/**
 * The per-type hooks the record tools share. A record tool names its type
 * (ProclaimTypes key) and overrides only what its type does differently.
 */
trait RecordToolTrait
{
	/** ProclaimTypes key: message, mediafile, teacher, serie, topic, location, ... */
	abstract protected function type(): string;

	protected function t(): array
	{
		return ProclaimTypes::get($this->type());
	}

	/** Extra permission a type needs on top of its section ACL (templates: core.admin; template code: Super User). */
	protected function requireTypeAccess(User $actor, bool $write): void
	{
	}

	/** Add related data to one record (teachers, scriptures, media files, ...). */
	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		$site = $this->t()['site'] ?? null;

		if ($site !== null && (int) ($row['published'] ?? 0) === 1) {
			$shape['url'] = $this->pcSiteUrl($site, (int) $row['id']);
		}

		return $shape;
	}

	/** Shape one row for output: the type's field list, secrets redacted, then decorated. */
	protected function shapeItem(array $row, User $actor, bool $full): array
	{
		$t     = $this->t();
		$shape = $this->pcShape($row, $full ? $t['itemFields'] : $t['listFields']);

		// "status", not "state": locations have a state column (the address).
		if (isset($shape['published'])) {
			$shape['status'] = $this->pcStateName((int) $shape['published']);
		}

		if (isset($shape['params']) && \is_array($shape['params'])) {
			$shape['params'] = $this->pcRedactSecrets($shape['params']);
			$shape['pending_review'] = !empty($shape['params']['pending_review']);
		}

		return $full ? $this->decorateItem($shape, $row, $actor) : $shape;
	}

	/** Load + read checks for one record: exists, campus, type access. */
	protected function loadForRead(int $id, User $actor): array
	{
		$t   = $this->t();
		$row = $this->pcRow($t['table'], $id);

		if ($row === null) {
			throw new \InvalidArgumentException('No Proclaim ' . $t['label'] . ' with id ' . $id . '.');
		}

		$this->pcRequireCampusAccess($actor, $row, ucfirst($t['label']) . ' ' . $id);

		if (!$this->pcSeesAllStates($actor) && isset($row['published']) && !\in_array((int) $row['published'], [1, 2], true)) {
			throw new \InvalidArgumentException('No Proclaim ' . $t['label'] . ' with id ' . $id . ' that your account may see (only published and archived ones without Access Administration Interface).');
		}

		return $row;
	}
}
