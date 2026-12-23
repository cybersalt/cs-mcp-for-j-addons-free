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

final class UpdateCategoryTool extends AbstractTool
{
	use CpnbBootTrait;
	use CategorySupportTrait;

	public function getName(): string { return 'update_cpnb_category'; }

	public function getDescription(): string
	{
		return 'Change one Cookies Policy Notification Bar cookie category, identified by id. Only the fields you '
			. 'pass change: name, description, default_state (locked / checked / unchecked), enabled, position '
			. '(1-based, to reorder). The id itself cannot be changed — it is the key in every visitor\'s stored '
			. 'consent and in every blocking rule; create a new category and delete the old one instead. Every '
			. 'other category is preserved and the result is re-read from the database.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['id'],
			'properties'           => ['id' => ['type' => 'string']]
				+ $this->catSchemaFields()
				+ ['position' => ['type' => 'integer', 'minimum' => 1]],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->cpnbInstalled()) {
			return $this->cpnbNotInstalledError();
		}

		$this->cpnbRequireAccess($actor, 'core.edit');
		$this->cpnbRefuseUnknownArguments($arguments);

		$base        = $this->cpnbFingerprint();
		$id          = trim((string) ($arguments['id'] ?? ''));
		$settings    = $this->cpnbEffective();
		[$rows, $at] = $this->catFind($settings, $id);

		if ($at === null) {
			throw new \InvalidArgumentException('No cookie category with id "' . $id . '". list_cpnb_categories shows the ids.');
		}

		$fields = array_intersect_key($arguments, array_flip(['name', 'description', 'default_state', 'enabled', 'position']));

		if ($fields === []) {
			throw new \InvalidArgumentException('Pass at least one of name, description, default_state, enabled, position.');
		}

		$before = $this->catFromRow($rows[$at], []);
		$row    = $this->catApply($rows[$at], $fields);

		array_splice($rows, $at, 1);
		$pos = isset($fields['position']) ? $this->catPosition($fields['position'], \count($rows) + 1) : $at + 1;
		array_splice($rows, $pos - 1, 0, [$row]);

		$save = $this->cpnbSave(['cookie_categories_group' => $this->cpnbKeyed($rows, 'cookie_categories_group')], $actor, $base);

		[$check, $found] = $this->catFind($this->cpnbStoredParams(), $id);

		if ($found === null || \count($check) !== \count($rows)) {
			throw new \RuntimeException('The save completed but the stored category list does not match what was written.');
		}

		$warnings = [];

		if (\array_key_exists('enabled', $fields) && !$this->cpnbBool('enabled', $fields['enabled']) && $id === 'required-cookies') {
			$warnings[] = 'You disabled required-cookies. Strictly necessary cookies need no consent; hiding the category does not stop Joomla setting its session cookie.';
		}

		$stored = $this->cpnbStoredParams();
		$after  = $this->catFromRow($check[$found], $this->catUsage($stored));
		$urls   = $this->catUrlRules($stored, $id);

		if (!$after['enabled'] && $urls > 0) {
			$warnings[] = $urls . ' active URL blocking rule(s) belong to this category. While it is switched off they block nothing, so the scripts they match load WITHOUT consent.';
		}

		if (!$after['enabled'] && \array_key_exists('enabled', $fields)) {
			$warnings[] = 'While this category is switched off, content in <cpnb data-cpnb-cookie-category-id="' . $id . '"> tags is not held back.';
		}

		return ToolResult::json([
			'ok'       => true,
			'before'   => $before,
			'after'    => ['position' => $found + 1] + $after,
			'warnings' => $warnings,
			'save'     => $save,
		]);
	}
}
