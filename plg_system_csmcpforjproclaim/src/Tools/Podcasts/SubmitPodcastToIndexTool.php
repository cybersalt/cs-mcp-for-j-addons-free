<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmpodcastIndexHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * CwmpodcastController::submitToIndex(): the Directory Submission card on a
 * podcast's edit form sends the feed URL to Podcast Index with the API key and
 * secret from Proclaim's options (CwmpodcastIndexHelper::submitFeed()). The
 * controller asks core.manage; the card is on the edit form, so Edit on the
 * podcast is asked too.
 */
final class SubmitPodcastToIndexTool extends AbstractTool
{
	use ProclaimBootTrait;
	use PodcastToolTrait;

	public function getName(): string { return 'submit_proclaim_podcast_to_index'; }

	public function getDescription(): string
	{
		return 'Submit a podcast\'s feed URL to Podcast Index (podcastindex.org, the open directory many podcast apps read), as the '
			. 'Directory Submission card on the podcast\'s edit form does. Needs the Podcast Index API key and secret in Proclaim\'s options. '
			. 'Without confirm: shows the feed URL that would be sent and whether the keys are set. With confirm: true: sends it and returns '
			. 'Podcast Index\'s answer. Build the feed first (generate_proclaim_podcast_feeds). Needs Edit on the podcast. Contacts Podcast Index.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'podcast_id' => ['type' => 'integer'],
				'confirm'    => ['type' => 'boolean', 'description' => 'true sends the feed to Podcast Index.'],
			],
			'required'             => ['podcast_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$id  = $this->requirePositiveInt($arguments, 'podcast_id');
		$row = $this->pdPodcastRow($id, $actor);
		$this->pcRequireEdit($actor, 'podcast', '#__bsms_podcast', $row, 'podcast');

		$params  = ComponentHelper::getParams('com_proclaim');
		$key     = (string) $params->get('podcastindex_api_key', '');
		$secret  = (string) $params->get('podcastindex_api_secret', '');
		$feed    = $this->pdFeedInfo((string) $row['filename']);
		$keysSet = $key !== '' && $secret !== '';

		if (($arguments['confirm'] ?? false) !== true) {
			return ToolResult::json([
				'preview'          => true,
				'podcast_id'       => $id,
				'title'            => (string) $row['title'],
				'feed_url'         => $feed['feed_url'] ?? null,
				'feed_file_exists' => $feed['feed_file_exists'] ?? false,
				'api_keys_set'     => $keysSet,
				'next'             => !$keysSet
					? Text::_('JBS_PDC_SUBMIT_ERROR_NO_API_KEYS') . ' (A Super User sets them in Proclaim\'s options.)'
					: 'Call again with confirm: true to submit the feed URL.',
			]);
		}

		if (!$keysSet) {
			throw new \RuntimeException(Text::_('JBS_PDC_SUBMIT_ERROR_NO_API_KEYS') . ' Nothing was sent.');
		}

		if (empty($feed['feed_url'])) {
			throw new \RuntimeException(Text::_('JBS_PDC_SUBMIT_ERROR_NO_FEED') . ' Nothing was sent.');
		}

		try {
			$result = (new CwmpodcastIndexHelper($key, $secret))->submitFeed($feed['feed_url']);
		} catch (\Throwable $e) {
			throw new \RuntimeException('Podcast Index refused the submission: ' . str_replace([$key, $secret], '[hidden]', $e->getMessage()));
		}

		return ToolResult::json([
			'ok'         => true,
			'podcast_id' => $id,
			'feed_url'   => $feed['feed_url'],
			'message'    => Text::sprintf('JBS_PDC_SUBMIT_SUCCESS', (string) $row['title']),
			'response'   => json_decode((string) json_encode($result), true),
		]);
	}
}
