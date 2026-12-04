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
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Kunena's admin "Moderate" for a user (UsersController::setModerate()): set
 * the categories this user moderates (0 = global moderator, global admins
 * only), through KunenaCategory::setModerator() / KunenaAccess::setModerator().
 * The global moderator flag (#__kunena_users.moderator) follows the role rows.
 */
final class SetUserModeratorTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_user_moderator'; }

	public function getDescription(): string
	{
		return 'Make a member a Kunena moderator of the given categories (0 = global moderator of every category), or remove them: '
			. 'mode "set" makes the list exact, "add" and "remove" change only those listed. Through Kunena\'s own access class.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'user_id'      => ['type' => 'integer'],
				'category_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Category ids; 0 = global.'],
				'mode'         => ['type' => 'string', 'enum' => ['set', 'add', 'remove'], 'description' => 'Default add.'],
			],
			'required'             => ['user_id', 'category_ids'],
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

		$this->kuRequireManage($actor, 'core.admin');

		$userId = $this->requirePositiveInt($arguments, 'user_id');
		$cats   = array_values(array_unique(array_map('intval', (array) ($arguments['category_ids'] ?? []))));
		$mode   = (string) ($arguments['mode'] ?? 'add');

		$this->requireCanEditTargetUser($actor, $userId);

		$result = $this->kuRun($actor, function () use ($userId, $cats, $mode): array {
			$user = KunenaUserHelper::get($userId);

			if (!$user->exists()) {
				return ['error' => 'No user with id ' . $userId . '.'];
			}

			$access = KunenaAccess::getInstance();
			$skip   = [];

			foreach (KunenaCategoryHelper::getCategories(false, false, 'admin') as $category) {
				$listed = \in_array((int) $category->id, $cats, true);
				$want   = match ($mode) {
					'set'    => $listed,
					'add'    => $listed ? true : null,
					'remove' => $listed ? false : null,
					default  => null,
				};

				if ($want !== null) {
					$category->setModerator($user, $want);
				}
			}

			if (\in_array(0, $cats, true) || $mode === 'set') {
				if ($this->kuMe()->isAdmin()) {
					$global = $mode === 'remove' ? false : \in_array(0, $cats, true);
					// null = category 0, the global role. (Kunena's own admin passes (object) [] here,
					// which KunenaAccess::setModerator() then calls ->exists() on.)
					$access->setModerator(null, $user, $global);
				} elseif (\in_array(0, $cats, true)) {
					$skip[] = 'Global moderator (0) needs a global Kunena administrator.';
				}
			}

			$access->clearCache();

			return ['warnings' => $skip];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$now = $this->db->setQuery(
			'SELECT category_id FROM ' . $this->db->quoteName('#__kunena_user_categories') . ' WHERE user_id = ' . $userId . ' AND role = 1 ORDER BY category_id'
		)->loadColumn() ?: [];

		return ToolResult::json(['ok' => true, 'user_id' => $userId, 'moderates' => array_map('intval', $now), 'note' => '0 = global moderator.', 'warnings' => $result['warnings']]);
	}
}
