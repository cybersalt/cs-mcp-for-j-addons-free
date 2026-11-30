<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Site\Helper\Cwmpodcast;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * CwmpodcastsController::validate(): Cwmpodcast::validateAllPodcasts() (every
 * published podcast) or validatePodcast() for one, the pre-build check: required
 * settings, artwork (JPEG/PNG, 1400-3000 px, square), episodes and their size,
 * type and duration, and the existing feed file parsed as RSS. The controller
 * asks core.manage only; podcasts outside the user's campus are left out.
 */
final class ValidatePodcastFeedTool extends AbstractTool
{
	use ProclaimBootTrait;
	use PodcastToolTrait;

	public function getName(): string { return 'validate_proclaim_podcast_feed'; }

	public function getDescription(): string
	{
		return 'Check podcasts before (re)building their feeds, as the Podcasts screen\'s Validate button does: required settings (title, '
			. 'description, owner name and e-mail, website, feed file name, artwork), artwork rules for Apple Podcasts (JPEG or PNG, '
			. '1400-3000 px, square), episodes missing size, type or duration, and the existing feed file read as RSS. Returns per podcast: '
			. 'valid, ready, errors, warnings, info, episode count and the feed file. podcast_id for one (it may be unpublished); otherwise every '
			. 'published podcast. Next: repair_proclaim_podcast_episodes for missing episode data, generate_proclaim_podcast_feeds.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['podcast_id' => ['type' => 'integer', 'description' => 'One podcast; omit for all published ones.']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$checker = new Cwmpodcast();
		$only    = (int) ($arguments['podcast_id'] ?? 0);
		$rows    = [];

		if ($only > 0) {
			$rows[] = $this->pdPodcastRow($only, $actor);
		} else {
			foreach ($this->db->setQuery(
				$this->db->getQuery(true)
					->select('*')
					->from($this->db->quoteName('#__bsms_podcast'))
					->where($this->db->quoteName('published') . ' = 1')
					->order($this->db->quoteName('id'))
			)->loadAssocList() ?: [] as $row) {
				try {
					$this->pcRequireCampusAccess($actor, $row, 'Podcast ' . $row['id']);
					$rows[] = $row;
				} catch (\RuntimeException) {
				}
			}
		}

		$out   = [];
		$ready = 0;

		foreach ($rows as $row) {
			// A name outside the site root is never read (validatePodcast() would open it).
			if ($this->pdFeedRelative((string) $row['filename']) === null) {
				$row['filename'] = '';
			}

			$result = $this->pdScrub($checker->validatePodcast((object) $row));
			$ready += !empty($result['ready']) ? 1 : 0;

			$out[] = $this->pdFeedInfo((string) $row['filename']) + [
				'podcast_id' => (int) $row['id'],
				'title'      => (string) $row['title'],
				'state'      => $this->pcStateName((int) $row['published']),
				'valid'      => (bool) $result['valid'],
				'ready'      => (bool) $result['ready'],
				'episodes'   => (int) $result['media_count'],
				'errors'     => array_values($result['errors']),
				'warnings'   => array_values($result['warnings']),
				'info'       => array_values($result['info']),
			];
		}

		return ToolResult::json(['count' => \count($out), 'ready' => $ready, 'not_ready' => \count($out) - $ready, 'podcasts' => $out]);
	}
}
