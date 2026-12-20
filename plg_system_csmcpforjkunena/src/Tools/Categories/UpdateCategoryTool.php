<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;

/**
 * Kunena's admin category save for an existing category. Only the fields given
 * change; everything else stays as saved.
 */
final class UpdateCategoryTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'update_kunena_category'; }

	public function getDescription(): string
	{
		return 'Change a Kunena category through Kunena\'s own category class and admin rules: any of name, alias (old aliases '
			. 'keep resolving; aliases_remove deletes old ones), parent (move), description, published, locked, moderated, '
			. 'polls, ratings, anonymous posting, access, access_post / access_reply groups, other params, and moderators '
			. '(add/remove). Only the fields given change. Renaming the alias or moving changes the category\'s URLs.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['id' => ['type' => 'integer', 'description' => 'Kunena category id.']] + $this->kuCategorySchema(),
			'required'             => ['id'],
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

		$this->kuRequireManage($actor, 'core.edit');

		$id = $this->requirePositiveInt($arguments, 'id');

		if (\count($arguments) === 1) {
			throw new \InvalidArgumentException('Nothing to change: give at least one field besides id.');
		}

		$result = $this->kuRun($actor, function () use ($arguments, $id): array {
			$category = KunenaCategoryHelper::get($id, true);

			if (!$category->exists()) {
				return ['error' => 'No Kunena category with id ' . $id . '.'];
			}

			$before   = $this->kuFormatCategory($category, true);
			$args     = $arguments;
			unset($args['id']);
			$warnings = $this->kuSaveCategory($category, $args);
			$after    = $this->kuFormatCategory(KunenaCategoryHelper::get($id, true), true);
			$changed  = [];

			foreach ($after as $k => $v) {
				if (($before[$k] ?? null) !== $v) {
					$changed[$k] = ['from' => $before[$k] ?? null, 'to' => $v];
				}
			}

			return ['category' => $after, 'changed' => $changed, 'warnings' => $warnings];
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$aliases = $this->kuCategoryAliasRows($id);

		return ToolResult::json(['ok' => true] + $result + [
			'aliases' => $aliases,
			'checks'  => ['alias_active' => ($aliases[$result['category']['alias'] !== '' ? $result['category']['alias'] : (string) $id] ?? 0) === 1],
		]);
	}
}
