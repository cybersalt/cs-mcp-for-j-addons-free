<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Message\Karma\KunenaKarmaHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Kunena's karma +/- buttons (site UserController::karma()) as this account:
 * karma must be on; one change per 6 hours per target unless moderator; the
 * target's karma moves by one and the #__kunena_karma row is written.
 * Kunena turns "+1 for yourself" into -10; that is refused here instead.
 */
final class SetKarmaTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_karma'; }

	public function getDescription(): string
	{
		return 'Give a member +1 or -1 karma as the Joomla account this MCP token belongs to, with Kunena\'s karma rules (karma must '
			. 'be on; one change per member every 6 hours unless you moderate; not for yourself).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['user_id' => ['type' => 'integer'], 'delta' => ['type' => 'integer', 'enum' => [1, -1]]],
			'required'             => ['user_id', 'delta'],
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

		$userId = $this->requirePositiveInt($arguments, 'user_id');
		$delta  = (int) ($arguments['delta'] ?? 0);

		if (!\in_array($delta, [1, -1], true)) {
			throw new \InvalidArgumentException('delta must be 1 or -1.');
		}

		if ($userId === (int) $actor->id) {
			throw new \InvalidArgumentException('Not for your own account (Kunena would apply -10 for that).');
		}

		$result = $this->kuRun($actor, function () use ($userId, $delta): array {
			$me     = $this->kuMe();
			$target = KunenaUserHelper::get($userId);
			$karma  = KunenaKarmaHelper::get($userId);

			if (!$this->kuSetting('showKarma', 0) || !$target->exists()) {
				return ['error' => 'Karma is off in Kunena (showKarma), or no such user.'];
			}

			if ($karma->target_userid && !$me->isModerator() && time() - (int) $karma->getLastTimeKarma() < 14400) {
				return ['error' => 'Kunena allows one karma change per member every 6 hours.'];
			}

			$target->karma += $delta;
			$target->save();
			$karma->userid        = $me->userid;
			$karma->target_userid = $userId;
			$karma->save();
			$this->kuActivity()->onAfterKarma($userId, (int) $me->userid, $delta);

			return ['karma' => (int) $target->karma];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$now = (int) $this->db->setQuery('SELECT karma FROM ' . $this->db->quoteName('#__kunena_users') . ' WHERE userid = ' . $userId)->loadResult();

		return ToolResult::json(['ok' => $now === $result['karma'], 'user_id' => $userId, 'karma' => $now]);
	}
}
