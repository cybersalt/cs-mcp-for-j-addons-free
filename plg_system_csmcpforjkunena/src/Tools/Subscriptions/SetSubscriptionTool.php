<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Subscriptions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Kunena's Subscribe / Unsubscribe / Favourite buttons for this account
 * (TopicController subscribe(), favorite(); CategoryController subscribe()),
 * and its admin "subscribe users to categories" / "remove subscriptions" for
 * other accounts (UsersController), through KunenaTopic::subscribe(),
 * favorite() and KunenaCategory::subscribe().
 */
final class SetSubscriptionTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_subscription'; }

	public function getDescription(): string
	{
		return 'Subscribe or unsubscribe an account to a Kunena topic or category, or set a topic as favourite, through Kunena\'s '
			. 'own classes. Default account: this MCP token\'s; other accounts need core.manage on com_kunena (Kunena\'s admin '
			. 'does the same). Subscribing sends nothing now; the account gets Kunena\'s mail for later posts.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'target'    => ['type' => 'string', 'enum' => ['topic', 'category']],
				'id'        => ['type' => 'integer', 'description' => 'Topic or category id.'],
				'action'    => ['type' => 'string', 'enum' => ['subscribe', 'unsubscribe', 'favorite', 'unfavorite']],
				'user_ids'  => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Accounts; default this token\'s.'],
			],
			'required'             => ['target', 'id', 'action'],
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

		$target = (string) ($arguments['target'] ?? '');
		$id     = $this->requirePositiveInt($arguments, 'id');
		$action = (string) ($arguments['action'] ?? '');
		$users  = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['user_ids'] ?? [(int) $actor->id])))));

		if (!\in_array($target, ['topic', 'category'], true) || !\in_array($action, ['subscribe', 'unsubscribe', 'favorite', 'unfavorite'], true)) {
			throw new \InvalidArgumentException('target must be topic or category; action subscribe, unsubscribe, favorite or unfavorite.');
		}

		if ($target === 'category' && str_contains($action, 'favorite')) {
			throw new \InvalidArgumentException('Favourites are for topics only.');
		}

		if ($users !== [(int) $actor->id]) {
			// Someone else's subscriptions decide what mail they get: edit rights, and never a Super User's unless by one.
			$this->kuRequireManage($actor, 'core.edit');

			foreach ($users as $userId) {
				$this->requireCanEditTargetUser($actor, $userId);
			}
		}

		$results = $this->kuRun($actor, function () use ($target, $id, $action, $users): array {
			$object = $target === 'topic' ? KunenaTopicHelper::get($id) : KunenaCategoryHelper::get($id);

			if (!$object->exists()) {
				throw new \InvalidArgumentException('No Kunena ' . $target . ' with id ' . $id . '.');
			}

			$out = [];

			foreach ($users as $userId) {
				$user = KunenaUserHelper::get($userId);

				if (!$user->exists()) {
					$out[] = ['user_id' => $userId, 'ok' => false, 'error' => 'no such user'];
					continue;
				}

				if (!$object->isAuthorised('read', $user)) {
					$out[] = ['user_id' => $userId, 'ok' => false, 'error' => 'this account cannot read the ' . $target];
					continue;
				}

				if ($action === 'favorite' || $action === 'unfavorite') {
					$object->favorite($action === 'favorite' ? 1 : 0, $user);
					$this->kuActivity()->onAfterFavorite($object, $action === 'favorite' ? 1 : 0);
				} elseif ($target === 'topic') {
					$object->subscribe($action === 'subscribe' ? 1 : 0, $user);
					$this->kuActivity()->onAfterSubscribe($object, $action === 'subscribe' ? 1 : 0);
				} else {
					$object->subscribe($action === 'subscribe', $user);
				}

				$out[] = ['user_id' => $userId, 'ok' => true];
			}

			return $out;
		});

		foreach ($results as &$r) {
			if (!$r['ok']) {
				continue;
			}

			$where = $target === 'topic'
				? 'kunena_user_topics:topic_id = ' . $id . ' AND user_id = ' . $r['user_id'] . ' AND ' . (str_contains($action, 'favorite') ? 'favorite = 1' : 'subscribed > 0')
				: 'kunena_user_categories:category_id = ' . $id . ' AND user_id = ' . $r['user_id'] . ' AND subscribed = 1';
			[$table, $cond] = explode(':', $where, 2);
			$has            = $this->kuCount($table, $cond) > 0;
			$r['ok']        = $has === \in_array($action, ['subscribe', 'favorite'], true);
			$r['now']       = $has;
		}

		unset($r);

		$failed = array_filter($results, static fn (array $r): bool => !$r['ok']);

		return ToolResult::json(['ok' => $failed === [], 'target' => $target, 'id' => $id, 'action' => $action, 'results' => $results]);
	}
}
