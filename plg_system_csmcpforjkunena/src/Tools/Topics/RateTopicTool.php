<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateHelper;

/** Kunena's star rating (TopicController::setrate()): 1-5 stars as this account, once per topic, not on your own topic. */
final class RateTopicTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'rate_kunena_topic'; }

	public function getDescription(): string
	{
		return 'Rate a Kunena topic 1-5 stars as the Joomla account this MCP token belongs to, through Kunena\'s own rating class '
			. '(the topic\'s average is updated). Ratings must be on in Kunena and in the topic\'s category; once per account, '
			. 'not on topics you started.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['topic_id' => ['type' => 'integer'], 'stars' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5]],
			'required'             => ['topic_id', 'stars'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$topicId = $this->requirePositiveInt($arguments, 'topic_id');
		$stars   = (int) ($arguments['stars'] ?? 0);

		if ($stars < 1 || $stars > 5) {
			throw new \InvalidArgumentException('stars must be 1 to 5.');
		}

		$result = $this->kuRun($actor, function () use ($topicId, $stars): array {
			$topic = KunenaTopicHelper::get($topicId);

			if (!$topic->exists() || !$topic->isAuthorised('read')) {
				return ['error' => 'No readable Kunena topic with id ' . $topicId . '.'];
			}

			if (!$this->kuSetting('ratingEnabled', 0) || !$topic->getCategory()->allowRatings) {
				return ['error' => 'Ratings are off (Kunena\'s ratingEnabled, or the category\'s allow_ratings).'];
			}

			$rate           = KunenaRateHelper::get($topicId);
			$rate->rate     = $stars;
			$rate->topic_id = $topicId;
			$response       = (string) $rate->save($this->kuMe());
			$topic->rating  = KunenaRateHelper::getSelected($topicId);
			$topic->save();

			return ['kunena_response' => json_decode($response, true) ?? $response, 'average' => (float) $topic->rating];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$mine = (int) $this->db->setQuery('SELECT rate FROM ' . $this->db->quoteName('#__kunena_rate') . ' WHERE topic_id = ' . $topicId . ' AND userid = ' . (int) $actor->id)->loadResult();

		return ToolResult::json(['ok' => $mine === $stars, 'topic_id' => $topicId, 'your_rating' => $mine ?: null, 'average' => $result['average'], 'kunena_response' => $result['kunena_response']], $mine !== $stars);
	}
}
