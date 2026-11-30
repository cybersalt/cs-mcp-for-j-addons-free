<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\GetRecordBase;
use Joomla\CMS\User\User;

final class GetPodcastTool extends GetRecordBase
{
	use PodcastToolTrait;

	public function getName(): string { return 'get_proclaim_podcast'; }

	protected function type(): string { return 'podcast'; }

	protected function extraDescription(): string
	{
		return ', plus its feed file ([site root]/name), public feed URL, whether the file exists and when it was last written, how many '
			. 'published episodes (media files) it has, and the feed settings still missing. Next: validate_proclaim_podcast_feed, '
			. 'generate_proclaim_podcast_feeds';
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->pdDecorate(parent::decorateItem($shape, $row, $actor), $row);
	}
}
