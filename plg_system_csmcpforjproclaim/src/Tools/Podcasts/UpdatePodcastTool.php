<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\UpdateRecordBase;
use Joomla\CMS\User\User;

final class UpdatePodcastTool extends UpdateRecordBase
{
	use PodcastToolTrait;

	public function getName(): string { return 'update_proclaim_podcast'; }

	protected function type(): string { return 'podcast'; }

	protected function extraDescription(): string
	{
		return ' filename is the feed file, relative to the site root, ending in .xml or .rss (no ".."). Feed files are written by '
			. 'generate_proclaim_podcast_feeds, not on save.';
	}

	/** The feed file name must stay inside the site root (see PodcastToolTrait). */
	protected function checkData(array $data, ?array $row, User $actor): void
	{
		if (\array_key_exists('filename', $data) && ($row === null || (string) $data['filename'] !== (string) ($row['filename'] ?? ''))) {
			$this->pdRequireSafeFilename((string) $data['filename']);
		}
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->pdDecorate(parent::decorateItem($shape, $row, $actor), $row);
	}
}
