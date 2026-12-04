<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Messages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;

/** Kunena's Thank you / Unthank you buttons (TopicController::setThankyou()), as this account. */
final class SetThankyouTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_thankyou'; }

	public function getDescription(): string
	{
		return 'Say "thank you" for a Kunena post, or take it back, as the Joomla account this MCP token belongs to, through '
			. 'Kunena\'s own thank-you class (the author\'s thank-you count updates). Not for your own posts.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'message_id' => ['type' => 'integer'],
				'action'     => ['type' => 'string', 'enum' => ['thank', 'unthank']],
			],
			'required'             => ['message_id', 'action'],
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

		$id     = $this->requirePositiveInt($arguments, 'message_id');
		$action = (string) ($arguments['action'] ?? '');

		if (!\in_array($action, ['thank', 'unthank'], true)) {
			throw new \InvalidArgumentException('action must be thank or unthank.');
		}

		$result = $this->kuRun($actor, function () use ($id, $action): array {
			$message = KunenaMessageHelper::get($id);

			if (!$message->exists()) {
				return ['error' => 'No Kunena post with id ' . $id . '.'];
			}

			$denied = $message->tryAuthorise($action === 'thank' ? 'thankyou' : 'unthankyou', null, false);

			if ($denied) {
				return ['error' => 'Kunena refuses this for this account: ' . $denied->getMessage()];
			}

			$me       = $this->kuMe();
			$thankyou = KunenaMessageThankyouHelper::get($id);

			if ($action === 'thank') {
				$thankyou->save($me);
				$this->kuLog(KunenaLog::TYPE_ACTION, KunenaLog::LOG_POST_THANKYOU, ['mesid' => $id], $message->getCategory(), $message->getTopic(), $message->getAuthor());
				$this->kuActivity()->onAfterThankyou((int) $me->userid, (int) $message->userid, $message);
			} else {
				$thankyou->delete($me);
				$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_POST_UNTHANKYOU, ['mesid' => $id, 'userid' => $message->userid], $message->getCategory(), $message->getTopic(), $message->getAuthor());
				$this->kuActivity()->onAfterUnThankyou((int) $me->userid, (int) $message->userid, $message);
			}

			return [];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$has = $this->kuCount('kunena_thankyou', 'postid = ' . $id . ' AND userid = ' . (int) $actor->id) > 0;

		return ToolResult::json(['ok' => $has === ($action === 'thank'), 'message_id' => $id, 'thanked' => $has, 'thank_yous_on_post' => $this->kuCount('kunena_thankyou', 'postid = ' . $id)]);
	}
}
