<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmlogHelper;
use CWM\Component\Proclaim\Site\Helper\Cwmpodcast;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * CwmpodcastsController::writeXMLFile(): Cwmpodcast::makePodcasts(), which
 * rebuilds the feed of EVERY published podcast in one run (Proclaim has no
 * one-feed build). The Podcasts toolbar shows the button with Create on
 * Proclaim's podcast permissions (View/Cwmpodcasts/HtmlView.php), so that is
 * asked here.
 */
final class GeneratePodcastFeedsTool extends AbstractTool
{
	use ProclaimBootTrait;
	use PodcastToolTrait;

	public function getName(): string { return 'generate_proclaim_podcast_feeds'; }

	public function getDescription(): string
	{
		return 'Write the podcast RSS feed files, as the Podcasts screen\'s "Write XML Files" button (and the podcast scheduled task) do. '
			. 'Proclaim always rebuilds every published podcast\'s feed in one run; podcast_id only narrows the report to that podcast. '
			. 'Returns, per podcast, the feed file ([site root]/name), its URL, whether it was written in this run, and Proclaim\'s message '
			. '(e.g. no media files, missing settings). Run validate_proclaim_podcast_feed first to see problems. Needs Create on '
			. 'Proclaim\'s podcast permissions. Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'podcast_id' => ['type' => 'integer', 'description' => 'Report only this podcast (all published feeds are still rebuilt).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);
		$this->pcRequireCreate($actor, 'podcast', 'podcast');

		$only = (int) ($arguments['podcast_id'] ?? 0);

		if ($only > 0) {
			$this->pdPodcastRow($only, $actor);
		}

		$podcasts = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['id', 'title', 'filename']))
				->from($this->db->quoteName('#__bsms_podcast'))
				->where($this->db->quoteName('published') . ' = 1')
				->order($this->db->quoteName('id'))
		)->loadAssocList() ?: [];

		if ($podcasts === []) {
			return ToolResult::json(['ok' => true, 'podcasts' => [], 'message' => 'No published podcast: nothing to build.']);
		}

		// makePodcasts() writes to <site root>/<filename> for every published podcast; refuse the run if any name would escape it.
		$before = [];

		foreach ($podcasts as $p) {
			$relative = $this->pdFeedRelative((string) $p['filename']);
			$abs      = $relative !== null ? $this->pdFeedAbsolute($relative) : null;

			if ($abs === null) {
				throw new \RuntimeException('Podcast ' . $p['id'] . ' ("' . $p['title'] . '") has the feed file name "' . $p['filename'] . '", which is not a safe path inside '
					. 'the site (it must be relative, end in .xml or .rss, have no "..", stay out of Joomla\'s code folders, and an existing file there must already be an RSS feed, not a link). '
					. 'Proclaim builds every feed in one run, so none was built. '
					. 'Fix it with update_proclaim_podcast first.');
			}

			clearstatcache(true, $abs);
			$before[(int) $p['id']] = ['abs' => $abs, 'relative' => $relative, 'mtime' => is_file($abs) ? filemtime($abs) : null, 'size' => is_file($abs) ? filesize($abs) : null];
		}

		$builder = new Cwmpodcast();
		$start   = time();

		try {
			$message = $builder->makePodcasts();
		} catch (\Throwable $e) {
			CwmlogHelper::error('Building the podcast feeds failed: ' . $e->getMessage());

			throw new \RuntimeException('Proclaim could not build the feeds: ' . $this->pdScrub($e->getMessage()));
		}

		$lines   = array_values(array_filter(array_map(fn (string $l): string => $this->pdScrub(trim(html_entity_decode(strip_tags($l)))), explode('<br />', $message))));
		$out     = [];
		$written = [];

		foreach ($podcasts as $p) {
			$id   = (int) $p['id'];
			$info = $before[$id];

			clearstatcache(true, $info['abs']);
			$now   = is_file($info['abs']) ? ['mtime' => filemtime($info['abs']), 'size' => filesize($info['abs'])] : null;
			$fresh = $now !== null && ($info['mtime'] === null || $now['mtime'] >= $start || $now['mtime'] !== $info['mtime'] || $now['size'] !== $info['size']);

			if ($fresh) {
				$written[] = '[site root]/' . $info['relative'];
				$this->pcLog('UPDATED', (string) $p['title'], 'podcast', $id);
			}

			if ($only > 0 && $id !== $only) {
				continue;
			}

			$said = array_values(array_filter($lines, static fn (string $l): bool => str_contains($l, (string) $p['title']) || str_contains($l, $info['relative'])));

			$out[] = $this->pdFeedInfo((string) $p['filename']) + [
				'podcast_id' => $id,
				'title'      => (string) $p['title'],
				'written'    => $fresh,
				'bytes'      => $now['size'] ?? null,
				'message'    => $said !== [] ? implode(' ', $said) : null,
			];
		}

		if ($only > 0 && $out === []) {
			$out[] = ['podcast_id' => $only, 'written' => false, 'message' => 'Podcast ' . $only . ' is not published, so Proclaim does not build its feed.'];
		}

		return ToolResult::json([
			'ok'            => $builder->getFailedFeedCount() === 0,
			'failed_feeds'  => $builder->getFailedFeedCount(),
			'files_written' => $written,
			'podcasts'      => $out,
			'report'        => $lines,
		]);
	}
}
