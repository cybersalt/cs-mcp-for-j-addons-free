<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Table\CwmtemplatecodeTable;
use Joomla\CMS\User\User;

/**
 * Template code is PHP that Proclaim writes into the site's layout folders and
 * the front end runs (access.xml: create/edit "are equivalent to Super User").
 * So on top of the section permissions the record tools already ask:
 *
 *   - every write (create, update, state, delete): Super User;
 *   - reads: core.admin on Proclaim, because Proclaim's own export treats
 *     showing template code as needing more than admin access.
 *
 * Saves go through CwmtemplatecodeModel → CwmtemplatecodeTable::check()/store(),
 * which refuses reserved and shipped layout names and writes
 * default_<filename>.php; delete() removes it (shipped layouts are kept).
 */
trait TemplateCodeAccessTrait
{
	protected function requireTypeAccess(User $actor, bool $write): void
	{
		if ($write) {
			$this->pcRequireSuperUser($actor, 'Changing template code (PHP the site runs)');

			return;
		}

		$this->pcRequireAdmin($actor, 'Reading template code');
	}

	/** Where Proclaim keeps the layout file, and whether it is there and current. */
	protected function layoutFileInfo(array $row): array
	{
		$type     = (int) ($row['type'] ?? 0);
		$filename = (string) ($row['filename'] ?? '');
		$path     = CwmtemplatecodeTable::layoutPathForRecord($type, $filename);

		if ($path === null) {
			return ['path' => null, 'exists' => false, 'note' => 'No layout path: unknown type or a filename Proclaim does not accept.'];
		}

		$exists = is_file($path);
		$info   = [
			'path'          => '[site root]/' . CwmtemplatecodeTable::LAYOUT_DIRECTORIES[$type] . '/default_' . trim($filename) . '.php',
			'exists'        => $exists,
			'shipped_layout' => CwmtemplatecodeTable::isShippedLayout($type, $filename),
		];

		if ($exists) {
			$info['matches_record'] = (string) file_get_contents($path) === CwmtemplatecodeTable::layoutFileContents((string) ($row['templatecode'] ?? ''));
		}

		return $info;
	}
}
