<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Styles;

\defined('_JEXEC') or die;

/**
 * Phoca Gallery's Styles: each row of #__phocagallery_styles is a CSS file in
 * media/com_phocagallery/css/main (type 1, shipped with Phoca Gallery and
 * replaced by its updates) or css/custom (type 2, yours). A published style
 * loads on every gallery page, or only on the menu items in menulink.
 */
trait StyleSupportTrait
{
	protected function pgStyleRow(int $id): ?array
	{
		return $id > 0
			? ($this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__phocagallery_styles') . ' WHERE id = ' . $id)->loadAssoc() ?: null)
			: null;
	}

	/** media/com_phocagallery/css/<main|custom>/<file>, relative to the site root. */
	protected function pgStylePath(array $row): string
	{
		return 'media/com_phocagallery/css/' . ((int) $row['type'] === 1 ? 'main' : 'custom') . '/' . basename((string) $row['filename']);
	}

	protected function pgFormatStyle(array $row): array
	{
		$path = $this->pgStylePath($row);

		return [
			'id'        => (int) $row['id'],
			'title'     => (string) $row['title'],
			'type'      => (int) $row['type'] === 1 ? 'main' : 'custom',
			'file'      => $path,
			'file_exists' => is_file(JPATH_ROOT . '/' . $path),
			'published' => (int) $row['published'],
			'ordering'  => (int) $row['ordering'],
			'menu_items' => array_values(array_filter(array_map('intval', explode(',', (string) $row['menulink'])))),
			'language'  => (string) $row['language'],
		];
	}
}
