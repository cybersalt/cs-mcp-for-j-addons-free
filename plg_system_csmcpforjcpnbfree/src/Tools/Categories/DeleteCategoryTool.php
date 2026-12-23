<?php
/**
 * @package     MCP for Cookies Policy Notification Bar
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcpnbfree\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcpnbfree\Tools\CpnbBootTrait;
use Joomla\CMS\User\User;

final class DeleteCategoryTool extends AbstractTool
{
	use CpnbBootTrait;
	use CategorySupportTrait;

	public function getName(): string { return 'delete_cpnb_category'; }

	public function getDescription(): string
	{
		return 'Remove one cookie category from Cookies Policy Notification Bar, by id. Refused when PRO '
			. 'cookie-blocking rules still point at it (URL rules would then stop blocking, and nobody could allow '
			. 'blocked elements) unless force: true. The last remaining category also needs force: true, because the Cookies Manager then '
			. 'shows no categories; before CPNB 5.1.7 it is refused, because those versions show four hard-coded '
			. 'sample categories when the list is empty. Content in <cpnb> tags for this category is no longer held '
			. 'back afterwards. Visitors\' '
			. 'existing consent cookies keep the old id until they next save their choices. Every other category '
			. 'is preserved.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['id'],
			'properties'           => [
				'id'    => ['type' => 'string'],
				'force' => ['type' => 'boolean', 'description' => 'Delete even though blocking rules reference it or it is the last category (CPNB 5.1.7 or later).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->cpnbInstalled()) {
			return $this->cpnbNotInstalledError();
		}

		// CPNB's own "Delete" permission is for consent logs; removing a category
		// changes the category list, so it needs Edit (see cpnbRequireAccess()).
		$this->cpnbRequireAccess($actor, 'core.edit');
		$this->cpnbRefuseUnknownArguments($arguments);

		$base        = $this->cpnbFingerprint();
		$id          = trim((string) ($arguments['id'] ?? ''));
		$settings    = $this->cpnbEffective();
		[$rows, $at] = $this->catFind($settings, $id);

		if ($at === null) {
			throw new \InvalidArgumentException('No cookie category with id "' . $id . '".');
		}

		$force = isset($arguments['force']) && $this->cpnbBool('force', $arguments['force']);

		// Stored rules only: CPNB does not use its bundled sample rules until a list is saved.
		$stored   = $this->cpnbStoredParams();
		$usage    = $this->catUsage($stored);
		$count    = $usage[$id] ?? 0;
		$ruleNote = $count > 0 ? $count . ' cookie-blocking rule(s) belong to "' . $id . '". ' . $this->catRulesWithout($id) . ' ' : '';
		$isLast   = \count($rows) === 1;
		$disable  = 'update_cpnb_category (enabled: false) takes it off the front end but keeps it'
			. ($this->catUrlRules($stored, $id) > 0 ? '; its URL rules then block nothing, so the scripts they match load WITHOUT consent' : '') . '.';
		$tagNote  = 'Content in <cpnb data-cpnb-cookie-category-id="' . $id . '"> tags is no longer held back without the category.';

		if ($isLast && !$this->cpnbEmptyCategoriesShowNone([])) {
			throw new \InvalidArgumentException('Refusing to delete the last category: with an empty list this version of CPNB shows four built-in sample categories instead of none. ' . $ruleNote . $disable);
		}

		if ($isLast && !$force) {
			throw new \InvalidArgumentException('"' . $id . '" is the last category: without it the Cookies Manager shows no categories at all. ' . $ruleNote . $tagNote . ' ' . $disable . ' To delete it, ' . ($count > 0 ? 'move or delete the rules first, then ' : '') . 'pass force: true.');
		}

		if ($count > 0 && !$force) {
			return ToolResult::json([
				'ok'    => false,
				'error' => $ruleNote . $tagNote . ' Move or delete the rules first, or pass force: true.',
			], true);
		}

		$deleted = $this->catFromRow($rows[$at], $usage);
		array_splice($rows, $at, 1);

		$save = $this->cpnbSave(['cookie_categories_group' => $this->cpnbKeyed($rows, 'cookie_categories_group')], $actor, $base);

		[$check, $found] = $this->catFind($this->cpnbStoredParams(), $id);

		if ($found !== null) {
			throw new \RuntimeException('The save completed but category "' . $id . '" is still stored.');
		}

		return ToolResult::json([
			'ok'        => true,
			'deleted'   => $deleted,
			'remaining' => array_map(static fn (array $r): string => (string) ($r['cookie_category_id'] ?? ''), $check),
			'note'      => $tagNote,
			'save'      => $save,
		]);
	}
}
