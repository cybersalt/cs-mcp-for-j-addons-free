<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Types;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class ListFieldTypesTool extends AcfToolBase
{
	public function getName(): string { return 'list_acf_field_types'; }

	public function getDescription(): string
	{
		return 'Lists the field types of Advanced Custom Fields: what each is, how its value looks, whether its plugin is on, and which need the Pro edition. With "type" it names every option of that type for create_acf_field and update_acf_field, with choices and defaults.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema([
			'type' => ['type' => 'string', 'description' => 'One type, such as "map" or "acfvideo", for its options.'],
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$types = $this->acfAllTypes();
		if (isset($arguments['type'])) {
			$type = $this->acfType($arguments['type']);
			$pro  = array_keys($this->acfDescribeOptions($type, true));
			$pro  = array_values(array_unique([...$pro, ...($this->acfIsProType($type) ? [] : self::$acfProOptions[$type] ?? [])]));

			return ToolResult::json(array_filter($this->acfDescribeType($type, $types[$type] ?? null) + [
				'needs_pro'     => $this->acfIsProType($type) ? 'yes' . ($this->acfIsPro() ? ', and this site has it. list_acf_pro_field_types, in MCP for Advanced Custom Fields Pro, has its options.' : '; this site runs the free edition.') : null,
				'options'       => $this->acfIsProType($type) ? null : ($this->acfDescribeOptions($type, false) ?: 'none'),
				'pro_options'   => $pro === [] || $this->acfIsProType($type) ? null : implode(', ', $pro) . ($this->acfIsPro() ? ' (list_acf_pro_field_types has them, in MCP for Advanced Custom Fields Pro)' : ' (not in the free edition)'),
				'default_value' => in_array($type, self::$acfDefaults, true) ? 'possible' : 'this type has none',
			], static fn ($v) => $v !== null));
		}
		$free = $pro = [];
		foreach ($types as $type => $on) {
			if ($this->acfIsProType($type)) {
				$pro[] = array_diff_key($this->acfDescribeType($type, $on), ['value' => 1]);
			} else {
				$free[] = $this->acfDescribeType($type, $on);
			}
		}

		return ToolResult::json(['edition' => $this->acfEdition(), 'types' => $free, 'types_of_the_pro_edition' => $pro]);
	}
}
