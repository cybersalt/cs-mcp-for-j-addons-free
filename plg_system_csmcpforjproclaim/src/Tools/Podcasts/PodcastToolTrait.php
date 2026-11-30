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
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Podcast feed files. Cwmpodcast::makePodcasts() writes each published
 * podcast's feed to <site root>/<filename> (the site client's path), and
 * Proclaim's form accepts any text as the file name. A name that climbs out of
 * the site root, is absolute, or is not .xml/.rss is refused here, so a feed
 * can't be written over a file outside the site or as something other than a
 * feed (a stricter rule than Proclaim's own).
 */
trait PodcastToolTrait
{
	/** The feed's path relative to the site root, or null when the name is unsafe. */
	protected function pdFeedRelative(string $filename): ?string
	{
		$name = trim(str_replace('\\', '/', $filename));

		if ($name === '' || str_contains($name, "\0") || str_starts_with($name, '/') || preg_match('#^[a-z]:#i', $name)
			|| preg_match('#(^|/)\.\.(/|$)#', $name) || !preg_match('/\.(xml|rss)$/i', $name)) {
			return null;
		}

		$relative = ltrim($name, './');
		$first    = strtolower(explode('/', $relative)[0]);

		// Not into Joomla's code folders (extension manifests, access.xml are .xml too) or hidden files.
		if (\in_array($first, ['administrator', 'api', 'bin', 'cache', 'cli', 'components', 'includes', 'installation', 'language', 'layouts', 'libraries', 'logs', 'modules', 'plugins', 'templates', 'tmp'], true)
			|| preg_match('#(^|/)\.#', $relative)) {
			return null;
		}

		return $relative;
	}

	/** Absolute path of a safe feed name, still inside the site root after resolving symlinked folders. */
	protected function pdFeedAbsolute(string $relative): ?string
	{
		$root = realpath(JPATH_SITE);

		if ($root === false) {
			return null;
		}

		// The deepest folder that exists yet (File::write() creates the rest).
		$dir = \dirname(JPATH_SITE . '/' . $relative);

		while (!is_dir($dir) && \dirname($dir) !== $dir) {
			$dir = \dirname($dir);
		}

		$real = realpath($dir);
		$root = rtrim(str_replace('\\', '/', $root), '/') . '/';

		if ($real === false || !str_starts_with(rtrim(str_replace('\\', '/', $real), '/') . '/', $root)) {
			return null;
		}

		$abs = str_replace('\\', '/', JPATH_SITE) . '/' . $relative;

		// Only ever overwrite a feed: an existing file must be a plain file that already holds RSS.
		if (is_link($abs)) {
			return null;
		}

		if (is_file($abs) && filesize($abs) > 0) {
			$head = (string) @file_get_contents($abs, false, null, 0, 4096);

			if (stripos($head, '<rss') === false) {
				return null;
			}
		}

		return $abs;
	}

	protected function pdRequireSafeFilename(string $filename): void
	{
		if ($this->pdFeedRelative($filename) === null) {
			throw new \InvalidArgumentException('filename "' . $filename . '" is not a safe feed file name. Use a path relative to the site root that ends in '
				. '.xml or .rss, without "..", hidden names or Joomla\'s code folders (e.g. "podcasts/sunday.xml"). Nothing was saved.');
		}

		$relative = (string) $this->pdFeedRelative($filename);

		if ($this->pdFeedAbsolute($relative) === null) {
			throw new \InvalidArgumentException('filename "' . $filename . '" points at an existing file that is not an RSS feed (or at a link), and a feed build would overwrite it. Pick another name. Nothing was saved.');
		}
	}

	/** Feed file facts: [site root]/name, public URL, whether it exists and when it was written. */
	protected function pdFeedInfo(string $filename): array
	{
		$relative = $this->pdFeedRelative($filename);

		if ($relative === null) {
			return ['feed_file' => null, 'feed_problem' => 'The file name is not a safe feed path, so feeds are not built while it stays (generate_proclaim_podcast_feeds refuses).'];
		}

		$abs = $this->pdFeedAbsolute($relative);

		clearstatcache();

		return [
			'feed_file'          => '[site root]/' . $relative,
			'feed_url'           => rtrim(Uri::root(), '/') . '/' . $relative,
			'feed_file_exists'   => $abs !== null && is_file($abs),
			'feed_file_written'  => $abs !== null && is_file($abs) ? gmdate('Y-m-d H:i:s', (int) filemtime($abs)) . ' UTC' : null,
		];
	}

	/** Published media files in a podcast (FIND_IN_SET on podcast_id, as Proclaim counts them). */
	protected function pdEpisodeCount(int $podcastId): int
	{
		return (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select('COUNT(*)')
				->from($this->db->quoteName('#__bsms_mediafiles'))
				->where('FIND_IN_SET(:pid, ' . $this->db->quoteName('podcast_id') . ')')
				->where($this->db->quoteName('published') . ' = 1')
				->bind(':pid', $podcastId, ParameterType::INTEGER)
		)->loadResult();
	}

	protected function pdDecorate(array $shape, array $row): array
	{
		$shape += $this->pdFeedInfo((string) ($row['filename'] ?? ''));
		$shape['episodes']         = $this->pdEpisodeCount((int) $row['id']);
		$shape['missing_settings'] = array_values(Cwmpodcast::missingSettings((object) $row));

		return $shape;
	}

	/** Absolute server paths in Proclaim's messages become [site root]. */
	protected function pdScrub(mixed $value): mixed
	{
		if (\is_array($value)) {
			return array_map(fn (mixed $v): mixed => $this->pdScrub($v), $value);
		}

		if (!\is_string($value)) {
			return $value;
		}

		foreach ([JPATH_ROOT, str_replace('\\', '/', JPATH_ROOT)] as $root) {
			$value = str_ireplace($root, '[site root]', $value);
		}

		return $value;
	}

	/** A podcast row the actor may see, or an exception. */
	protected function pdPodcastRow(int $id, User $actor): array
	{
		$row = $this->pcRow('#__bsms_podcast', $id);

		if ($row === null) {
			throw new \InvalidArgumentException('No Proclaim podcast with id ' . $id . '. Call list_proclaim_podcasts for the ids.');
		}

		$this->pcRequireCampusAccess($actor, $row, 'Podcast ' . $id);

		return $row;
	}
}
