<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Polls;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;

/**
 * Add a poll to a topic, or change it, the way Kunena's edit form does
 * (TopicController::edit(), poll part): "poll.create" for a new poll, and
 * "poll.edit" plus Kunena's allowUserEditPoll rule (no editing once voted
 * unless allowed) for an existing one. KunenaPoll::save() writes the options;
 * an option whose text changes keeps its votes, a removed option is deleted.
 */
final class SetPollTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_poll'; }

	public function getDescription(): string
	{
		return 'Add a poll to a Kunena topic or change its poll: title, the full list of options (an existing option whose text is '
			. 'unchanged keeps its votes; rename changes an option\'s text and keeps its votes; an option left out is deleted '
			. 'with its votes) and an optional end date. The category must allow polls. Kunena\'s rules decide who may create '
			. 'or edit a poll.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'topic_id' => ['type' => 'integer'],
				'title'    => ['type' => 'string', 'description' => 'Poll question (max 150).'],
				'options'  => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The options, in order. At least 2.'],
				'rename'   => [
					'type'        => 'array',
					'description' => 'Existing options to rename, keeping their votes: [{id, text}]. Do not repeat them in options.',
					'items'       => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'text' => ['type' => 'string']]],
				],
				'ends'     => ['type' => 'string', 'description' => 'Optional end date (UTC). Empty string removes it.'],
			],
			'required'             => ['topic_id', 'title', 'options'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$topicId = $this->requirePositiveInt($arguments, 'topic_id');
		$title   = trim((string) ($arguments['title'] ?? ''));
		$texts   = array_values(array_filter(array_map(static fn ($o): string => trim((string) $o), (array) ($arguments['options'] ?? [])), static fn (string $o): bool => $o !== ''));
		$renames = [];

		foreach ((array) ($arguments['rename'] ?? []) as $r) {
			$r = (array) $r;

			if (!empty($r['id']) && trim((string) ($r['text'] ?? '')) !== '') {
				$renames[(int) $r['id']] = trim((string) $r['text']);
			}
		}

		$options = $texts;

		if ($title === '' || \count($options) < 2) {
			throw new \InvalidArgumentException('A poll needs a title and at least two options. Nothing was saved.');
		}

		if (mb_strlen($title) > 150) {
			throw new \InvalidArgumentException('title is longer than the 150 characters Kunena holds. Nothing was saved.');
		}

		foreach (array_merge($options, $renames) as $text) {
			if (mb_strlen($text) > 100) {
				throw new \InvalidArgumentException('An option is longer than the 100 characters Kunena holds. Nothing was saved.');
			}
		}

		$result = $this->kuRun($actor, function () use ($arguments, $topicId, $title, $options, $renames): array {
			$topic = KunenaTopicHelper::get($topicId, true);

			if (!$topic->exists()) {
				return ['error' => 'No Kunena topic with id ' . $topicId . '.'];
			}

			if (!$topic->getCategory()->allowPolls) {
				return ['error' => 'Polls are switched off in this topic\'s category (allowPolls).'];
			}

			$poll     = $topic->getPoll();
			$creating = !(int) $topic->poll_id;

			// Kunena adds or changes a poll only through the edit form of the
			// topic's first post, so that post's edit right comes first.
			$denied = \Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper::get((int) $topic->first_post_id)->tryAuthorise('edit', null, false);

			if ($denied) {
				return ['error' => 'Kunena refuses this for this account: a poll is set through the topic\'s first post, which this account may not edit (' . $denied->getMessage() . ').'];
			}

			if ($creating) {
				$denied = $topic->tryAuthorise('poll.create', null, false);
			} else {
				$denied = $topic->tryAuthorise('poll.edit', null, false);

				if (!$denied && !$this->kuSetting('allowUserEditPoll', 0) && $poll->getUserCount() && !$this->kuMe()->isModerator($topic->getCategory())) {
					return ['error' => 'People have voted in this poll and Kunena does not allow editing a poll after voting (allowUserEditPoll).'];
				}
			}

			if ($denied) {
				return ['error' => 'Kunena refuses this for this account: ' . $denied->getMessage()];
			}

			// Existing options keep their ids (and votes) when their text is unchanged or renamed; the rest are new.
			$final = [];
			$new   = 0;

			foreach ((array) $poll->getOptions() as $optId => $opt) {
				if (isset($renames[(int) $optId])) {
					$final[(int) $optId] = $renames[(int) $optId];
					unset($renames[(int) $optId]);
				} elseif (($pos = array_search((string) $opt->text, $options, true)) !== false) {
					$final[(int) $optId] = $options[$pos];
					unset($options[$pos]);
				}
			}

			if ($renames !== []) {
				return ['error' => 'rename names option id(s) ' . implode(', ', array_keys($renames)) . ', which this poll does not have. Nothing was saved.'];
			}

			foreach ($options as $text) {
				$final['new' . $new++] = $text;
			}

			$options = $final;

			$poll->title = $title;

			if (\array_key_exists('ends', $arguments)) {
				$ends = trim((string) $arguments['ends']);
				$ts   = $ends === '' ? null : strtotime($ends . (preg_match('/(Z|[+-]\d{2}:?\d{2}|UTC)$/i', $ends) ? '' : ' UTC'));

				if ($ts === false) {
					return ['error' => 'ends is not a date. Nothing was saved.'];
				}

				$poll->polltimetolive = $ts === null ? '1000-01-01 00:00:00' : gmdate('Y-m-d H:i:s', $ts);
			}

			$poll->setOptions($options);
			$poll->save();

			if ($creating) {
				$topic->poll_id = $poll->id;
				$topic->save();
			}

			$this->kuClearCache();

			return ['poll_id' => (int) $poll->id, 'created' => $creating, 'option_count' => \count($options)];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$opts = $this->db->setQuery('SELECT id, text, votes FROM ' . $this->db->quoteName('#__kunena_polls_options') . ' WHERE pollid = ' . (int) $result['poll_id'] . ' ORDER BY id')->loadAssocList() ?: [];
		$link = (int) $this->db->setQuery('SELECT poll_id FROM ' . $this->db->quoteName('#__kunena_topics') . ' WHERE id = ' . $topicId)->loadResult();
		$ok   = $link === (int) $result['poll_id'] && \count($opts) === (int) $result['option_count'];

		return ToolResult::json([
			'ok'      => $ok,
			'poll_id' => (int) $result['poll_id'],
			'created' => $result['created'],
			'options' => array_map(static fn (array $o): array => ['id' => (int) $o['id'], 'text' => (string) $o['text'], 'votes' => (int) $o['votes']], $opts),
		], !$ok);
	}
}
